<?php

namespace Tests\Feature;

use App\Libraries\AdminStatisticsService;
use App\Libraries\CancellationService;
use App\Libraries\RefundService;
use InvalidArgumentException;
use Tests\Support\ContractTestCase;

final class AdminStatisticsServiceTest extends ContractTestCase
{
    public function testMultiFarmOrderDoesNotDuplicateValue(): void
    {
        $admin = $this->createUser('SUPER_ADMIN');

        $orderId = $this->createOrder([
            'subtotal' => '100000.00',
            'discount_amount' => '10000.00',
            'goods_total' => '90000.00',
            'deposit_amount' => '27000.00',
            'allocation_type' => 'MULTI',
            'hub_farm_id' => 1,
        ]);

        $item = $this->addItem(
            $orderId, 'MOLLY-DEN-CAP', 10, '10000.00'
        );

        $this->allocate($orderId, [
            [$item, 1, 6],
            [$item, 2, 4],
        ]);

        $this->pay($orderId, $admin, '27000.00', 'VERIFIED');

        $result = (new AdminStatisticsService($this->db))
            ->summary($admin);

        $farms = array_column($result['farms'], null, 'farm_id');

        $this->assertSame(1, $result['overview']['order_count']);
        $this->assertSame(9000000, $result['overview']['order_value']);

        $this->assertSame(5400000, $farms[1]['order_value']);
        $this->assertSame(3600000, $farms[2]['order_value']);

        $this->assertSame(1620000, $farms[1]['deposit_received']);
        $this->assertSame(1080000, $farms[2]['deposit_received']);

        $this->assertSame(6, $farms[1]['quantity']);
        $this->assertSame(4, $farms[2]['quantity']);
    }

    public function testOnlyVerifiedPaymentsAreCounted(): void
    {
        $admin = $this->createUser('SUPER_ADMIN');
        $orderId = $this->createOrder();

        $this->pay($orderId, $admin, '50000.00', 'VERIFIED');
        $this->pay($orderId, $admin, '40000.00', 'PENDING');
        $this->pay($orderId, $admin, '20000.00', 'REJECTED');

        $result = (new AdminStatisticsService($this->db))
            ->summary($admin);

        $this->assertSame(
            5000000,
            $result['overview']['received']
        );

        $this->assertSame(
            5000000,
            $result['overview']['deposit_received']
        );
    }

    public function testOnlyCompletedRefundsAreCounted(): void
    {
        $admin = $this->createUser('SUPER_ADMIN');

        $first = $this->createOrder();
        $second = $this->createOrder();

        $this->pay($first, $admin, '90000.00', 'VERIFIED');
        $this->pay($second, $admin, '50000.00', 'VERIFIED');

        $service = new CancellationService($this->db);

        $cancel = $service->cancel(
            $first, $admin, 'SELLER', 'Thieu hang'
        );

        $service->cancel(
            $second, $admin, 'SELLER', 'Thieu hang'
        );

        (new RefundService($this->db))->recordResult(
            (int) $cancel['refund']['id'],
            $admin,
            'COMPLETED',
            'STAT-REF-001'
        );

        $result = (new AdminStatisticsService($this->db))
            ->summary($admin);

        $this->assertSame(2, $result['overview']['cancelled_count']);
        $this->assertSame(14000000, $result['overview']['received']);
        $this->assertSame(9000000, $result['overview']['refunded']);
        $this->assertSame(5000000, $result['overview']['net_received']);
        $this->assertSame(0, $result['overview']['active_value']);
    }

    public function testFarmAdminReceivesOnlyOwnStatistics(): void
    {
        $admin = $this->createUser('FARM_ADMIN', 1);

        $orderId = $this->createOrder([
            'subtotal' => '100000.00',
            'goods_total' => '100000.00',
            'allocation_type' => 'MULTI',
            'hub_farm_id' => 1,
        ]);

        $item = $this->addItem(
            $orderId, 'MOLLY-DEN-CAP', 10, '10000.00'
        );

        $this->allocate($orderId, [
            [$item, 1, 3],
            [$item, 2, 7],
        ]);

        $result = (new AdminStatisticsService($this->db))
            ->summary($admin);

        $this->assertSame('FARM', $result['scope']);
        $this->assertCount(1, $result['farms']);
        $this->assertSame(1, $result['farms'][0]['farm_id']);
        $this->assertSame(3000000, $result['overview']['order_value']);
    }

    public function testUnallocatedValueIsNotLost(): void
    {
        $admin = $this->createUser('SUPER_ADMIN');

        $orderId = $this->createOrder([
            'subtotal' => '100000.00',
            'goods_total' => '100000.00',
        ]);

        $item = $this->addItem(
            $orderId, 'MOLLY-DEN-CAP', 10, '10000.00'
        );

        $this->allocate($orderId, [[$item, 1, 4]]);

        $result = (new AdminStatisticsService($this->db))
            ->summary($admin);

        $farms = array_column($result['farms'], null, 'farm_id');

        $this->assertSame(4000000, $farms[1]['order_value']);
        $this->assertSame(6000000, $farms[0]['order_value']);
        $this->assertSame(10000000, $result['overview']['order_value']);
    }

    public function testDateFilterUsesOrderCreationDate(): void
    {
        $admin = $this->createUser('SUPER_ADMIN');

        $this->createOrder([
            'created_at' => '2026-11-26 23:59:59',
        ]);

        $this->createOrder([
            'created_at' => '2026-11-27 00:00:00',
        ]);

        $result = (new AdminStatisticsService($this->db))
            ->summary($admin, '2026-11-26', '2026-11-26');

        $this->assertSame(1, $result['overview']['order_count']);
    }

    public function testCustomerCannotViewAdminStatistics(): void
    {
        $customer = $this->createUser('CUSTOMER');

        $this->expectException(InvalidArgumentException::class);

        (new AdminStatisticsService($this->db))
            ->summary($customer);
    }

    private function pay(
        int $orderId,
        int $admin,
        string $amount,
        string $status
    ): void {
        $this->db->table('payments')->insert([
            'order_id' => $orderId,
            'payment_kind' => 'DEPOSIT',
            'method' => 'TRANSFER',
            'amount' => $amount,
            'status' => $status,
            'verified_by' => $admin,
            'verified_at' => self::NOW,
            'paid_at' => self::NOW,
            'created_at' => self::NOW,
            'idempotency_key' => 'payment-' . bin2hex(random_bytes(8)),
        ]);
    }
}