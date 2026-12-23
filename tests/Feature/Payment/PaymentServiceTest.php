<?php

namespace Tests\Feature\Payment;

use App\Libraries\CheckoutService;
use App\Libraries\OrderDetailService;
use App\Libraries\PaymentException;
use App\Libraries\PaymentService;
use Tests\Support\ContractTestCase;

/**
 * CODE-13 · Cọc và khoản thu (contract mục 2.1, 2.2, 4; P2–P4; S4).
 * Đơn mẫu README: tiền hàng 300.000, phí chốt 30.000, cọc 90.000, đặt 09:00 26/11, hạn cọc 09:00 27/11.
 */
final class PaymentServiceTest extends ContractTestCase
{
    private const BEFORE_DEADLINE = '2026-11-26 15:00:00';
    private const AFTER_DEADLINE  = '2026-11-27 10:00:00';

    public function testReadmeExampleCountsVerifiedPaymentsOnly(): void
    {
        $orderId = $this->readyOrder();
        $admin   = $this->createUser('SUPER_ADMIN');
        $this->payment($orderId, 50000, 'VERIFIED', ['verified_by' => $admin]);
        $this->payment($orderId, 40000, 'PENDING');
        $this->payment($orderId, 20000, 'REJECTED', ['verified_by' => $admin]);

        $s = (new PaymentService($this->db))->summary($this->order($orderId));

        $this->assertSame(330000, $s['total']);
        $this->assertSame(90000, $s['deposit_required']);
        $this->assertSame(50000, $s['verified_deposit']);
        $this->assertSame(40000, $s['deposit_shortfall']);   // cọc thiếu
        $this->assertSame(280000, $s['remaining']);          // tổng còn phải trả
        $this->assertSame(240000, $s['after_deposit']);      // còn sau khi đủ cọc
        $this->assertSame(40000, $s['pending_amount']);
        $this->assertSame('DEPOSIT_PARTIAL', $s['payment_status']);
    }

    /**
     * @dataProvider gateCases
     */
    public function testDepositInstructionsNeedAllThreeConditions(array $override, string $now, bool $open): void
    {
        $order = $this->order($this->readyOrder($override));

        $this->assertSame($open, (new PaymentService($this->db))->depositGate($order, $now)['open']);
    }

    public static function gateCases(): iterable
    {
        yield 'đủ ba điều kiện' => [[], self::BEFORE_DEADLINE, true];
        yield 'chưa xác nhận nguồn' => [['status' => 'PENDING_SOURCE'], self::BEFORE_DEADLINE, false];
        yield 'phí chưa chốt' => [['shipping_fee_status' => 'ESTIMATED'], self::BEFORE_DEADLINE, false];
        yield 'đúng hạn cọc là đã hết hạn' => [[], '2026-11-27 09:00:00', false];
        yield 'quá hạn cọc' => [[], self::AFTER_DEADLINE, false];
    }

    public function testDeclarationIsRefusedUntilGateOpensAndValidated(): void
    {
        $service = new PaymentService($this->db);

        $closed = $this->order($this->readyOrder(['shipping_fee_status' => 'ESTIMATED']));
        try {
            $service->declareDeposit($closed, $this->declaration(), CheckoutService::newIdempotencyKey(), null, self::BEFORE_DEADLINE);
            $this->fail('Chưa chốt phí thì chưa nhận khai báo cọc.');
        } catch (PaymentException $e) {
            $this->assertStringContainsString('chưa chốt phí', $e->getMessage());
        }

        $open = $this->order($this->readyOrder());
        try {
            $service->declareDeposit($open, ['amount' => '0', 'paid_at' => '2026-11-26 16:00', 'reference_code' => ''], CheckoutService::newIdempotencyKey(), null, self::BEFORE_DEADLINE);
            $this->fail('Thông tin sai phải bị từ chối.');
        } catch (PaymentException $e) {
            $this->assertSame(['amount', 'paid_at', 'reference_code'], array_keys($e->getFieldErrors()));
        }

        try {
            $service->declareDeposit($open, $this->declaration(['amount' => '400.000']), CheckoutService::newIdempotencyKey(), null, self::BEFORE_DEADLINE);
            $this->fail('Không nhận số tiền lớn hơn số còn phải trả.');
        } catch (PaymentException $e) {
            $this->assertArrayHasKey('amount', $e->getFieldErrors());
        }

        $this->assertSame(0, $this->rows('payments'));
    }

