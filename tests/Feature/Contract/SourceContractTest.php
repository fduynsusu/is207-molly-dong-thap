<?php

namespace Tests\Feature\Contract;

use Tests\Support\ContractTestCase;

/** CODE-04 · Nhóm Chọn nguồn (docs/code-04-contract.md §5.2 S1–S2). */
final class SourceContractTest extends ContractTestCase
{
    /**
     * S1 reference query: active farms that can supply every line, nearest first (Haversine,
     * R = 6371 km). Shipping point is next to Cao Lãnh, but Cao Lãnh has 0 GUPPY-FR-CAP.
     */
    public function testNearestFarmMustCoverTheWholeOrder(): void
    {
        $orderId = $this->createOrder();
        $this->addItem($orderId, 'GUPPY-FR-CAP', 2);
        $this->addItem($orderId, 'MOLLY-DEN-CON', 10);

        $farms = $this->db->query(
            'SELECT f.id,
                    ST_Distance_Sphere(POINT(f.longitude, f.latitude), POINT(o.shipping_longitude, o.shipping_latitude), 6371000) / 1000 AS km
               FROM farms f
               JOIN orders o ON o.id = ?
              WHERE f.is_active = 1
                AND NOT EXISTS (
                    SELECT 1 FROM order_items oi
                    LEFT JOIN farm_stocks fs ON fs.farm_id = f.id AND fs.sku_id = oi.sku_id
                     WHERE oi.order_id = o.id AND COALESCE(fs.stock_quantity, 0) < oi.quantity)
              ORDER BY km',
            [$orderId]
        )->getResultArray();

        // Cao Lãnh (nearest, ~1 km) is excluded: "gần thiếu, xa đủ" picks Sa Đéc.
        $this->assertSame([2], array_map('intval', array_column($farms, 'id')));
        $this->assertGreaterThan(15, (float) $farms[0]['km']);
    }

    public function testNoSingleFarmCanSupplyLeadsToCoordination(): void
    {
        $orderId = $this->createOrder();
        $this->addItem($orderId, 'MOLLY-DEN-CON', 150); // 120 + 80 in total, no farm alone

        $candidates = $this->db->query(
            'SELECT fs.farm_id FROM farm_stocks fs JOIN order_items oi ON oi.sku_id = fs.sku_id
              WHERE oi.order_id = ? AND fs.stock_quantity >= oi.quantity',
            [$orderId]
        )->getResultArray();

        $this->assertSame([], $candidates);
        $this->db->table('orders')->where('id', $orderId)->update(['status' => 'NEEDS_COORDINATION']);
        $this->assertSame(0, $this->rows('order_allocations'));
    }

    public function testMultiFarmPlanSumsToOrderedQuantityWithHubFarm(): void
    {
        $superAdmin = $this->createUser('SUPER_ADMIN');
        $orderId = $this->createOrder(['status' => 'NEEDS_COORDINATION']);
        $itemId = $this->addItem($orderId, 'MOLLY-DEN-CON', 150);

        $this->allocate($orderId, [[$itemId, 1, 100], [$itemId, 2, 50]], $superAdmin, 'Gom 2 trại, đầu mối Cao Lãnh');
        $this->db->table('orders')->where('id', $orderId)
            ->update(['allocation_type' => 'MULTI', 'hub_farm_id' => 1, 'status' => 'PENDING_SOURCE']);

        $sum = $this->db->query(
            'SELECT oi.quantity, SUM(oa.quantity) AS allocated FROM order_items oi
               JOIN order_allocations oa ON oa.order_item_id = oi.id AND oa.is_current = 1
              WHERE oi.id = ? GROUP BY oi.id, oi.quantity',
            [$itemId]
        )->getRowArray();
        $this->assertSame((int) $sum['quantity'], (int) $sum['allocated']);
        $this->assertSame('1', (string) $this->db->table('orders')->where('id', $orderId)->get()->getRow()->hub_farm_id);
    }

    public function testChangingSourceBeforeDeductionKeepsHistory(): void
    {
        $superAdmin = $this->createUser('SUPER_ADMIN');
        $orderId = $this->createOrder();
        $itemId = $this->addItem($orderId, 'GUPPY-FR-CAP', 5);
        $this->allocate($orderId, [[$itemId, 1, 5]]); // automatic plan, changed_by NULL

        // S2: in one transaction, retire the old plan and record the new one.
        $this->assertNull($this->db->table('orders')->where('id', $orderId)->get()->getRow()->stock_deducted_at);
        $this->db->transStart();
        $this->db->table('order_allocations')->where('order_item_id', $itemId)->update(['is_current' => 0]);
        $this->allocate($orderId, [[$itemId, 2, 5]], $superAdmin, 'Cao Lãnh hết GUPPY-FR-CAP');
        $this->db->transComplete();

        $this->assertTrue($this->db->transStatus());
        $this->assertSame(2, $this->rows('allocation_changes', ['order_id' => $orderId]));
        $this->assertSame(2, $this->rows('order_allocations', ['order_item_id' => $itemId]));
        $current = $this->db->table('order_allocations')->where(['order_item_id' => $itemId, 'is_current' => 1])->get()->getResultArray();
        $this->assertCount(1, $current);
        $this->assertSame('2', (string) $current[0]['farm_id']);
    }

    public function testAllocationMustBelongToAnAllocationChange(): void
    {
        $orderId = $this->createOrder();
        $itemId = $this->addItem($orderId, 'MOLLY-DEN-CON', 1);

        $code = $this->insertErrorCode('order_allocations', [
            'order_item_id' => $itemId, 'farm_id' => 1, 'quantity' => 1,
            'allocation_change_id' => 999, 'source_status' => 'ASSIGNED', 'created_at' => self::NOW,
        ]);

        $this->assertSame(1452, $code);
    }
}
