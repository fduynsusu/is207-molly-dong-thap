<?php

namespace Tests\Feature;

use App\Libraries\SourceAllocationService;
use App\Libraries\SourceConfirmationService;
use Config\Database;
use InvalidArgumentException;
use Tests\Support\ContractTestCase;

final class SourceConfirmationTest extends ContractTestCase
{
    public function testFarmAdminConfirmsSingleOrderAndReplayDeductsOnlyOnce(): void
    {
        Database::seeder('tests')->call('AuthDemoSeeder');
        $farmAdmin1 = $this->db->table('users')->where('email', 'farm1@aquafish.local')->get()->getRowArray();
        $farmAdmin2 = $this->db->table('users')->where('email', 'farm2@aquafish.local')->get()->getRowArray();

        $orderId = $this->createOrder();
        $this->addItem($orderId, 'MOLLY-DEN-CAP', 5);
        (new SourceAllocationService($this->db))->proposeInitialAllocation($orderId);

        $confirmService = new SourceConfirmationService($this->db);

        // Farm 2 admin cannot confirm Farm 1's order.
        try {
            $confirmService->confirmAndDeduct($orderId, (int) $farmAdmin2['id'], 'FARM_ADMIN', 2);
            $this->fail('Expected InvalidArgumentException for cross-farm confirmation.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('trại của mình', $e->getMessage());
        }

        // Farm 1 admin confirms successfully (35 - 5 = 30).
        $res1 = $confirmService->confirmAndDeduct($orderId, (int) $farmAdmin1['id'], 'FARM_ADMIN', 1);
        $this->assertTrue($res1['confirmed']);
        $this->assertFalse($res1['idempotent_replay']);
        $this->assertSame('SOURCE_CONFIRMED', $res1['status']);
        $this->assertSame(30, $this->stock(1, 'MOLLY-DEN-CAP'));
        $this->assertSame(1, $this->rows('stock_movements', ['movement_type' => 'DEDUCT']));

        // Repeated confirmation deducts only once.
        $res2 = $confirmService->confirmAndDeduct($orderId, (int) $farmAdmin1['id'], 'FARM_ADMIN', 1);
        $this->assertTrue($res2['confirmed']);
        $this->assertTrue($res2['idempotent_replay']);
        $this->assertSame(30, $this->stock(1, 'MOLLY-DEN-CAP'));
        $this->assertSame(1, $this->rows('stock_movements', ['movement_type' => 'DEDUCT']));
    }

    public function testMultiOrderShortageRollsBackAndCompetingOrdersNeverGoNegative(): void
    {
        Database::seeder('tests')->call('AuthDemoSeeder');
        $superAdmin = $this->db->table('users')->where('email', 'superadmin@aquafish.local')->get()->getRowArray();
        $farmAdmin1 = $this->db->table('users')->where('email', 'farm1@aquafish.local')->get()->getRowArray();
        $allocSvc   = new SourceAllocationService($this->db);
        $confirmSvc = new SourceConfirmationService($this->db);

        // 1. Multi-farm order where one source is short (GUPPY-FR-CAP at farm 1 has 0).
        $badOrderId = $this->createOrder(['allocation_type' => 'MULTI', 'hub_farm_id' => 1]);
        $mollyItem  = $this->addItem($badOrderId, 'MOLLY-DEN-CAP', 10);
        $guppyItem  = $this->addItem($badOrderId, 'GUPPY-FR-CAP', 2);
        $this->allocate($badOrderId, [[$mollyItem, 2, 10], [$guppyItem, 1, 2]], (int) $superAdmin['id'], 'Gom thử thiếu');

        // Farm Admin cannot confirm MULTI order.
        try {
            $confirmSvc->confirmAndDeduct($badOrderId, (int) $farmAdmin1['id'], 'FARM_ADMIN', 1);
            $this->fail('Expected InvalidArgumentException when FARM_ADMIN confirms MULTI order.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('Admin tổng', $e->getMessage());
        }

        // Super Admin confirms -> rolls back completely because farm 1 has 0 GUPPY-FR-CAP.
        $badRes = $confirmSvc->confirmAndDeduct($badOrderId, (int) $superAdmin['id'], 'SUPER_ADMIN');
        $this->assertFalse($badRes['confirmed']);
        $this->assertSame('NEEDS_COORDINATION', $badRes['status']);
        $this->assertSame(20, $this->stock(2, 'MOLLY-DEN-CAP'));
        $this->assertSame(0, $this->rows('stock_movements'));

        // 2. Two orders competing for the last 30 units of MOLLY-DEN-CAP at farm 1 (stock = 35).
        $orderA = $this->createOrder();
        $this->addItem($orderA, 'MOLLY-DEN-CAP', 30);
        $allocSvc->proposeInitialAllocation($orderA);

        $orderB = $this->createOrder();
        $this->addItem($orderB, 'MOLLY-DEN-CAP', 30);
        $allocSvc->proposeInitialAllocation($orderB);

        $resA = $confirmSvc->confirmAndDeduct($orderA, (int) $farmAdmin1['id'], 'FARM_ADMIN', 1);
        $resB = $confirmSvc->confirmAndDeduct($orderB, (int) $farmAdmin1['id'], 'FARM_ADMIN', 1);

        $this->assertTrue($resA['confirmed']);
        $this->assertFalse($resB['confirmed']);
        $this->assertSame('NEEDS_COORDINATION', $resB['status']);
        $this->assertSame(5, $this->stock(1, 'MOLLY-DEN-CAP'));
    }

    public function testExceptionSourceChangeAfterDeductionRestoresOldAndDeductsNew(): void
    {
        Database::seeder('tests')->call('AuthDemoSeeder');
        $superAdmin = $this->db->table('users')->where('email', 'superadmin@aquafish.local')->get()->getRowArray();
        $farmAdmin1 = $this->db->table('users')->where('email', 'farm1@aquafish.local')->get()->getRowArray();

        $orderId = $this->createOrder();
        $itemId  = $this->addItem($orderId, 'MOLLY-DEN-CAP', 10);
        (new SourceAllocationService($this->db))->proposeInitialAllocation($orderId);

        $confirmSvc = new SourceConfirmationService($this->db);
        $confirmSvc->confirmAndDeduct($orderId, (int) $farmAdmin1['id'], 'FARM_ADMIN', 1);
        $this->assertSame(25, $this->stock(1, 'MOLLY-DEN-CAP')); // 35 - 10 = 25

        // Post-deduction exception: move 10 MOLLY-DEN-CAP from farm 1 to farm 2.
        $exRes = $confirmSvc->changeSourceAfterDeduction(
            $orderId,
            [$itemId => [2 => 10]],
            null,
            (int) $superAdmin['id'],
            'Sự cố bể trại 1, chuyển sang trại 2'
        );

        $this->assertSame('SINGLE', $exRes['allocation_type']);
        $this->assertSame(35, $this->stock(1, 'MOLLY-DEN-CAP')); // restored!
        $this->assertSame(10, $this->stock(2, 'MOLLY-DEN-CAP')); // 20 - 10 = 10
        $this->assertSame(1, $this->rows('stock_movements', ['movement_type' => 'RESTORE']));
        $this->assertSame(2, $this->rows('stock_movements', ['movement_type' => 'DEDUCT']));
    }
}
