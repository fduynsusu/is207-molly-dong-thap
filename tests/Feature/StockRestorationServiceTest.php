<?php

namespace Tests\Feature;

use App\Libraries\CancellationService;
use App\Libraries\SourceAllocationService;
use App\Libraries\SourceConfirmationService;
use App\Libraries\StockRestorationService;
use InvalidArgumentException;
use Tests\Support\ContractTestCase;

final class StockRestorationServiceTest extends ContractTestCase
{
    public function testRestoreStockBeforeHandover(): void
    {
        [$admin, $orderId, $allocationId] = $this->fixture();

        $this->assertSame(30, $this->stock(1, 'MOLLY-DEN-CAP'));

        $result = (new StockRestorationService($this->db))
            ->restore(
                $allocationId,
                $admin,
                1,
                5,
                'Kiểm tra đủ 5 đơn vị còn tại trại',
                true
            );

        $this->assertTrue($result['restored']);
        $this->assertFalse($result['replayed']);
        $this->assertSame(35, $this->stock(1, 'MOLLY-DEN-CAP'));

        $this->assertSame(
            1,
            $this->rows('stock_movements', [
                'movement_type' => 'RESTORE',
            ])
        );
    }

    public function testRestoreOnlyInspectedQuantityAfterHandover(): void
    {
        [$admin, $orderId, $allocationId] = $this->fixture(true);

        $result = (new StockRestorationService($this->db))
            ->restore(
                $allocationId,
                $admin,
                1,
                3,
                'Thực nhận 5 đơn vị, chỉ 3 đơn vị đạt kiểm tra',
                true
            );

        $this->assertSame(
            3,
            (int) $result['movement']['quantity_delta']
        );

        $this->assertSame(33, $this->stock(1, 'MOLLY-DEN-CAP'));
    }

    public function testReplayDoesNotRestoreStockTwice(): void
    {
        [$admin, $orderId, $allocationId] = $this->fixture();

        $service = new StockRestorationService($this->db);

        $first = $service->restore(
            $allocationId, $admin, 1, 5, 'Đã kiểm tra', true
        );

        $second = $service->restore(
            $allocationId, $admin, 1, 5, 'Đã kiểm tra', true
        );

        $this->assertFalse($first['replayed']);
        $this->assertTrue($second['replayed']);
        $this->assertSame(35, $this->stock(1, 'MOLLY-DEN-CAP'));

        $this->assertSame(
            1,
            $this->rows('stock_movements', [
                'movement_type' => 'RESTORE',
            ])
        );
    }

    public function testCannotRestoreMoreThanDeducted(): void
    {
        [$admin, $orderId, $allocationId] = $this->fixture();

        try {
            (new StockRestorationService($this->db))
                ->restore(
                    $allocationId, $admin, 1, 6,
                    'Kiểm tra vượt số lượng', true
                );

            $this->fail('Expected restore to be rejected.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString(
                'vượt quá',
                $e->getMessage()
            );
        }

        $this->assertSame(30, $this->stock(1, 'MOLLY-DEN-CAP'));

        $this->assertSame(
            0,
            $this->rows('stock_movements', [
                'movement_type' => 'RESTORE',
            ])
        );
    }

    public function testCannotRestoreWithoutInspection(): void
    {
        [$admin, $orderId, $allocationId] = $this->fixture(true);

        $this->expectException(InvalidArgumentException::class);

        (new StockRestorationService($this->db))
            ->restore(
                $allocationId, $admin, 1, 5, 'Chưa kiểm tra', false
            );
    }

    public function testCannotRestoreUndeductedOrder(): void
    {
        $admin = $this->createUser('SUPER_ADMIN');
        $orderId = $this->createOrder();

        $this->addItem($orderId, 'MOLLY-DEN-CAP', 5);

        (new SourceAllocationService($this->db))
            ->proposeInitialAllocation($orderId);

        $allocationId = $this->allocationId($orderId);

        (new CancellationService($this->db))
            ->cancel($orderId, $admin, 'BUYER', 'Khách đổi ý');

        $this->expectException(InvalidArgumentException::class);

        (new StockRestorationService($this->db))
            ->restore(
                $allocationId, $admin, 1, 5, 'Kiểm tra', true
            );
    }

    public function testFarmAdminCannotRestoreAnotherFarmStock(): void
    {
        [$admin, $orderId, $allocationId] = $this->fixture();

        $farmAdmin = $this->createUser('FARM_ADMIN', 2);

        $this->expectException(InvalidArgumentException::class);

        (new StockRestorationService($this->db))
            ->restore(
                $allocationId, $farmAdmin, 1, 5, 'Kiểm tra', true
            );
    }

    public function testFarmAdminCanRestoreOwnFarmStock(): void
    {
        [$admin, $orderId, $allocationId] = $this->fixture();

        $farmAdmin = $this->createUser('FARM_ADMIN', 1);

        $result = (new StockRestorationService($this->db))
            ->restore(
                $allocationId, $farmAdmin, 1, 5, 'Kiểm tra', true
            );

        $this->assertTrue($result['restored']);
        $this->assertSame(35, $this->stock(1, 'MOLLY-DEN-CAP'));
    }

    private function fixture(bool $afterHandover = false): array
    {
        $admin = $this->createUser('SUPER_ADMIN');
        $farmAdmin = $this->createUser('FARM_ADMIN', 1);
        $orderId = $this->createOrder();

        $this->addItem($orderId, 'MOLLY-DEN-CAP', 5);

        (new SourceAllocationService($this->db))
            ->proposeInitialAllocation($orderId);

        (new SourceConfirmationService($this->db))
            ->confirmAndDeduct(
                $orderId, $farmAdmin, 'FARM_ADMIN', 1
            );

        if ($afterHandover) {
            $this->db->table('orders')
                ->where('id', $orderId)
                ->update([
                    'status'         => 'HANDED_OVER',
                    'handed_over_at' => self::NOW,
                ]);
        }

        (new CancellationService($this->db))
            ->cancel($orderId, $admin, 'SELLER', 'Bên bán hủy đơn');

        return [
            $admin,
            $orderId,
            $this->allocationId($orderId),
        ];
    }

    private function allocationId(int $orderId): int
    {
        $allocation = $this->db->table('order_allocations oa')
            ->select('oa.id')
            ->join('order_items oi', 'oi.id = oa.order_item_id')
            ->where('oi.order_id', $orderId)
            ->where('oa.is_current', 1)
            ->get()
            ->getRowArray();

        return (int) $allocation['id'];
    }
}