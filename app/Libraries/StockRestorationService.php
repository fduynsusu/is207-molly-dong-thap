<?php

namespace App\Libraries;

use CodeIgniter\Database\BaseConnection;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

class StockRestorationService
{
    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? db_connect();
    }

    public function restore(
        int $allocationId,
        int $actorId,
        int $receivingFarmId,
        int $quantity,
        string $inspectionNote,
        bool $inspected
    ): array {
        $inspectionNote = trim($inspectionNote);

        if ($quantity <= 0) {
            throw new InvalidArgumentException(
                'Số lượng hoàn phải lớn hơn 0.'
            );
        }

        if (! $inspected || $inspectionNote === '') {
            throw new InvalidArgumentException(
                'Cần kiểm tra hàng thực tế trước khi hoàn tồn.'
            );
        }

        if (mb_strlen($inspectionNote) > 400) {
            throw new InvalidArgumentException(
                'Ghi chú kiểm tra tối đa 400 ký tự.'
            );
        }

        $actor = $this->db->table('users')
            ->where('id', $actorId)
            ->where('is_active', 1)
            ->get()
            ->getRowArray();

        if (
            ! $actor
            || ! in_array(
                $actor['role'],
                ['SUPER_ADMIN', 'FARM_ADMIN'],
                true
            )
        ) {
            throw new InvalidArgumentException(
                'Không có quyền hoàn tồn.'
            );
        }

        $target = $this->db->table('order_allocations oa')
            ->select('oi.order_id')
            ->join('order_items oi', 'oi.id = oa.order_item_id')
            ->where('oa.id', $allocationId)
            ->get()
            ->getRowArray();

        if (! $target) {
            throw new InvalidArgumentException(
                'Không tìm thấy phân bổ nguồn hàng.'
            );
        }

        $this->db->transBegin();

        try {
            $order = $this->db->query(
                'SELECT * FROM orders WHERE id = ? FOR UPDATE',
                [$target['order_id']]
            )->getRowArray();

            $allocation = $this->db->query(
                'SELECT oa.*, oi.sku_id, oi.order_id
                 FROM order_allocations oa
                 JOIN order_items oi
                    ON oi.id = oa.order_item_id
                 WHERE oa.id = ?
                 FOR UPDATE',
                [$allocationId]
            )->getRowArray();

            if (! $order || ! $allocation) {
                throw new RuntimeException(
                    'Dữ liệu đơn hoặc phân bổ không tồn tại.'
                );
            }

            if ($order['status'] !== 'CANCELLED') {
                throw new InvalidArgumentException(
                    'Chỉ hoàn tồn đối với đơn đã hủy.'
                );
            }

            if (empty($order['stock_deducted_at'])) {
                throw new InvalidArgumentException(
                    'Đơn chưa trừ tồn, không được hoàn tồn.'
                );
            }

            if ((int) $allocation['is_current'] !== 1) {
                throw new InvalidArgumentException(
                    'Không hoàn tồn cho phân bổ nguồn cũ.'
                );
            }

            $this->assertScope(
                $actor,
                $allocation,
                $receivingFarmId
            );

            $farm = $this->db->table('farms')
                ->where('id', $receivingFarmId)
                ->get()
                ->getRowArray();

            if (! $farm) {
                throw new InvalidArgumentException(
                    'Trại thực nhận không tồn tại.'
                );
            }

            $cancellation = $this->db->table('cancellations')
                ->where('order_id', $order['id'])
                ->get()
                ->getRowArray();

            if (! $cancellation) {
                throw new RuntimeException(
                    'Không tìm thấy quyết định hủy đơn.'
                );
            }

            $key = 'RESTORE:'
                . $allocationId
                . ':'
                . $cancellation['id'];

            // Chống gửi lặp cùng một quyết định hoàn tồn.
            $existing = $this->db->table('stock_movements')
                ->where('idempotency_key', $key)
                ->get()
                ->getRowArray();

            if ($existing) {
                if (
                    (int) $existing['quantity_delta'] !== $quantity
                    || (int) $existing['farm_id'] !== $receivingFarmId
                ) {
                    throw new InvalidArgumentException(
                        'Phân bổ đã được xử lý hoàn tồn trước đó.'
                    );
                }

                if (! $this->db->transCommit()) {
                    throw new RuntimeException(
                        'Không thể hoàn tất giao dịch.'
                    );
                }

                return [
                    'restored' => true,
                    'movement' => $existing,
                    'replayed' => true,
                ];
            }

            // Đối chiếu lịch sử biến động thực tế.
            $movements = $this->db->query(
                'SELECT *
                 FROM stock_movements
                 WHERE order_allocation_id = ?
                 FOR UPDATE',
                [$allocationId]
            )->getResultArray();

            $deducted = 0;
            $restored = 0;

            foreach ($movements as $movement) {
                $delta = (int) $movement['quantity_delta'];

                if ($movement['movement_type'] === 'DEDUCT') {
                    $deducted += abs(min(0, $delta));
                }

                if ($movement['movement_type'] === 'RESTORE') {
                    $restored += max(0, $delta);
                }
            }

            $remaining = max(0, $deducted - $restored);

            if ($remaining === 0) {
                throw new InvalidArgumentException(
                    'Không còn số lượng đã trừ để hoàn tồn.'
                );
            }

            if ($quantity > $remaining) {
                throw new InvalidArgumentException(
                    'Số lượng hoàn vượt quá lượng được phép hoàn: '
                    . $remaining
                );
            }

            $skuId = (int) $allocation['sku_id'];

            // Tạo bản ghi tồn nếu trại thực nhận chưa có SKU này.
            // Không thay đổi tồn của bản ghi đã có.
            $this->db->query(
                'INSERT INTO farm_stocks
                    (farm_id, sku_id, stock_quantity)
                 VALUES (?, ?, 0)
                 ON DUPLICATE KEY UPDATE
                    stock_quantity = stock_quantity',
                [$receivingFarmId, $skuId]
            );

            $stock = $this->db->query(
                'SELECT stock_quantity
                 FROM farm_stocks
                 WHERE farm_id = ? AND sku_id = ?
                 FOR UPDATE',
                [$receivingFarmId, $skuId]
            )->getRowArray();

            if (! $stock) {
                throw new RuntimeException(
                    'Không tìm thấy bản ghi tồn kho.'
                );
            }

            $this->db->query(
                'UPDATE farm_stocks
                 SET stock_quantity = stock_quantity + ?
                 WHERE farm_id = ? AND sku_id = ?',
                [$quantity, $receivingFarmId, $skuId]
            );

            $note = empty($order['handed_over_at'])
                ? '[TRƯỚC BÀN GIAO] '
                : '[SAU BÀN GIAO] ';

            $this->db->table('stock_movements')->insert([
                'farm_id'             => $receivingFarmId,
                'sku_id'              => $skuId,
                'order_allocation_id' => $allocationId,
                'movement_type'       => 'RESTORE',
                'quantity_delta'      => $quantity,
                'performed_by'        => $actorId,
                'inspection_note'     => $note . $inspectionNote,
                'idempotency_key'     => $key,
                'created_at'          => date('Y-m-d H:i:s'),
            ]);

            $movementId = (int) $this->db->insertID();

            if (
                $this->db->transStatus() === false
                || $this->db->transCommit() === false
            ) {
                throw new RuntimeException(
                    'Không thể hoàn tồn. Giao dịch đã bị hủy.'
                );
            }

            return [
                'restored' => true,
                'movement' => $this->db->table('stock_movements')
                    ->where('id', $movementId)
                    ->get()
                    ->getRowArray(),
                'replayed' => false,
            ];

        } catch (Throwable $e) {
            $this->db->transRollback();

            throw $e;
        }
    }

    private function assertScope(
        array $actor,
        array $allocation,
        int $receivingFarmId
    ): void {
        if ($actor['role'] === 'SUPER_ADMIN') {
            return;
        }

        $farmId = (int) $actor['farm_id'];

        if (
            $farmId <= 0
            || (int) $allocation['farm_id'] !== $farmId
            || $receivingFarmId !== $farmId
        ) {
            throw new InvalidArgumentException(
                'Admin trại chỉ được hoàn tồn trong phạm vi trại mình.'
            );
        }
    }
}