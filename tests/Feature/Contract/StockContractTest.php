<?php

namespace Tests\Feature\Contract;

use Tests\Support\ContractTestCase;
use Throwable;

/**
 * CODE-04 · Nhóm Kho (docs/code-04-contract.md §4, §5.3 K1).
 * confirmAndDeduct() is a reference sketch of the K1 transaction for CODE-15, not production code.
 */
final class StockContractTest extends ContractTestCase
{
    public function testAllBusinessTablesUseInnoDbForTransactionsAndRowLocks(): void
    {
        $engines = $this->db->query(
            "SELECT DISTINCT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME <> 'migrations'"
        )->getResultArray();

        $this->assertSame(['InnoDB'], array_column($engines, 'ENGINE'));
    }

    public function testConfirmDeductsEverySourceAndRecordsMovements(): void
    {
        $superAdmin = $this->createUser('SUPER_ADMIN');
        [$orderId] = $this->multiFarmOrder('MOLLY-DEN-CON', [[1, 100], [2, 50]]);

        $this->assertTrue($this->confirmAndDeduct($orderId, $superAdmin));

        $this->assertSame(20, $this->stock(1, 'MOLLY-DEN-CON'));
        $this->assertSame(30, $this->stock(2, 'MOLLY-DEN-CON'));
        $this->assertSame(2, $this->rows('stock_movements', ['movement_type' => 'DEDUCT']));
        $this->assertSame(-150, (int) $this->db->query('SELECT SUM(quantity_delta) AS n FROM stock_movements')->getRow()->n);
        $order = $this->db->table('orders')->where('id', $orderId)->get()->getRow();
        $this->assertSame('SOURCE_CONFIRMED', $order->status);
        $this->assertNotNull($order->stock_deducted_at);
        $this->assertSame(2, $this->rows('order_allocations', ['source_status' => 'CONFIRMED']));
    }

    /** Report §5.2 example: a combined order short at one farm leaves stock at every farm unchanged. */
    public function testShortageAtOneSourceRollsBackEverything(): void
    {
        $superAdmin = $this->createUser('SUPER_ADMIN');
        $orderId = $this->createOrder(['allocation_type' => 'MULTI', 'hub_farm_id' => 1]);
        $molly = $this->addItem($orderId, 'MOLLY-DEN-CAP', 10);
        $guppy = $this->addItem($orderId, 'GUPPY-FR-CAP', 2);
        // MOLLY-DEN-CAP from Sa Đéc is fine; GUPPY-FR-CAP from Cao Lãnh has 0 in stock.
        $this->allocate($orderId, [[$molly, 2, 10], [$guppy, 1, 2]], $superAdmin, 'Phương án thử thiếu hàng');

        $this->assertFalse($this->confirmAndDeduct($orderId, $superAdmin));

        $this->assertSame(20, $this->stock(2, 'MOLLY-DEN-CAP'));
        $this->assertSame(0, $this->stock(1, 'GUPPY-FR-CAP'));
        $this->assertSame(0, $this->rows('stock_movements'));
        $order = $this->db->table('orders')->where('id', $orderId)->get()->getRow();
        $this->assertNull($order->stock_deducted_at);
        $this->assertSame('NEEDS_COORDINATION', $order->status);
        $this->assertSame(0, $this->rows('order_allocations', ['source_status' => 'CONFIRMED']));
    }