    public function testTransferInTheSameMinuteAsOrderIsAccepted(): void
    {
        // Đơn đặt 09:00:00; khách chọn 09:00 (ô chỉ tới phút) vẫn hợp lệ, 08:59 thì không.
        $order   = $this->order($this->readyOrder(['created_at' => '2026-11-26 09:00:40']));
        $service = new PaymentService($this->db);

        $ok = $service->declareDeposit($order, $this->declaration(['paid_at' => '2026-11-26T09:00']), CheckoutService::newIdempotencyKey(), null, '2026-11-26 09:02:00');
        $this->assertSame('2026-11-26 09:00:00', $ok['payment']['paid_at']);

        $this->expectException(PaymentException::class);
        $service->declareDeposit($order, $this->declaration(['paid_at' => '2026-11-26T08:59']), CheckoutService::newIdempotencyKey(), null, '2026-11-26 09:02:00');
    }

    public function testSameDeclarationKeyRecordsOnePendingPayment(): void
    {
        $order   = $this->order($this->readyOrder());
        $service = new PaymentService($this->db);
        $key     = CheckoutService::newIdempotencyKey();

        $first  = $service->declareDeposit($order, $this->declaration(), $key, null, self::BEFORE_DEADLINE);
        $second = $service->declareDeposit($order, $this->declaration(['amount' => '1.000']), $key, null, self::BEFORE_DEADLINE);

        $this->assertFalse($first['replayed']);
        $this->assertTrue($second['replayed']);
        $this->assertSame($first['payment']['id'], $second['payment']['id']);
        $this->assertSame(1, $this->rows('payments'));
        $this->assertSame(['DEPOSIT', 'TRANSFER', 'PENDING', '90000.00', '2026-11-26 14:30:00'], [
            $first['payment']['payment_kind'], $first['payment']['method'], $first['payment']['status'],
            $first['payment']['amount'], $first['payment']['paid_at'],
        ]);
        // Khoản chờ đối chiếu chưa được tính là đã thu.
        $this->assertSame('UNPAID', $this->order((int) $order['id'])['payment_status']);

        $other = $this->order($this->readyOrder());
        $this->expectException(PaymentException::class);
        $service->declareDeposit($other, $this->declaration(), $key, null, self::BEFORE_DEADLINE);
    }

    public function testVerificationKeepsPaidAtApartFromVerifiedAtAndStartsPreparing(): void
    {
        $orderId = $this->readyOrder();
        $admin   = $this->createUser('SUPER_ADMIN');
        $service = new PaymentService($this->db);
        $pending = $service->declareDeposit($this->order($orderId), $this->declaration(['paid_at' => '2026-11-27T08:30']), CheckoutService::newIdempotencyKey(), null, '2026-11-27 08:40:00');

        // Admin xác minh sau hạn, nhưng khách đã chuyển trước hạn → vẫn tính đúng hạn.
        $result = $service->verify((int) $pending['payment']['id'], $admin, 'VERIFIED', '2026-11-27T08:31', self::AFTER_DEADLINE);

        $payment = $result['payment'];
        $this->assertSame('VERIFIED', $payment['status']);
        $this->assertSame('2026-11-27 08:30:00', $payment['paid_at']);
        $this->assertSame('2026-11-27 08:31:00', $payment['received_at']);
        $this->assertSame(self::AFTER_DEADLINE, $payment['verified_at']);
        $this->assertSame($admin, (int) $payment['verified_by']);

        $order = $this->order($orderId);
        $this->assertSame('DEPOSIT_PAID', $order['payment_status']);
        $this->assertSame('PREPARING', $order['status']);
        $this->assertSame('2026-11-27 09:00:00', $order['deposit_deadline'], 'Hạn cọc gốc không bao giờ bị sửa.');
    }

    public function testRepeatedVerificationDoesNotCountTwice(): void
    {
        $orderId = $this->readyOrder();
        $admin   = $this->createUser('SUPER_ADMIN');
        $id      = $this->payment($orderId, 50000, 'PENDING');
        $service = new PaymentService($this->db);

        $service->verify($id, $admin, 'VERIFIED', '2026-11-26 15:00', self::BEFORE_DEADLINE);
        $again = $service->verify($id, $admin, 'REJECTED', null, self::BEFORE_DEADLINE);

        $this->assertTrue($again['replayed']);
        $this->assertSame('VERIFIED', $again['payment']['status']);
        $summary = $service->summary($this->order($orderId));
        $this->assertSame(50000, $summary['verified_deposit']);
        $this->assertSame('DEPOSIT_PARTIAL', $this->order($orderId)['payment_status']);
        $this->assertSame('SOURCE_CONFIRMED', $this->order($orderId)['status'], 'Cọc chưa đủ thì chưa chuẩn bị.');
    }

