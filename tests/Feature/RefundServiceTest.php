<?php

namespace Tests\Feature;

use App\Libraries\CancellationService;
use App\Libraries\RefundService;
use InvalidArgumentException;
use Tests\Support\ContractTestCase;

final class RefundServiceTest extends ContractTestCase
{
    public function testCompleteRefund(): void
    {
        [$admin, $orderId, $refundId] = $this->fixture();

        $result = (new RefundService($this->db))
            ->recordResult(
                $refundId,
                $admin,
                'COMPLETED',
                'REF-001'
            );

        $this->assertSame('COMPLETED', $result['refund']['status']);
        $this->assertSame('REF-001', $result['refund']['reference_code']);

        $this->assertSame(
            $admin,
            (int) $result['refund']['processed_by']
        );

        $this->assertNotNull($result['refund']['processed_at']);
        $this->assertSame('REFUNDED', $this->order($orderId)['payment_status']);
        $this->assertSame('CANCELLED', $this->order($orderId)['status']);
        $this->assertSame(0, $this->rows('stock_movements'));
    }

    public function testFailedRefundCanBeRetried(): void
    {
        [$admin, $orderId, $refundId] = $this->fixture();

        $service = new RefundService($this->db);

        $failed = $service->recordResult(
            $refundId,
            $admin,
            'FAILED'
        );

        $this->assertSame('FAILED', $failed['refund']['status']);

        $this->assertSame(
            'REFUND_PENDING',
            $this->order($orderId)['payment_status']
        );

        $retried = $service->recordResult(
            $refundId,
            $admin,
            'COMPLETED',
            'REF-002'
        );

        $this->assertSame('COMPLETED', $retried['refund']['status']);
        $this->assertSame('REFUNDED', $this->order($orderId)['payment_status']);
        $this->assertSame(1, $this->rows('refunds'));
    }

    public function testRepeatedCompletionIsIdempotent(): void
    {
        [$admin, $orderId, $refundId] = $this->fixture();

        $service = new RefundService($this->db);

        $first = $service->recordResult(
            $refundId, $admin, 'COMPLETED', 'REF-003'
        );

        $second = $service->recordResult(
            $refundId, $admin, 'COMPLETED', 'REF-003'
        );

        $this->assertFalse($first['replayed']);
        $this->assertTrue($second['replayed']);
        $this->assertSame(1, $this->rows('refunds'));
        $this->assertSame('REFUNDED', $this->order($orderId)['payment_status']);
    }

    public function testCompletedRefundCannotBeChanged(): void
    {
        [$admin, $orderId, $refundId] = $this->fixture();

        $service = new RefundService($this->db);

        $service->recordResult(
            $refundId, $admin, 'COMPLETED', 'REF-004'
        );

        $this->expectException(InvalidArgumentException::class);

        $service->recordResult(
            $refundId, $admin, 'COMPLETED', 'REF-005'
        );
    }

    public function testFarmAdminCannotProcessRefund(): void
    {
        [$admin, $orderId, $refundId] = $this->fixture();

        $farmAdmin = $this->createUser('FARM_ADMIN', 1);

        $this->expectException(InvalidArgumentException::class);

        (new RefundService($this->db))
            ->recordResult(
                $refundId, $farmAdmin, 'COMPLETED', 'REF-006'
            );
    }

    public function testCompletionRequiresReferenceCode(): void
    {
        [$admin, $orderId, $refundId] = $this->fixture();

        $this->expectException(InvalidArgumentException::class);

        (new RefundService($this->db))
            ->recordResult($refundId, $admin, 'COMPLETED');
    }

    private function fixture(): array
    {
        $admin = $this->createUser('SUPER_ADMIN');
        $orderId = $this->createOrder();

        $this->db->table('payments')->insert([
            'order_id'        => $orderId,
            'payment_kind'    => 'DEPOSIT',
            'method'          => 'TRANSFER',
            'amount'          => '90000.00',
            'status'          => 'VERIFIED',
            'verified_by'     => $admin,
            'verified_at'     => self::NOW,
            'paid_at'         => self::NOW,
            'created_at'      => self::NOW,
            'idempotency_key' => 'payment-' . bin2hex(random_bytes(8)),
        ]);

        $cancelled = (new CancellationService($this->db))
            ->cancel($orderId, $admin, 'SELLER', 'Thiếu hàng');

        return [
            $admin,
            $orderId,
            (int) $cancelled['refund']['id'],
        ];
    }

    private function order(int $orderId): array
    {
        return $this->db->table('orders')
            ->where('id', $orderId)
            ->get()
            ->getRowArray();
    }
}