    public function testRepeatedDeductionWithSameKeyDeductsOnlyOnce(): void
    {
        $farmAdmin = $this->createUser('FARM_ADMIN', 1);
        [$orderId, $allocationIds] = $this->multiFarmOrder('MOLLY-DEN-CAP', [[1, 5]]);
        $this->assertTrue($this->confirmAndDeduct($orderId, $farmAdmin));

        // Replay pattern: claim the movement key first; deduct only if the claim succeeded.
        $this->db->transBegin();
        $this->db->query(
            'INSERT IGNORE INTO stock_movements (farm_id, sku_id, order_allocation_id, movement_type, quantity_delta, performed_by, idempotency_key, created_at)
             VALUES (1, 2, ?, \'DEDUCT\', -5, ?, ?, ?)',
            [$allocationIds[0], $farmAdmin, 'DEDUCT:' . $allocationIds[0], self::NOW]
        );
        $claimed = $this->db->affectedRows();
        if ($claimed === 1) {
            $this->db->query('UPDATE farm_stocks SET stock_quantity = stock_quantity - 5 WHERE farm_id = 1 AND sku_id = 2');
            $this->db->transCommit();
        } else {
            $this->db->transRollback();
        }

        $this->assertSame(0, $claimed);
        $this->assertSame(30, $this->stock(1, 'MOLLY-DEN-CAP'));
        $this->assertSame(1, $this->rows('stock_movements'));
        $this->assertSame(1062, $this->insertErrorCode('stock_movements', [
            'farm_id' => 1, 'sku_id' => 2, 'movement_type' => 'DEDUCT', 'quantity_delta' => -5,
            'idempotency_key' => 'DEDUCT:' . $allocationIds[0], 'created_at' => self::NOW,
        ]));
    }

    public function testMovementWithoutIdempotencyKeyIsRejected(): void
    {
        $code = $this->insertErrorCode('stock_movements', [
            'farm_id' => 1, 'sku_id' => 1, 'movement_type' => 'ADJUST', 'quantity_delta' => 1,
            'idempotency_key' => null, 'created_at' => self::NOW,
        ]);

        $this->assertSame(1048, $code); // Column cannot be null
    }

    /** Documents decision L1: without a CHECK, only the application prevents negative stock. */
    public function testSchemaDoesNotYetBlockNegativeStock(): void
    {
        $db = $this->lenient();
        try {
            $this->assertTrue($db->query('UPDATE farm_stocks SET stock_quantity = -1 WHERE farm_id = 1 AND sku_id = 3'));
        } finally {
            $db->close();
        }
        $this->assertSame(-1, $this->stock(1, 'GUPPY-FR-CAP'));
    }

    /** @return array{0:int,1:list<int>} order id and allocation ids */
    private function multiFarmOrder(string $skuCode, array $farmQuantities): array
    {
        $total = array_sum(array_column($farmQuantities, 1));
        $orderId = $this->createOrder(['allocation_type' => count($farmQuantities) > 1 ? 'MULTI' : 'SINGLE', 'hub_farm_id' => 1]);
        $itemId = $this->addItem($orderId, $skuCode, $total);
        $changeId = $this->allocate($orderId, array_map(static fn ($fq) => [$itemId, $fq[0], $fq[1]], $farmQuantities));
        $ids = array_map('intval', array_column(
            $this->db->table('order_allocations')->select('id')->where('allocation_change_id', $changeId)->orderBy('id')->get()->getResultArray(),
            'id'
        ));

        return [$orderId, $ids];
    }

    /** K1 sketch: lock every source row, deduct all or nothing, record movements, then mark the order. */
    private function confirmAndDeduct(int $orderId, int $userId): bool
    {
        $allocations = $this->db->query(
            'SELECT oa.id, oa.farm_id, oi.sku_id, oa.quantity FROM order_allocations oa
               JOIN order_items oi ON oi.id = oa.order_item_id
              WHERE oi.order_id = ? AND oa.is_current = 1 ORDER BY oa.farm_id, oi.sku_id',
            [$orderId]
        )->getResultArray();

        $this->db->transBegin();
        try {
            foreach ($allocations as $a) {
                $this->db->query('SELECT stock_quantity FROM farm_stocks WHERE farm_id = ? AND sku_id = ? FOR UPDATE', [$a['farm_id'], $a['sku_id']]);
            }
            foreach ($allocations as $a) {
                $this->db->query(
                    'UPDATE farm_stocks SET stock_quantity = stock_quantity - ? WHERE farm_id = ? AND sku_id = ? AND stock_quantity >= ?',
                    [$a['quantity'], $a['farm_id'], $a['sku_id'], $a['quantity']]
                );
                if ($this->db->affectedRows() !== 1) {
                    throw new \RuntimeException('Insufficient stock at farm ' . $a['farm_id']);
                }
                $recorded = $this->db->table('stock_movements')->insert([
                    'farm_id' => $a['farm_id'], 'sku_id' => $a['sku_id'], 'order_allocation_id' => $a['id'],
                    'movement_type' => 'DEDUCT', 'quantity_delta' => -$a['quantity'], 'performed_by' => $userId,
                    'idempotency_key' => 'DEDUCT:' . $a['id'], 'created_at' => self::NOW,
                ]);
                if ($recorded === false) {
                    throw new \RuntimeException('Stock movement already recorded');
                }
                $this->db->table('order_allocations')->where('id', $a['id'])->update(['source_status' => 'CONFIRMED', 'confirmed_at' => self::NOW]);
            }
            $this->db->table('orders')->where('id', $orderId)->update(['stock_deducted_at' => self::NOW, 'status' => 'SOURCE_CONFIRMED']);
            $this->db->transCommit();

            return true;
        } catch (Throwable) {
            $this->db->transRollback();
            $this->db->table('orders')->where('id', $orderId)->update(['status' => 'NEEDS_COORDINATION']);

            return false;
        }
    }
}