    public function testPartialDepositThenTopUpReachesFullDeposit(): void
    {
        $orderId = $this->readyOrder();
        $admin   = $this->createUser('SUPER_ADMIN');
        $service = new PaymentService($this->db);

        $service->verify($this->payment($orderId, 50000, 'PENDING'), $admin, 'VERIFIED', '2026-11-26 15:00', self::BEFORE_DEADLINE);
        $this->assertSame(40000, $service->summary($this->order($orderId))['deposit_shortfall']);

        $service->verify($this->payment($orderId, 40000, 'PENDING'), $admin, 'VERIFIED', '2026-11-26 14:50', self::BEFORE_DEADLINE);
        $summary = $service->summary($this->order($orderId));

        $this->assertSame(0, $summary['deposit_shortfall']);
        $this->assertSame(240000, $summary['remaining']);
        $this->assertSame('PREPARING', $this->order($orderId)['status']);
        $this->assertSame(OrderDetailService::STATE_DEPOSIT_DONE, OrderDetailService::state(
            $this->order($orderId), $summary, $service->depositGate($this->order($orderId), self::BEFORE_DEADLINE)
        ));
    }

    public function testRejectedPaymentLeavesMoneyUnchanged(): void
    {
        $orderId = $this->readyOrder();
        $admin   = $this->createUser('SUPER_ADMIN');

        $result = (new PaymentService($this->db))->verify($this->payment($orderId, 90000, 'PENDING'), $admin, 'REJECTED', null, self::BEFORE_DEADLINE);

        $this->assertSame('REJECTED', $result['payment']['status']);
        $this->assertNull($result['payment']['received_at']);
        $this->assertSame('UNPAID', $this->order($orderId)['payment_status']);
        $this->assertSame('SOURCE_CONFIRMED', $this->order($orderId)['status']);
    }

    public function testTransferMadeAfterDeadlineDoesNotStartPreparing(): void
    {
        $orderId = $this->readyOrder();
        $admin   = $this->createUser('SUPER_ADMIN');
        $id      = $this->payment($orderId, 90000, 'PENDING', ['paid_at' => '2026-11-27 09:30:00']);

        (new PaymentService($this->db))->verify($id, $admin, 'VERIFIED', '2026-11-27 09:31', self::AFTER_DEADLINE);

        $order = $this->order($orderId);
        $this->assertSame('DEPOSIT_PAID', $order['payment_status']);
        $this->assertSame('SOURCE_CONFIRMED', $order['status'], 'Chuyển sau hạn: chờ Admin xử lý quá hạn, không tự chuẩn bị.');
    }

    /**
     * README "Quá hạn cọc": trại trễ (nguồn chưa/xác nhận sau hạn) khác khách trễ (nguồn xác nhận trong hạn).
     */
    public function testOverdueOrdersAreSplitIntoFarmLateAndCustomerLate(): void
    {
        $service = new PaymentService($this->db);
        $branch  = fn (array $override, string $now = self::AFTER_DEADLINE): ?string => $service->overdueBranch($this->order($this->readyOrder($override)), $now);

        $this->assertNull($branch([], self::BEFORE_DEADLINE), 'Còn hạn thì không quá hạn.');
        $this->assertSame(PaymentService::OVERDUE_CUSTOMER_LATE, $branch([]));
        $this->assertSame(PaymentService::OVERDUE_FARM_LATE, $branch(['status' => 'PENDING_SOURCE', 'stock_deducted_at' => null]));
        $this->assertSame(PaymentService::OVERDUE_FARM_LATE, $branch(['status' => 'NEEDS_COORDINATION', 'stock_deducted_at' => null]));
        $this->assertSame(PaymentService::OVERDUE_FARM_LATE, $branch(['stock_deducted_at' => '2026-11-27 09:30:00']));
        $this->assertSame(PaymentService::OVERDUE_CUSTOMER_LATE, $branch(['stock_deducted_at' => '2026-11-27 08:59:59']));
        $this->assertNull($branch(['status' => 'PREPARING']));
        $this->assertNull($branch(['status' => 'CANCELLED']));
    }

