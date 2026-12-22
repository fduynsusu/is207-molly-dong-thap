<?php

namespace App\Libraries;

use CodeIgniter\Database\BaseConnection;
use Config\Database;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * CODE-17: Chuẩn bị hàng, tập kết đơn gom, bàn giao vận chuyển và giao thành công.
 *
 * - Chặn chuẩn bị / bàn giao khi chưa xác nhận nguồn (`stock_deducted_at IS NULL`)
 *   hoặc cọc đã xác minh (`VERIFIED`) chưa đủ `deposit_amount`.
 * - Lưu `orders.handed_over_at` khi bàn giao (idempotent, không ghi đè mốc cũ).
 * - Đã giao (`DELIVERED`) không tự đổi `payment_status`: vẫn hiển thị số COD còn phải thu.
 * - Từ chối mọi thao tác chéo trại của `FARM_ADMIN`.
 */
class FulfillmentService
{
    private BaseConnection $db;
    private PaymentService $payments;

    public function __construct(?BaseConnection $db = null, ?PaymentService $payments = null)
    {
        $this->db       = $db ?? Database::connect();
        $this->payments = $payments ?? new PaymentService($this->db);
    }

    /**
     * Transition an order/allocation into PREPARING once source is confirmed and deposit is sufficient.
     *
     * @return array{ok:bool, replayed:bool, status:string, message:string}
     */
    public function markPreparing(
        int $orderId,
        int $actorUserId,
        string $actorRole,
        ?int $actorFarmId = null,
        ?int $allocationId = null
    ): array {
        $this->db->transBegin();
        try {
            $order = $this->lockOrder($orderId);
            if ($order === null) {
                throw new InvalidArgumentException('Không tìm thấy đơn hàng #' . $orderId . '.');
            }

            if (in_array($order['status'], ['HANDED_OVER', 'DELIVERED', 'CANCELLED'], true)) {
                throw new InvalidArgumentException('Đơn ở trạng thái ' . $order['status'] . ' không thể chuyển sang chuẩn bị hàng.');
            }

            $allocations = $this->currentAllocations($orderId);
            if ($allocations === []) {
                throw new InvalidArgumentException('Đơn hàng chưa có phân bổ nguồn hiện hành.');
            }

            // Guard 1: Source must be confirmed (stock deducted).
            if ($order['stock_deducted_at'] === null) {
                throw new InvalidArgumentException('Chặn chuẩn bị hàng: đơn chưa được xác nhận nguồn và trừ tồn.');
            }

            // Guard 2: Verified deposit must cover required deposit_amount.
            $summary = $this->payments->summary($order);
            if ($summary['verified_deposit'] < $summary['deposit_required']) {
                throw new InvalidArgumentException(
                    sprintf(
                        'Chặn chuẩn bị hàng: cọc đã xác minh (%s) chưa đủ cọc yêu cầu (%s).',
                        ShippingFeeService::money($summary['verified_deposit']),
                        ShippingFeeService::money($summary['deposit_required'])
                    )
                );
            }

            $targetAllocs = $this->resolveAuthorizedAllocations(
                $order,
                $allocations,
                $actorRole,
                $actorFarmId,
                $allocationId,
                false
            );

            $updatedCount = 0;
            foreach ($targetAllocs as $alloc) {
                if ($alloc['source_status'] === 'CONFIRMED') {
                    $this->db->table('order_allocations')
                        ->where('id', (int) $alloc['id'])
                        ->update(['source_status' => 'PREPARING']);
                    $updatedCount++;
                }
            }

            $orderReplayed = $order['status'] === 'PREPARING' && $updatedCount === 0;
            if ($order['status'] === 'SOURCE_CONFIRMED') {
                $this->db->table('orders')
                    ->where('id', $orderId)
                    ->update(['status' => 'PREPARING']);
            }

            if ($this->db->transStatus() === false || $this->db->transCommit() === false) {
                throw new RuntimeException('Không thể lưu trạng thái chuẩn bị hàng.');
            }

            return [
                'ok'       => true,
                'replayed' => $orderReplayed,
                'status'   => 'PREPARING',
                'message'  => $orderReplayed
                    ? 'Phần hàng này đã ở trạng thái đang chuẩn bị (không ghi lặp).'
                    : 'Đã chuyển trạng thái chuẩn bị hàng (PREPARING).',
            ];
        } catch (Throwable $exception) {
            $this->db->transRollback();
            throw $exception;
        }
    }

