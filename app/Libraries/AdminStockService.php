<?php

namespace App\Libraries;

use App\Models\StockMovementModel;
use CodeIgniter\Database\BaseConnection;
use Config\Database;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * Handles farm stock adjustments with atomic transactions, negative-stock prevention,
 * audit logging into stock_movements, and idempotency protection.
 */
class AdminStockService
{
    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? Database::connect();
    }

    /**
     * Adjust stock for a single (farm_id, sku_id) pair.
     *
     * @return array{farm_id:int, sku_id:int, previous_quantity:int, new_quantity:int, quantity_delta:int, idempotent_replay:bool}
     */
    public function adjustStock(
        int $farmId,
        int $skuId,
        int $quantityDelta,
        string $reason,
        int $performedBy,
        ?string $clientIdempotencyKey = null
    ): array {
        $cleanReason = trim($reason);
        if ($cleanReason === '') {
            throw new InvalidArgumentException('Vui lòng nhập lý do điều chỉnh tồn kho.');
        }

        if ($quantityDelta === 0) {
            throw new InvalidArgumentException('Số lượng điều chỉnh phải khác 0.');
        }

        if ($farmId <= 0 || $skuId <= 0) {
            throw new InvalidArgumentException('Trại hoặc SKU không hợp lệ.');
        }

        $farm = $this->db->table('farms')->where('id', $farmId)->get()->getRowArray();
        if (! is_array($farm)) {
            throw new InvalidArgumentException('Không tìm thấy trại #' . $farmId . '.');
        }

        $sku = $this->db->table('skus')->where('id', $skuId)->get()->getRowArray();
        if (! is_array($sku)) {
            throw new InvalidArgumentException('Không tìm thấy SKU #' . $skuId . '.');
        }

        $rawKey         = trim((string) $clientIdempotencyKey);
        $idempotencyKey = 'ADJUST:' . ($rawKey !== '' ? $rawKey : bin2hex(random_bytes(16)));

        // Fast idempotency check before acquiring row locks.
        $existingMovement = $this->db->table('stock_movements')
            ->where('idempotency_key', $idempotencyKey)
            ->get()
            ->getRowArray();

        if (is_array($existingMovement)) {
            $currentRow = $this->db->table('farm_stocks')
                ->where(['farm_id' => $farmId, 'sku_id' => $skuId])
                ->get()
                ->getRowArray();
            $currentQty = is_array($currentRow) ? (int) $currentRow['stock_quantity'] : 0;

            return [
                'farm_id'           => $farmId,
                'sku_id'            => $skuId,
                'previous_quantity' => $currentQty - (int) $existingMovement['quantity_delta'],
                'new_quantity'      => $currentQty,
                'quantity_delta'    => (int) $existingMovement['quantity_delta'],
                'idempotent_replay' => true,
            ];
        }

        $this->db->transBegin();
        try {
            $row = $this->db->query(
                'SELECT stock_quantity FROM farm_stocks WHERE farm_id = ? AND sku_id = ? FOR UPDATE',
                [$farmId, $skuId]
            )->getRowArray();

            $hasRow     = is_array($row);
            $currentQty = $hasRow ? (int) $row['stock_quantity'] : 0;
            $newQty     = $currentQty + $quantityDelta;

            if ($newQty < 0) {
                throw new InvalidArgumentException(
                    sprintf('Tồn kho không được âm (hiện tại: %d, điều chỉnh: %d).', $currentQty, $quantityDelta)
                );
            }

            if ($hasRow) {
                $this->db->table('farm_stocks')
                    ->where(['farm_id' => $farmId, 'sku_id' => $skuId])
                    ->update(['stock_quantity' => $newQty]);
            } else {
                $this->db->table('farm_stocks')->insert([
                    'farm_id'        => $farmId,
                    'sku_id'         => $skuId,
                    'stock_quantity' => $newQty,
                ]);
            }

            $this->db->table('stock_movements')->insert([
                'farm_id'             => $farmId,
                'sku_id'              => $skuId,
                'order_allocation_id' => null,
                'movement_type'       => StockMovementModel::TYPE_ADJUST,
                'quantity_delta'      => $quantityDelta,
                'performed_by'        => $performedBy,
                'inspection_note'     => mb_substr($cleanReason, 0, 500),
                'idempotency_key'     => $idempotencyKey,
                'created_at'          => date('Y-m-d H:i:s'),
            ]);

            if ($this->db->transStatus() === false || $this->db->transCommit() === false) {
                throw new RuntimeException('Không thể lưu điều chỉnh tồn kho.');
            }

            return [
                'farm_id'           => $farmId,
                'sku_id'            => $skuId,
                'previous_quantity' => $currentQty,
                'new_quantity'      => $newQty,
                'quantity_delta'    => $quantityDelta,
                'idempotent_replay' => false,
            ];
        } catch (Throwable $exception) {
            $this->db->transRollback();
            throw $exception;
        }
    }
}