    public function testCustomerLateOrderContinuesOnlyAfterAdminReviewsFullDeposit(): void
    {
        $orderId = $this->readyOrder();
        $admin   = $this->createUser('SUPER_ADMIN');
        $service = new PaymentService($this->db);

        try {
            $service->continueAfterOverdue($orderId, $admin, self::AFTER_DEADLINE);
            $this->fail('Chưa đủ cọc thì không tiếp tục.');
        } catch (PaymentException $e) {
            $this->assertStringContainsString('Chưa đủ cọc', $e->getMessage());
        }

        // Khách chuyển đủ nhưng sau hạn: hệ thống không tự chuẩn bị, trang khách vẫn hiển thị quá hạn.
        $service->verify($this->payment($orderId, 90000, 'PENDING', ['paid_at' => '2026-11-27 09:30:00']), $admin, 'VERIFIED', '2026-11-27 09:31', self::AFTER_DEADLINE);
        $order = $this->order($orderId);
        $this->assertSame('SOURCE_CONFIRMED', $order['status']);
        $this->assertSame(OrderDetailService::STATE_OVERDUE, OrderDetailService::state(
            $order, $service->summary($order), $service->depositGate($order, self::AFTER_DEADLINE)
        ));

        $first  = $service->continueAfterOverdue($orderId, $admin, self::AFTER_DEADLINE);
        $second = $service->continueAfterOverdue($orderId, $admin, self::AFTER_DEADLINE);

        $this->assertFalse($first['replayed']);
        $this->assertTrue($second['replayed']);
        $this->assertSame('PREPARING', $this->order($orderId)['status']);
        $this->assertSame('2026-11-27 09:00:00', $this->order($orderId)['deposit_deadline'], 'Hạn cọc gốc giữ nguyên.');
    }

    public function testFarmLateOrderIsNeverContinuedOrReopenedForDeposit(): void
    {
        $orderId = $this->readyOrder(['stock_deducted_at' => '2026-11-27 10:12:00']);
        $service = new PaymentService($this->db);
        $order   = $this->order($orderId);

        $this->assertFalse($service->depositGate($order, '2026-11-27 10:30:00')['open'], 'Không mở lại hướng dẫn cọc.');

        $this->expectException(PaymentException::class);
        $this->expectExceptionMessage('tạo đơn mới');
        $service->continueAfterOverdue($orderId, $this->createUser('SUPER_ADMIN'), '2026-11-27 10:30:00');
    }

    public function testBalanceIsRecordedOnceAndOrderBecomesPaid(): void
    {
        $orderId = $this->readyOrder(['status' => 'PREPARING']);
        $admin   = $this->createUser('SUPER_ADMIN');
        $this->payment($orderId, 90000, 'VERIFIED', ['verified_by' => $admin]);
        $service = new PaymentService($this->db);
        $key     = CheckoutService::newIdempotencyKey();
        $input   = ['amount' => '240.000', 'method' => 'COD', 'received_at' => '2026-11-28T10:00', 'reference_code' => ''];

        try {
            $service->recordBalance($orderId, $admin, ['amount' => '250.000'] + $input, CheckoutService::newIdempotencyKey(), '2026-11-28 11:00:00');
            $this->fail('Không ghi thu vượt số còn lại.');
        } catch (PaymentException $e) {
            $this->assertArrayHasKey('amount', $e->getFieldErrors());
        }

        $first  = $service->recordBalance($orderId, $admin, $input, $key, '2026-11-28 11:00:00');
        $second = $service->recordBalance($orderId, $admin, $input, $key, '2026-11-28 11:00:05');

        $this->assertFalse($first['replayed']);
        $this->assertTrue($second['replayed']);
        $this->assertSame(1, $this->rows('payments', ['payment_kind' => 'BALANCE']));
        $this->assertSame(['BALANCE', 'COD', 'VERIFIED'], [$first['payment']['payment_kind'], $first['payment']['method'], $first['payment']['status']]);
        $this->assertSame('PAID', $this->order($orderId)['payment_status']);
        $this->assertSame(0, $service->summary($this->order($orderId))['remaining']);
    }

