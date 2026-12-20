<?php

namespace Tests\Feature;

use App\Libraries\AuthService;
use App\Libraries\SourceAllocationService;
use CodeIgniter\Test\FeatureTestTrait;
use Config\Database;
use Config\Security;
use Config\Services;
use InvalidArgumentException;
use Tests\Support\ContractTestCase;

final class SourceAllocationTest extends ContractTestCase
{
    use FeatureTestTrait;
    public function testNearEnoughSelectsNearestFarmAndCalculatesHaversineFee(): void
    {
        // DemoSeeder: Cao Lãnh (farm 1) has 120 MOLLY-DEN-CON; shipping point is near Cao Lãnh.
        $orderId = $this->createOrder();
        $this->addItem($orderId, 'MOLLY-DEN-CON', 10);

        $res = (new SourceAllocationService($this->db))->proposeInitialAllocation($orderId);

        $this->assertSame('PENDING_SOURCE', $res['status']);
        $this->assertSame('SINGLE_FARM_FOUND', $res['reason']);
        $this->assertSame(1, $res['farm_id']);
        $this->assertGreaterThanOrEqual(30000, $res['estimated_shipping_fee']);

        $order = $this->db->table('orders')->where('id', $orderId)->get()->getRowArray();
        $this->assertSame('SINGLE', $order['allocation_type']);
        $this->assertNull($order['hub_farm_id']);
    }

    public function testNearShortFarEnoughSelectsFartherFarm(): void
    {
        // Cao Lãnh (farm 1) has 0 GUPPY-FR-CAP; Sa Đéc (farm 2) has 25.
        $orderId = $this->createOrder();
        $this->addItem($orderId, 'GUPPY-FR-CAP', 2);
        $this->addItem($orderId, 'MOLLY-DEN-CON', 10);

        $res = (new SourceAllocationService($this->db))->proposeInitialAllocation($orderId);

        $this->assertSame('PENDING_SOURCE', $res['status']);
        $this->assertSame(2, $res['farm_id']);
        $this->assertGreaterThan(15.0, (float) $res['distance_km']);
        $this->assertGreaterThan(30000, $res['estimated_shipping_fee']);
    }

    public function testCombinedOrderCoordinationAndTotalShortageAndUnclearAddress(): void
    {
        Database::seeder('tests')->call('AuthDemoSeeder');
        $superAdmin = $this->db->table('users')->where('email', 'superadmin@aquafish.local')->get()->getRowArray();
        $farmAdmin1 = $this->db->table('users')->where('email', 'farm1@aquafish.local')->get()->getRowArray();
        $service    = new SourceAllocationService($this->db);

        // 1. Unclear address (NULL lat/lng) -> NEEDS_COORDINATION.
        $unclearOrderId = $this->createOrder(['shipping_latitude' => null, 'shipping_longitude' => null]);
        $this->addItem($unclearOrderId, 'MOLLY-DEN-CON', 5);
        $unclearRes = $service->proposeInitialAllocation($unclearOrderId);
        $this->assertSame('NEEDS_COORDINATION', $unclearRes['status']);
        $this->assertSame('UNCLEAR_ADDRESS', $unclearRes['reason']);

        // 2. Total shortage (120 + 80 = 200 < 250) -> NEEDS_COORDINATION.
        $shortOrderId = $this->createOrder();
        $shortItemId  = $this->addItem($shortOrderId, 'MOLLY-DEN-CON', 250);
        $shortRes     = $service->proposeInitialAllocation($shortOrderId);
        $this->assertSame('NEEDS_COORDINATION', $shortRes['status']);

        try {
            $service->coordinateOrder($shortOrderId, [$shortItemId => [1 => 120, 2 => 80]], 1, (int) $superAdmin['id'], 'Thử gom thiếu');
            $this->fail('Expected InvalidArgumentException when sum does not match ordered quantity.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('Tổng phân bổ', $e->getMessage());
        }

        // 3. Combined enough (150 = 100 from farm 1 + 50 from farm 2) -> MULTI with hub_farm_id = 1.
        $multiOrderId = $this->createOrder();
        $multiItemId  = $this->addItem($multiOrderId, 'MOLLY-DEN-CON', 150);
        $proposeRes   = $service->proposeInitialAllocation($multiOrderId);
        $this->assertSame('NEEDS_COORDINATION', $proposeRes['status']);

        $security = config(Security::class);
        Services::resetSingle('security');
        $sec = Services::security();
        $_COOKIE[$security->cookieName] = $sec->getHash();

        $coordRes = $this->withSession([AuthService::SESSION_KEY => $superAdmin])
            ->post("/admin/allocations/{$multiOrderId}/coordinate", [
                $sec->getTokenName() => $sec->getHash(),
                'alloc'              => [(string) $multiItemId => ['1' => '100', '2' => '50']],
                'hub_farm_id'        => '1',
                'reason'             => 'Gom 2 trại, đầu mối Cao Lãnh',
            ]);
        $coordRes->assertRedirectTo('/admin/allocations/' . $multiOrderId);

        $order = $this->db->table('orders')->where('id', $multiOrderId)->get()->getRowArray();
        $this->assertSame('PENDING_SOURCE', $order['status']);
        $this->assertSame('MULTI', $order['allocation_type']);
        $this->assertSame('1', (string) $order['hub_farm_id']);
        $this->assertSame(1, $this->rows('allocation_changes', ['order_id' => $multiOrderId]));

        // Farm Admin 1 cannot coordinate (403) and cannot view farm 2's exclusive order (403).
        $farm2OrderId = $this->createOrder();
        $this->addItem($farm2OrderId, 'GUPPY-FR-CAP', 2);
        $service->proposeInitialAllocation($farm2OrderId);

        $this->withSession([AuthService::SESSION_KEY => $farmAdmin1])
            ->get("/admin/allocations/{$farm2OrderId}")
            ->assertStatus(403);

        Services::resetSingle('security');
        $sec2 = Services::security();
        $_COOKIE[$security->cookieName] = $sec2->getHash();
        $this->withSession([AuthService::SESSION_KEY => $farmAdmin1])
            ->post("/admin/allocations/{$multiOrderId}/coordinate", [
                $sec2->getTokenName() => $sec2->getHash(),
                'reason'              => 'Unauthorized',
            ])->assertStatus(403);
    }
}