    /**
     * Hand over an order to the shipping carrier and record `orders.handed_over_at` (O5).
     *
     * @return array{ok:bool, replayed:bool, status:string, handed_over_at:string, message:string}
     */
    public function handOver(
        int $orderId,
        int $actorUserId,
        string $actorRole,
        ?int $actorFarmId = null,
        ?string $now = null
    ): array {
        $timestamp = $now ?? date('Y-m-d H:i:s');

        $this->db->transBegin();
        try {
            $order = $this->lockOrder($orderId);
            if ($order === null) {
                throw new InvalidArgumentException('Không tìm thấy đơn hàng #' . $orderId . '.');
            }

            $allocations = $this->currentAllocations($orderId);
            if ($allocations === []) {
                throw new InvalidArgumentException('Đơn hàng chưa có phân bổ nguồn hiện hành.');
            }

            // Authorization first so cross-farm attempts are always rejected.
            $this->resolveAuthorizedAllocations($order, $allocations, $actorRole, $actorFarmId, null, true);

            // Idempotent replay if already handed over.
            if ($order['status'] === 'HANDED_OVER' && $order['handed_over_at'] !== null) {
                $this->db->transCommit();

                return [
                    'ok'             => true,
                    'replayed'       => true,
                    'status'         => 'HANDED_OVER',
                    'handed_over_at' => (string) $order['handed_over_at'],
                    'message'        => 'Đơn đã được bàn giao vận chuyển trước đó (giữ nguyên mốc bàn giao gốc).',
                ];
            }

            if (in_array($order['status'], ['DELIVERED', 'CANCELLED'], true)) {
                throw new InvalidArgumentException('Đơn ở trạng thái ' . $order['status'] . ' không thể bàn giao vận chuyển.');
            }

            // Guard 1: Source confirmed.
            if ($order['stock_deducted_at'] === null) {
                throw new InvalidArgumentException('Chặn bàn giao: đơn chưa được xác nhận nguồn và trừ tồn.');
            }

            // Guard 2: Deposit sufficient.
            $summary = $this->payments->summary($order);
            if ($summary['verified_deposit'] < $summary['deposit_required']) {
                throw new InvalidArgumentException(
                    sprintf(
                        'Chặn bàn giao: cọc đã xác minh (%s) chưa đủ cọc yêu cầu (%s).',
                        ShippingFeeService::money($summary['verified_deposit']),
                        ShippingFeeService::money($summary['deposit_required'])
                    )
                );
            }

            // Guard 3: Order must be PREPARING.
            if ($order['status'] !== 'PREPARING') {
                throw new InvalidArgumentException('Chặn bàn giao: đơn phải ở trạng thái PREPARING trước khi bàn giao vận chuyển.');
            }

            // Guard 4: For combined (MULTI) orders, all supplying farms must have prepared/consolidated their part.
            if (($order['allocation_type'] ?? '') === 'MULTI') {
                foreach ($allocations as $alloc) {
                    if (! in_array($alloc['source_status'], ['PREPARING', 'HANDED_OVER'], true)) {
                        throw new InvalidArgumentException(
                            sprintf(
                                'Chặn bàn giao đơn gom: phần hàng SKU %s tại trại #%d chưa chuẩn bị xong (trạng thái: %s).',
                                (string) $alloc['sku_code_snapshot'],
                                (int) $alloc['farm_id'],
                                (string) $alloc['source_status']
                            )
                        );
                    }
                }
            }

            foreach ($allocations as $alloc) {
                if ($alloc['source_status'] !== 'HANDED_OVER') {
                    $this->db->table('order_allocations')
                        ->where('id', (int) $alloc['id'])
                        ->update(['source_status' => 'HANDED_OVER']);
                }
            }

            $this->db->table('orders')
                ->where('id', $orderId)
                ->update([
                    'status'         => 'HANDED_OVER',
                    'handed_over_at' => $timestamp,
                ]);

            if ($this->db->transStatus() === false || $this->db->transCommit() === false) {
                throw new RuntimeException('Không thể lưu mốc bàn giao vận chuyển.');
            }

            return [
                'ok'             => true,
                'replayed'       => false,
                'status'         => 'HANDED_OVER',
                'handed_over_at' => $timestamp,
                'message'        => 'Đã bàn giao vận chuyển và lưu mốc handed_over_at: ' . $timestamp . '.',
            ];
        } catch (Throwable $exception) {
            $this->db->transRollback();
            throw $exception;
        }
    }

