<?php

namespace Tests\Feature;

use App\Libraries\CancellationService;
use InvalidArgumentException;
use Tests\Support\ContractTestCase;

final class CancellationServiceTest extends ContractTestCase
{
    public function testCancel01RefundsVerifiedDeposit(): void
    {
        $admin = $this->createUser('SUPER_ADMIN');
        $orderId = $this->createOrder([
            'status' => 'SOURCE_CONFIRMED',
        ]);

        $this->deposit($orderId, '50000.00', 'VERIFIED', $admin);
        $this->deposit($orderId, '40000.00', 'REJECTED', $admin);

        $result = (new CancellationService($this->db))
            ->cancel($orderId, $admin, 'BUYER', 'Khách yêu cầu hủy');

        $this->assertSame('CANCEL01', $result['rule']);
        $this->assertSame('50000.00', $result['refund_amount']);
        $this->assertSame('PENDING', $result['refund']['status']);
        $this->assertSame('CANCELLED', $this->order($orderId)['status']);
        $this->assertSame('REFUND_PENDING', $this->order($orderId)['payment_status']);
        $this->assertSame(0, $this->rows('stock_movements'));
    }

    public function testCancel02ForfeitsDepositAfterHandover(): void
    {
        $admin = $this->createUser('SUPER_ADMIN');

        $orderId = $this->createOrder([
            'status'         => 'HANDED_OVER',
            'handed_over_at' => self::NOW,
        ]);

        $this->deposit($orderId, '90000.00', 'VERIFIED', $admin);

        $result = (new CancellationService($this->db))
            ->cancel(
                $orderId,
                $admin,
                'BUYER',
                'Khách hủy sau bàn giao',
                true
            );

        $this->assertSame('CANCEL02', $result['rule']);
        $this->assertSame('90000.00', $result['forfeited']);
        $this->assertSame('0.00', $result['refund_amount']);
        $this->assertSame(0, $this->rows('refunds'));
        $this->assertSame(0, $this->rows('stock_movements'));
    }

    public function testCancel02RequiresPolicyAcceptance(): void
    {
        $admin = $this->createUser('SUPER_ADMIN');

        $orderId = $this->createOrder([
            'status'         => 'HANDED_OVER',
            'handed_over_at' => self::NOW,
        ]);

        $this->expectException(InvalidArgumentException::class);

        (new CancellationService($this->db))
            ->cancel($orderId, $admin, 'BUYER', 'Khách hủy');
    }

    public function testCancel03RefundsDepositAfterHandover(): void
    {
        $admin = $this->createUser('SUPER_ADMIN');

        $orderId = $this->createOrder([
            'status'         => 'HANDED_OVER',
            'handed_over_at' => self::NOW,
        ]);

        $this->deposit($orderId, '90000.00', 'VERIFIED', $admin);

        $result = (new CancellationService($this->db))
            ->cancel($orderId, $admin, 'SELLER', 'Bên bán không thể cung ứng');

        $this->assertSame('CANCEL03', $result['rule']);
        $this->assertSame('90000.00', $result['refund_amount']);
        $this->assertSame('0.00', $result['forfeited']);
    }

    public function testRepeatedCancellationDoesNotDuplicateRefund(): void
    {
        $admin = $this->createUser('SUPER_ADMIN');
        $orderId = $this->createOrder();

        $this->deposit($orderId, '50000.00', 'VERIFIED', $admin);

        $service = new CancellationService($this->db);

        $first = $service->cancel(
            $orderId, $admin, 'SELLER', 'Thiếu hàng'
        );

        $second = $service->cancel(
            $orderId, $admin, 'SELLER', 'Thiếu hàng'
        );

        $this->assertFalse($first['replayed']);
        $this->assertTrue($second['replayed']);

        $this->assertSame(
            $first['cancellation']['id'],
            $second['cancellation']['id']
        );

        $this->assertSame(1, $this->rows('cancellations'));
        $this->assertSame(1, $this->rows('refunds'));
    }

    public function testUnpaidOrderCancellationCreatesNoRefund(): void
    {
        $admin = $this->createUser('SUPER_ADMIN');
        $orderId = $this->createOrder();

        $result = (new CancellationService($this->db))
            ->cancel($orderId, $admin, 'BUYER', 'Khách đổi ý');

        $this->assertSame('0.00', $result['refund_amount']);
        $this->assertSame(0, $this->rows('refunds'));
        $this->assertSame(0, $this->rows('stock_movements'));
        $this->assertSame('UNPAID', $this->order($orderId)['payment_status']);
    }

    public function testPendingPaymentBlocksCancellation(): void
    {
        $admin = $this->createUser('SUPER_ADMIN');
        $orderId = $this->createOrder();

        $this->deposit($orderId, '50000.00', 'PENDING');

        try {
            (new CancellationService($this->db))
                ->cancel($orderId, $admin, 'BUYER', 'Khách yêu cầu hủy');

            $this->fail('Expected cancellation to be blocked.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('chờ xác minh', $e->getMessage());
        }

        $this->assertSame(0, $this->rows('cancellations'));
        $this->assertSame(0, $this->rows('refunds'));
    }

    public function testFarmAdminCannotCancelAnotherFarmOrder(): void
    {
        $admin = $this->createUser('FARM_ADMIN', 2);

        $orderId = $this->createOrder([
            'allocation_type' => 'SINGLE',
        ]);

        $itemId = $this->addItem($orderId, 'MOLLY-DEN-CAP', 5);

        $this->allocate($orderId, [
            [$itemId, 1, 5],
        ]);

        $this->expectException(InvalidArgumentException::class);

        (new CancellationService($this->db))
            ->cancel($orderId, $admin, 'SELLER', 'Thử hủy trái quyền');
    }

    public function testFarmAdminCanCancelOwnSingleFarmOrder(): void
    {
        $admin = $this->createUser('FARM_ADMIN', 1);

        $orderId = $this->createOrder([
            'allocation_type' => 'SINGLE',
        ]);

        $itemId = $this->addItem($orderId, 'MOLLY-DEN-CAP', 5);

        $this->allocate($orderId, [
            [$itemId, 1, 5],
        ]);

        $result = (new CancellationService($this->db))
            ->cancel($orderId, $admin, 'SELLER', 'Trại không đủ hàng');

        $this->assertTrue($result['cancelled']);
        $this->assertSame('CANCEL03', $result['rule']);
    }

    private function deposit(
        int $orderId,
        string $amount,
        string $status,
        ?int $admin = null
    ): void {
        $this->db->table('payments')->insert([
            'order_id'        => $orderId,
            'payment_kind'    => 'DEPOSIT',
            'method'          => 'TRANSFER',
            'amount'          => $amount,
            'status'          => $status,
            'verified_by'     => $admin,
            'verified_at'     => $admin ? self::NOW : null,
            'paid_at'         => self::NOW,
            'created_at'      => self::NOW,
            'idempotency_key' => 'payment-' . bin2hex(random_bytes(8)),
        ]);
    }

    private function order(int $orderId): array
    {
        return $this->db->table('orders')
            ->where('id', $orderId)
            ->get()
            ->getRowArray();
    }
}
