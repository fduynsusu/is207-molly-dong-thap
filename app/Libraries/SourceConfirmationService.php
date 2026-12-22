<?php

namespace App\Libraries;

use App\Models\StockMovementModel;
use CodeIgniter\Database\BaseConnection;
use Config\Database;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * CODE-15: Atomic source confirmation and stock deduction using MySQL transactions
 * and SELECT ... FOR UPDATE, idempotent DEDUCT:{allocation_id} movements,
 * rollback to NEEDS_COORDINATION on shortage, and post-deduction exception flow.
 */
class SourceConfirmationService
{
    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? Database::connect();
    }

    /**
     * Confirm current allocations for $orderId and atomically deduct farm_stocks.
     *
     * @return array{confirmed:bool, idempotent_replay:bool, status:string, reason:string}
     */
    public function confirmAndDeduct(
        int $orderId,
        int $actorUserId,
        string $actorRole,
        ?int $actorFarmId = null
    ): array {
        $order = $this->db->table('orders')->where('id', $orderId)->get()->getRowArray();
        if (! is_array($order)) {
            throw new InvalidArgumentException('Không tìm thấy đơn hàng #' . $orderId . '.');
        }

        if ($order['stock_deducted_at'] !== null) {
            return [
                'confirmed'         => true,
                'idempotent_replay' => true,
                'status'            => (string) $order['status'],
                'reason'            => 'Đơn đã được xác nhận và trừ tồn trước đó (không trừ lặp).',
            ];
        }

        if ($order['status'] !== 'PENDING_SOURCE') {
            throw new InvalidArgumentException('Chỉ đơn ở trạng thái PENDING_SOURCE mới được xác nhận nguồn.');
        }

        $allocations = $this->db->table('order_allocations oa')
            ->select('oa.*, oi.sku_id')
            ->join('order_items oi', 'oi.id = oa.order_item_id')
            ->where('oi.order_id', $orderId)
            ->where('oa.is_current', 1)
            ->orderBy('oa.farm_id', 'ASC')
            ->orderBy('oi.sku_id', 'ASC')
            ->get()
            ->getResultArray();

        if ($allocations === []) {
            throw new InvalidArgumentException('Đơn hàng chưa có phân bổ nguồn hiện hành.');
        }

        $this->assertActorCanConfirm($order, $allocations, $actorRole, $actorFarmId);

        $now = date('Y-m-d H:i:s');
        $this->db->transBegin();

        try {
            // Re-read order row with FOR UPDATE to serialize concurrent confirmations on the same order.
            $lockedOrder = $this->db->query(
                'SELECT id, status, stock_deducted_at FROM orders WHERE id = ? FOR UPDATE',
                [$orderId]
            )->getRowArray();

            if (! $lockedOrder || $lockedOrder['status'] === 'CANCELLED') {
                $this->db->transRollback();

                return [
                    'confirmed' => false,
                    'idempotent_replay' => false,
                    'status' => $lockedOrder['status'] ?? 'CANCELLED',
                    'reason' => 'Đơn đã hủy hoặc không tồn tại.',
                ];
            }

            if (is_array($lockedOrder) && $lockedOrder['stock_deducted_at'] !== null) {
                $this->db->transRollback();

                return [
                    'confirmed'         => true,
                    'idempotent_replay' => true,
                    'status'            => (string) $lockedOrder['status'],
                    'reason'            => 'Đơn đã được xác nhận và trừ tồn trước đó (không trừ lặp).',
                ];
            }

            foreach ($allocations as $alloc) {
                $allocId = (int) $alloc['id'];
                $farmId  = (int) $alloc['farm_id'];
                $skuId   = (int) $alloc['sku_id'];
                $qty     = (int) $alloc['quantity'];
                $idemKey = 'DEDUCT:' . $allocId;

                // Lock farm_stocks row first (consistent farm_id, sku_id ordering avoids deadlocks).
                $stockRow = $this->db->query(
                    'SELECT stock_quantity FROM farm_stocks WHERE farm_id = ? AND sku_id = ? FOR UPDATE',
                    [$farmId, $skuId]
                )->getRowArray();

                $available = is_array($stockRow) ? (int) $stockRow['stock_quantity'] : 0;
                if ($available < $qty) {
                    $this->db->transRollback();
                    $this->markNeedsCoordination($orderId);

                    return [
                        'confirmed'         => false,
                        'idempotent_replay' => false,
                        'status'            => 'NEEDS_COORDINATION',
                        'reason'            => sprintf('Trại #%d không đủ tồn cho SKU #%d (còn %d, cần %d). Đã hoàn tác toàn bộ.', $farmId, $skuId, $available, $qty),
                    ];
                }

                // Claim idempotency key; if already inserted, skip deduction.
                $this->db->query(
                    'INSERT IGNORE INTO stock_movements (farm_id, sku_id, order_allocation_id, movement_type, quantity_delta, performed_by, inspection_note, idempotency_key, created_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    [
                        $farmId,
                        $skuId,
                        $allocId,
                        StockMovementModel::TYPE_DEDUCT,
                        -$qty,
                        $actorUserId > 0 ? $actorUserId : null,
                        'Xác nhận nguồn và trừ tồn đơn #' . $orderId,
                        $idemKey,
                        $now,
                    ]
                );

                if ($this->db->affectedRows() === 1) {
                    $this->db->query(
                        'UPDATE farm_stocks SET stock_quantity = stock_quantity - ? WHERE farm_id = ? AND sku_id = ? AND stock_quantity >= ?',
                        [$qty, $farmId, $skuId, $qty]
                    );
                    if ($this->db->affectedRows() !== 1) {
                        throw new RuntimeException('Cập nhật tồn kho thất bại do tranh chấp đồng thời.');
                    }
                }

                $this->db->table('order_allocations')
                    ->where('id', $allocId)
                    ->update([
                        'source_status' => 'CONFIRMED',
                        'confirmed_at'  => $now,
                    ]);
            }

            $this->db->table('orders')->where('id', $orderId)->update([
                'status'            => 'SOURCE_CONFIRMED',
                'stock_deducted_at' => $now,
            ]);

            if ($this->db->transStatus() === false || $this->db->transCommit() === false) {
                throw new RuntimeException('Lỗi giao dịch khi xác nhận nguồn.');
            }

            return [
                'confirmed'         => true,
                'idempotent_replay' => false,
                'status'            => 'SOURCE_CONFIRMED',
                'reason'            => 'Đã xác nhận nguồn và trừ tồn thành công.',
            ];
        } catch (Throwable $exception) {
            $this->db->transRollback();
            $this->markNeedsCoordination($orderId);

            return [
                'confirmed'         => false,
                'idempotent_replay' => false,
                'status'            => 'NEEDS_COORDINATION',
                'reason'            => 'Lỗi khi trừ tồn, đã hoàn tác toàn bộ: ' . $exception->getMessage(),
            ];
        }
    }

    /**
     * Farm Admin rejects an assigned source before stock deduction (S3).
     */
    public function rejectSourceBeforeDeduction(int $orderId, int $actorUserId, int $farmId, string $reason): void
    {
        $cleanReason = trim($reason);
        if ($cleanReason === '') {
            throw new InvalidArgumentException('Vui lòng nhập lý do từ chối nguồn.');
        }

        $order = $this->db->table('orders')->where('id', $orderId)->get()->getRowArray();
        if (! is_array($order)) {
            throw new InvalidArgumentException('Không tìm thấy đơn hàng #' . $orderId . '.');
        }
        if ($order['stock_deducted_at'] !== null) {
            throw new InvalidArgumentException('Đơn đã trừ tồn, không thể từ chối theo luồng trước trừ tồn.');
        }

        $assignedToFarm = $this->db->table('order_allocations oa')
            ->join('order_items oi', 'oi.id = oa.order_item_id')
            ->where('oi.order_id', $orderId)
            ->where('oa.is_current', 1)
            ->where('oa.farm_id', $farmId)
            ->countAllResults();

        if ($assignedToFarm === 0) {
            throw new InvalidArgumentException('Trại của bạn không có phân bổ hiện hành trên đơn này.');
        }

        $this->db->transBegin();
        try {
            $lockedOrder = $this->db->query(
                'SELECT * FROM orders WHERE id = ? FOR UPDATE',
                [$orderId]
            )->getRowArray();

            if (! $lockedOrder || $lockedOrder['status'] === 'CANCELLED') {
                throw new InvalidArgumentException(
                    'Đơn đã hủy, không thể thay đổi nguồn.'
                );
            }

            $this->db->table('allocation_changes')->insert([
                'order_id'   => $orderId,
                'changed_by' => $actorUserId > 0 ? $actorUserId : null,
                'reason'     => mb_substr("[Trại #{$farmId} từ chối] " . $cleanReason, 0, 500),
                'created_at' => date('Y-m-d H:i:s'),
            ]);

            $this->db->table('orders')->where('id', $orderId)->update([
                'status' => 'NEEDS_COORDINATION',
            ]);

            if ($this->db->transStatus() === false || $this->db->transCommit() === false) {
                throw new RuntimeException('Không thể lưu trạng thái từ chối nguồn.');
            }
        } catch (Throwable $exception) {
            $this->db->transRollback();
            throw $exception;
        }
    }

    /**
     * Exception flow for changing sources AFTER stock deduction (SUPER_ADMIN only).
     * Atomically restores old deducted allocations, retires them, creates new allocation_changes
     * + order_allocations (CONFIRMED), and deducts new farm stocks in one transaction.
     *
     * @param array<int, array<int, int>> $allocationsByItem [order_item_id => [farm_id => quantity]]
     *
     * @return array{order_id:int, allocation_type:string, hub_farm_id:?int, allocation_change_id:int}
     */
    public function changeSourceAfterDeduction(
        int $orderId,
        array $allocationsByItem,
        ?int $hubFarmId,
        int $adminId,
        string $reason
    ): array {
        $cleanReason = trim($reason);
        if ($cleanReason === '') {
            throw new InvalidArgumentException('Vui lòng nhập lý do đổi nguồn ngoại lệ sau trừ tồn.');
        }

        $order = $this->db->table('orders')->where('id', $orderId)->get()->getRowArray();
        if (! is_array($order)) {
            throw new InvalidArgumentException('Không tìm thấy đơn hàng #' . $orderId . '.');
        }
        if ($order['stock_deducted_at'] === null) {
            throw new InvalidArgumentException('Đơn chưa trừ tồn, vui lòng dùng luồng điều phối thông thường.');
        }
        if (in_array($order['status'], ['HANDED_OVER', 'DELIVERED', 'CANCELLED'], true)) {
            throw new InvalidArgumentException('Đơn đã bàn giao/giao/hủy, không thể đổi nguồn.');
        }

        $items = $this->db->table('order_items')->where('order_id', $orderId)->get()->getResultArray();
        $activeFarms = [];
        foreach ($this->db->table('farms')->where('is_active', 1)->get()->getResultArray() as $f) {
            $activeFarms[(int) $f['id']] = true;
        }

        $distinctFarms   = [];
        $normalizedLines = [];
        foreach ($items as $item) {
            $itemId     = (int) $item['id'];
            $skuId      = (int) $item['sku_id'];
            $orderedQty = (int) $item['quantity'];
            $sumForItem = 0;

            foreach (($allocationsByItem[$itemId] ?? []) as $farmId => $qty) {
                $farmId = (int) $farmId;
                $qty    = (int) $qty;
                if ($qty <= 0) {
                    continue;
                }
                if (! isset($activeFarms[$farmId])) {
                    throw new InvalidArgumentException("Trại #{$farmId} không hoạt động.");
                }
                $sumForItem += $qty;
                $distinctFarms[$farmId] = true;
                $normalizedLines[] = [
                    'order_item_id' => $itemId,
                    'sku_id'        => $skuId,
                    'farm_id'       => $farmId,
                    'quantity'      => $qty,
                ];
            }

            if ($sumForItem !== $orderedQty) {
                throw new InvalidArgumentException("Tổng phân bổ dòng #{$itemId} không khớp số lượng đặt ({$orderedQty}).");
            }
        }

        $allocationType = count($distinctFarms) > 1 ? 'MULTI' : 'SINGLE';
        if ($allocationType === 'MULTI') {
            if ($hubFarmId === null || ! isset($activeFarms[$hubFarmId])) {
                throw new InvalidArgumentException('Đơn gom nhiều trại bắt buộc chọn trại đầu mối hợp lệ.');
            }
        } else {
            $hubFarmId = null;
        }

        $oldAllocations = $this->db->table('order_allocations oa')
            ->select('oa.*, oi.sku_id')
            ->join('order_items oi', 'oi.id = oa.order_item_id')
            ->where('oi.order_id', $orderId)
            ->where('oa.is_current', 1)
            ->get()
            ->getResultArray();

        $now = date('Y-m-d H:i:s');
        $this->db->transBegin();
        try {
            $lockedOrder = $this->db->query(
                'SELECT * FROM orders WHERE id = ? FOR UPDATE',
                [$orderId]
            )->getRowArray();

            if (! $lockedOrder || $lockedOrder['status'] === 'CANCELLED') {
                throw new InvalidArgumentException(
                    'Đơn đã hủy, không thể thay đổi nguồn.'
                );
            }

            $this->db->table('allocation_changes')->insert([
                'order_id'   => $orderId,
                'changed_by' => $adminId > 0 ? $adminId : null,
                'reason'     => mb_substr('[NGOẠI LỆ SAU TRỪ TỒN] ' . $cleanReason, 0, 500),
                'created_at' => $now,
            ]);
            $changeId = (int) $this->db->insertID();

            // 1. Restore old deducted allocations atomically.
            foreach ($oldAllocations as $old) {
                $oldAllocId = (int) $old['id'];
                $oldFarmId  = (int) $old['farm_id'];
                $oldSkuId   = (int) $old['sku_id'];
                $oldQty     = (int) $old['quantity'];

                $this->db->query(
                    'SELECT stock_quantity FROM farm_stocks WHERE farm_id = ? AND sku_id = ? FOR UPDATE',
                    [$oldFarmId, $oldSkuId]
                );
                $this->db->query(
                    'UPDATE farm_stocks SET stock_quantity = stock_quantity + ? WHERE farm_id = ? AND sku_id = ?',
                    [$oldQty, $oldFarmId, $oldSkuId]
                );
                $this->db->table('stock_movements')->insert([
                    'farm_id'             => $oldFarmId,
                    'sku_id'              => $oldSkuId,
                    'order_allocation_id' => $oldAllocId,
                    'movement_type'       => StockMovementModel::TYPE_RESTORE,
                    'quantity_delta'      => $oldQty,
                    'performed_by'        => $adminId > 0 ? $adminId : null,
                    'inspection_note'     => 'Hoàn tồn do đổi nguồn ngoại lệ #' . $changeId,
                    'idempotency_key'     => "RESTORE:EX:{$oldAllocId}:{$changeId}",
                    'created_at'          => $now,
                ]);
                $this->db->table('order_allocations')->where('id', $oldAllocId)->update(['is_current' => 0]);
            }

            // 2. Insert new allocations and deduct new farm stocks atomically.
            foreach ($normalizedLines as $line) {
                $newFarmId = $line['farm_id'];
                $newSkuId  = $line['sku_id'];
                $newQty    = $line['quantity'];

                $stockRow = $this->db->query(
                    'SELECT stock_quantity FROM farm_stocks WHERE farm_id = ? AND sku_id = ? FOR UPDATE',
                    [$newFarmId, $newSkuId]
                )->getRowArray();

                $avail = is_array($stockRow) ? (int) $stockRow['stock_quantity'] : 0;
                if ($avail < $newQty) {
                    throw new InvalidArgumentException(
                        sprintf('Trại #%d không đủ tồn cho SKU #%d (còn %d, cần %d).', $newFarmId, $newSkuId, $avail, $newQty)
                    );
                }

                $this->db->table('order_allocations')->insert([
                    'order_item_id'        => $line['order_item_id'],
                    'farm_id'              => $newFarmId,
                    'quantity'             => $newQty,
                    'allocation_change_id' => $changeId,
                    'source_status'        => 'CONFIRMED',
                    'confirmed_at'         => $now,
                    'is_current'           => 1,
                    'created_at'           => $now,
                ]);
                $newAllocId = (int) $this->db->insertID();

                $this->db->query(
                    'UPDATE farm_stocks SET stock_quantity = stock_quantity - ? WHERE farm_id = ? AND sku_id = ?',
                    [$newQty, $newFarmId, $newSkuId]
                );
                $this->db->table('stock_movements')->insert([
                    'farm_id'             => $newFarmId,
                    'sku_id'              => $newSkuId,
                    'order_allocation_id' => $newAllocId,
                    'movement_type'       => StockMovementModel::TYPE_DEDUCT,
                    'quantity_delta'      => -$newQty,
                    'performed_by'        => $adminId > 0 ? $adminId : null,
                    'inspection_note'     => 'Trừ tồn theo đổi nguồn ngoại lệ #' . $changeId,
                    'idempotency_key'     => "DEDUCT:{$newAllocId}",
                    'created_at'          => $now,
                ]);
            }

            $this->db->table('orders')->where('id', $orderId)->update([
                'allocation_type' => $allocationType,
                'hub_farm_id'     => $hubFarmId,
            ]);

            if ($this->db->transStatus() === false || $this->db->transCommit() === false) {
                throw new RuntimeException('Không thể lưu đổi nguồn ngoại lệ.');
            }

            return [
                'order_id'             => $orderId,
                'allocation_type'      => $allocationType,
                'hub_farm_id'          => $hubFarmId,
                'allocation_change_id' => $changeId,
            ];
        } catch (Throwable $exception) {
            $this->db->transRollback();
            throw $exception;
        }
    }

    /**
     * @param array<string, mixed>       $order
     * @param list<array<string, mixed>> $allocations
     */
    private function assertActorCanConfirm(array $order, array $allocations, string $actorRole, ?int $actorFarmId): void
    {
        if ($actorRole === 'SUPER_ADMIN') {
            return;
        }

        if ($actorRole !== 'FARM_ADMIN' || $actorFarmId === null || $actorFarmId <= 0) {
            throw new InvalidArgumentException('Bạn không có quyền xác nhận nguồn đơn hàng.');
        }

        if (($order['allocation_type'] ?? '') === 'MULTI') {
            throw new InvalidArgumentException('Đơn gom nhiều trại chỉ do Admin tổng xác nhận.');
        }

        foreach ($allocations as $alloc) {
            if ((int) $alloc['farm_id'] !== $actorFarmId) {
                throw new InvalidArgumentException('Admin trại chỉ được xác nhận đơn thuộc trại của mình.');
            }
        }
    }

    private function markNeedsCoordination(int $orderId): void
    {
        $this->db->table('orders')
            ->where('id', $orderId)
            ->where('status', 'PENDING_SOURCE')
            ->where('stock_deducted_at', null)
            ->update([
            'status' => 'NEEDS_COORDINATION',
        ]);
    }
}
