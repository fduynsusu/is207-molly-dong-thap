<?php

namespace Tests\Feature\Contract;

use Tests\Support\ContractTestCase;

/** CODE-04 · Nhóm Thu/hoàn (docs/code-04-contract.md §2.2, §3, §4, §5.5 P2–P6). */
final class PaymentRefundContractTest extends ContractTestCase
{
    /** README acceptance example: goods 300.000đ, fee 30.000đ, verified deposit 50.000đ. */
    public function testDepositAndBalanceAreComputedFromVerifiedPaymentsOnly(): void
    {
        $superAdmin = $this->createUser('SUPER_ADMIN');
        $orderId = $this->createOrder([
            'goods_total' => '300000.00', 'shipping_fee' => '30000.00', 'shipping_fee_status' => 'CONFIRMED',
            'deposit_amount' => (string) round(300000 * 0.30, -3), 'status' => 'SOURCE_CONFIRMED',
        ]);
        $this->pay($orderId, '50000.00', 'VERIFIED', $superAdmin);
        $this->pay($orderId, '40000.00', 'PENDING');
        $this->pay($orderId, '20000.00', 'REJECTED', $superAdmin);

        $money = $this->db->query(
            "SELECT o.deposit_amount,
                    GREATEST(0, o.deposit_amount - COALESCE(SUM(CASE WHEN p.status = 'VERIFIED' AND p.payment_kind = 'DEPOSIT' THEN p.amount END), 0)) AS deposit_missing,
                    GREATEST(0, o.goods_total + o.shipping_fee - COALESCE(SUM(CASE WHEN p.status = 'VERIFIED' THEN p.amount END), 0)) AS remaining
               FROM orders o LEFT JOIN payments p ON p.order_id = o.id
              WHERE o.id = ? GROUP BY o.id, o.deposit_amount, o.goods_total, o.shipping_fee",
            [$orderId]
        )->getRowArray();

        $this->assertSame('90000.00', $money['deposit_amount']);
        $this->assertSame('40000.00', $money['deposit_missing']);
        $this->assertSame('280000.00', $money['remaining']);
    }

    public function testPaidAtAndVerifiedAtAreKeptSeparately(): void
    {
        $superAdmin = $this->createUser('SUPER_ADMIN');
        $orderId = $this->createOrder();
        $paymentId = $this->pay($orderId, '90000.00', 'VERIFIED', $superAdmin, [
            'paid_at' => '2026-11-27 08:30:00', 'verified_at' => '2026-11-27 10:00:00',
        ]);

        $payment = $this->db->table('payments')->where('id', $paymentId)->get()->getRow();
        $order = $this->db->table('orders')->where('id', $orderId)->get()->getRow();
        // Paid before the original deadline even though verification happened after it.
        $this->assertLessThan(strtotime($order->deposit_deadline), strtotime($payment->paid_at));
        $this->assertGreaterThan(strtotime($order->deposit_deadline), strtotime($payment->verified_at));
    }

    public function testRecordingSamePaymentTwiceIsRejected(): void
    {
        $orderId = $this->createOrder();
        $this->pay($orderId, '90000.00', 'PENDING', null, ['idempotency_key' => 'payment-form-uuid-1']);

        $code = $this->insertErrorCode('payments', $this->paymentRow($orderId, '90000.00', 'PENDING', null, ['idempotency_key' => 'payment-form-uuid-1']));

        $this->assertSame(1062, $code);
        $this->assertSame(1, $this->rows('payments'));
    }

    public function testOrderCanBeCancelledOnlyOnce(): void
    {
        $orderId = $this->createOrder();
        $this->cancel($orderId, 'BUYER', true);

        $code = $this->insertErrorCode('cancellations', [
            'order_id' => $orderId, 'cancelled_by' => 'SELLER', 'reason' => 'Gửi lặp',
            'cancelled_at' => self::NOW, 'before_handover' => 1,
        ]);

        $this->assertSame(1062, $code);
    }

    /** CANCEL02: buyer cancels after handover; forfeited part is kept, refund once only. */
    public function testRefundEqualsVerifiedDepositMinusForfeitAndHappensOnce(): void
    {
        $superAdmin = $this->createUser('SUPER_ADMIN');
        $orderId = $this->createOrder(['status' => 'HANDED_OVER', 'handed_over_at' => '2026-11-27 15:00:00']);
        $this->pay($orderId, '50000.00', 'VERIFIED', $superAdmin);
        $cancellationId = $this->cancel($orderId, 'BUYER', false, '20000.00');

        $refund = $this->db->query(
            "SELECT COALESCE(SUM(p.amount), 0) - c.deposit_forfeited AS amount
               FROM cancellations c LEFT JOIN payments p ON p.order_id = c.order_id AND p.status = 'VERIFIED' AND p.payment_kind = 'DEPOSIT'
              WHERE c.id = ? GROUP BY c.id, c.deposit_forfeited",
            [$cancellationId]
        )->getRow()->amount;
        $this->assertSame('30000.00', $refund);

        $this->db->table('refunds')->insert(['cancellation_id' => $cancellationId, 'amount' => $refund, 'status' => 'PENDING']);
        $this->assertSame(1062, $this->insertErrorCode('refunds', ['cancellation_id' => $cancellationId, 'amount' => $refund, 'status' => 'PENDING']));
        $this->assertSame(1, $this->rows('refunds'));
    }

    private function paymentRow(int $orderId, string $amount, string $status, ?int $verifiedBy, array $override = []): array
    {
        return array_replace([
            'order_id' => $orderId, 'payment_kind' => 'DEPOSIT', 'method' => 'TRANSFER', 'amount' => $amount,
            'reference_code' => 'FT' . random_int(100000, 999999), 'status' => $status,
            'verified_by' => $verifiedBy, 'verified_at' => $verifiedBy === null ? null : self::NOW,
            'paid_at' => self::NOW, 'created_at' => self::NOW, 'idempotency_key' => 'payment-' . bin2hex(random_bytes(8)),
        ], $override);
    }

    private function pay(int $orderId, string $amount, string $status, ?int $verifiedBy = null, array $override = []): int
    {
        $this->db->table('payments')->insert($this->paymentRow($orderId, $amount, $status, $verifiedBy, $override));

        return (int) $this->db->insertID();
    }

    private function cancel(int $orderId, string $by, bool $beforeHandover, string $forfeited = '0.00'): int
    {
        $this->db->table('cancellations')->insert([
            'order_id' => $orderId, 'cancelled_by' => $by, 'reason' => 'Ca kiểm thử', 'cancelled_at' => self::NOW,
            'before_handover' => $beforeHandover ? 1 : 0, 'deposit_forfeited' => $forfeited,
        ]);
        $cancellationId = (int) $this->db->insertID();
        $this->db->table('orders')->where('id', $orderId)->update(['status' => 'CANCELLED']);

        return $cancellationId;
    }
}