    public function testBalanceNeedsConfirmedShippingFee(): void
    {
        $orderId = $this->readyOrder(['shipping_fee_status' => 'ESTIMATED']);

        $this->expectException(PaymentException::class);
        (new PaymentService($this->db))->recordBalance($orderId, $this->createUser('SUPER_ADMIN'), [
            'amount' => '1.000', 'method' => 'COD', 'received_at' => '2026-11-26 10:00',
        ], CheckoutService::newIdempotencyKey(), self::BEFORE_DEADLINE);
    }

    public function testSlowSourceWarningAfterTwelveHoursIsRaisedOnce(): void
    {
        $slow  = $this->createOrder(['status' => 'PENDING_SOURCE', 'created_at' => '2026-11-26 08:00:00']);
        $fresh = $this->createOrder(['status' => 'NEEDS_COORDINATION', 'created_at' => '2026-11-26 10:00:00']);
        $this->createOrder(['status' => 'SOURCE_CONFIRMED', 'created_at' => '2026-11-26 07:00:00', 'stock_deducted_at' => '2026-11-26 08:00:00']);
        $now     = '2026-11-26 21:00:00'; // 13 giờ sau đơn chậm, 11 giờ sau đơn mới
        $service = new PaymentService($this->db);
        cache()->delete('aquafish_slow_source_' . $slow);
        cache()->delete('aquafish_slow_source_' . $fresh);

        $this->assertSame([$slow], array_map('intval', array_column($service->slowSourceOrders($now), 'id')));
        $this->assertSame([$slow], array_map('intval', array_column($service->takeNewSlowSourceWarnings($now), 'id')));
        $this->assertSame([], $service->takeNewSlowSourceWarnings($now), 'L7: không cảnh báo lặp.');
        $this->assertSame('2026-11-27 09:00:00', $this->order($slow)['deposit_deadline'], 'Cảnh báo không đổi hạn cọc gốc.');

        cache()->delete('aquafish_slow_source_' . $slow);
    }

    public function testAmountAndDateParsing(): void
    {
        $this->assertSame(90000, PaymentService::parseAmount('90.000 đ'));
        $this->assertSame(90000, PaymentService::parseAmount(' 90000 '));
        $this->assertNull(PaymentService::parseAmount('9e4'));
        $this->assertNull(PaymentService::parseAmount('-1'));
        $this->assertSame('2026-11-26 14:30:00', PaymentService::parseDateTime('2026-11-26T14:30'));
        $this->assertNull(PaymentService::parseDateTime('2026-02-30 10:00'));
        $this->assertNull(PaymentService::parseDateTime('hôm qua'));
    }

    /**
     * Đơn đã xác nhận nguồn, phí đã chốt, chưa có khoản thu (mặc định đủ ba điều kiện trước hạn).
     */
    private function readyOrder(array $override = []): int
    {
        $orderId = $this->createOrder(array_replace([
            'goods_total' => '300000.00', 'subtotal' => '300000.00', 'deposit_amount' => '90000.00',
            'shipping_fee' => '30000.00', 'shipping_fee_status' => 'CONFIRMED', 'allocation_type' => 'SINGLE',
            'status' => 'SOURCE_CONFIRMED', 'stock_deducted_at' => '2026-11-26 10:00:00',
        ], $override));
        $itemId = $this->addItem($orderId, 'MOLLY-DEN-CAP', 2);
        $this->allocate($orderId, [[$itemId, 1, 2]]);

        return $orderId;
    }

    private function payment(int $orderId, int $amount, string $status, array $override = []): int
    {
        $this->db->table('payments')->insert(array_replace([
            'order_id'        => $orderId,
            'payment_kind'    => 'DEPOSIT',
            'method'          => 'TRANSFER',
            'amount'          => number_format($amount, 2, '.', ''),
            'reference_code'  => 'FT' . random_int(100000, 999999),
            'status'          => $status,
            'verified_at'     => $status === 'PENDING' ? null : '2026-11-26 12:00:00',
            'paid_at'         => '2026-11-26 11:00:00',
            'created_at'      => '2026-11-26 11:05:00',
            'idempotency_key' => CheckoutService::newIdempotencyKey(),
        ], $override));

        return (int) $this->db->insertID();
    }

    /**
     * @return array<string, string>
     */
    private function declaration(array $override = []): array
    {
        return array_replace(['amount' => '90.000', 'paid_at' => '2026-11-26T14:30', 'reference_code' => 'FT26330123456'], $override);
    }

    /**
     * @return array<string, mixed>
     */
    private function order(int $orderId): array
    {
        return $this->db->table('orders')->where('id', $orderId)->get()->getRowArray();
    }
}