    /**
     * Mark a handed-over order as DELIVERED (O6).
     * Does NOT alter payment_status so unpaid COD balance remains visible.
     *
     * @return array{ok:bool, replayed:bool, status:string, cod_remaining:int, message:string}
     */
    public function markDelivered(int $orderId, string $actorRole): array
    {
        if ($actorRole !== 'SUPER_ADMIN') {
            throw new InvalidArgumentException('Chỉ Admin tổng mới có quyền xác nhận giao thành công.');
        }

        $this->db->transBegin();
        try {
            $order = $this->lockOrder($orderId);
            if ($order === null) {
                throw new InvalidArgumentException('Không tìm thấy đơn hàng #' . $orderId . '.');
            }

            $summary = $this->payments->summary($order);

            if ($order['status'] === 'DELIVERED') {
                $this->db->transCommit();

                return [
                    'ok'            => true,
                    'replayed'      => true,
                    'status'        => 'DELIVERED',
                    'cod_remaining' => (int) $summary['remaining'],
                    'message'       => 'Đơn đã ở trạng thái giao thành công (DELIVERED).',
                ];
            }

            if ($order['status'] !== 'HANDED_OVER') {
                throw new InvalidArgumentException('Chỉ đơn đã bàn giao vận chuyển (HANDED_OVER) mới được xác nhận giao thành công.');
            }

            $this->db->table('orders')
                ->where('id', $orderId)
                ->update(['status' => 'DELIVERED']);

            if ($this->db->transStatus() === false || $this->db->transCommit() === false) {
                throw new RuntimeException('Không thể cập nhật trạng thái giao thành công.');
            }

            $codRemaining = (int) $summary['remaining'];
            $msg          = $codRemaining > 0
                ? 'Đã xác nhận giao thành công. Lưu ý: đơn vẫn còn phải thu (COD) ' . ShippingFeeService::money($codRemaining) . '.'
                : 'Đã xác nhận giao thành công (đã thu đủ).';

            return [
                'ok'            => true,
                'replayed'      => false,
                'status'        => 'DELIVERED',
                'cod_remaining' => $codRemaining,
                'message'       => $msg,
            ];
        } catch (Throwable $exception) {
            $this->db->transRollback();
            throw $exception;
        }
    }

    /**
     * Check whether a combined (MULTI) order has all current allocations prepared for hub handover.
     *
     * @param list<array<string, mixed>> $allocations
     *
     * @return array{total:int, ready:int, all_ready:bool}
     */
    public function consolidationProgress(array $allocations): array
    {
        $total = count($allocations);
        $ready = 0;

        foreach ($allocations as $alloc) {
            if (in_array($alloc['source_status'], ['PREPARING', 'HANDED_OVER'], true)) {
                $ready++;
            }
        }

        return [
            'total'     => $total,
            'ready'     => $ready,
            'all_ready' => $total > 0 && $ready === $total,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function lockOrder(int $orderId): ?array
    {
        $row = $this->db->query('SELECT * FROM orders WHERE id = ? FOR UPDATE', [$orderId])->getRowArray();

        return is_array($row) ? $row : null;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function currentAllocations(int $orderId): array
    {
        return $this->db->table('order_allocations oa')
            ->select('oa.*, oi.sku_id, oi.sku_code_snapshot, oi.product_name_snapshot, oi.sale_unit_snapshot, f.name AS farm_name')
            ->join('order_items oi', 'oi.id = oa.order_item_id')
            ->join('farms f', 'f.id = oa.farm_id')
            ->where('oi.order_id', $orderId)
            ->where('oa.is_current', 1)
            ->orderBy('oa.farm_id', 'ASC')
            ->orderBy('oa.id', 'ASC')
            ->get()
            ->getResultArray();
    }

    /**
     * @param array<string, mixed>       $order
     * @param list<array<string, mixed>> $allocations
     *
     * @return list<array<string, mixed>>
     */
    private function resolveAuthorizedAllocations(
        array $order,
        array $allocations,
        string $actorRole,
        ?int $actorFarmId,
        ?int $allocationId,
        bool $isHandover
    ): array {
        if ($actorRole === 'SUPER_ADMIN') {
            if ($allocationId === null) {
                return $allocations;
            }
            $filtered = array_values(array_filter(
                $allocations,
                static fn (array $a): bool => (int) $a['id'] === $allocationId
            ));
            if ($filtered === []) {
                throw new InvalidArgumentException('Không tìm thấy phân bổ #' . $allocationId . ' thuộc đơn hàng này.');
            }

            return $filtered;
        }

        if ($actorRole !== 'FARM_ADMIN' || $actorFarmId === null || $actorFarmId <= 0) {
            throw new InvalidArgumentException('Bạn không có quyền thực hiện thao tác vận hành này.');
        }

        if ($isHandover && ($order['allocation_type'] ?? '') === 'MULTI') {
            throw new InvalidArgumentException('Đơn gom nhiều trại chỉ do Admin tổng bàn giao vận chuyển từ trại đầu mối.');
        }

        $farmAllocs = array_values(array_filter(
            $allocations,
            static fn (array $a): bool => (int) $a['farm_id'] === $actorFarmId
        ));

        if ($farmAllocs === []) {
            throw new InvalidArgumentException('Từ chối thao tác chéo trại: đơn hàng không thuộc phạm vi trại của bạn.');
        }

        if ($allocationId !== null) {
            $matching = array_values(array_filter(
                $farmAllocs,
                static fn (array $a): bool => (int) $a['id'] === $allocationId
            ));
            if ($matching === []) {
                throw new InvalidArgumentException('Từ chối thao tác chéo trại: phần hàng không thuộc phạm vi trại của bạn.');
            }

            return $matching;
        }

        return $farmAllocs;
    }
}
