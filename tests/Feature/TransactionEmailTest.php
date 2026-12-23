<?php

namespace Tests\Feature;

use App\Libraries\TransactionEmailService;
use DateTimeImmutable;
use Tests\Support\ContractTestCase;

final class TransactionEmailTest extends ContractTestCase
{
    public function testEventsUseBuyerEmailAndCommittedBusinessResults(): void
    {
        $sent = [];
        $service = new TransactionEmailService($this->db, $this->recordTransport($sent));
        $now = new DateTimeImmutable('2026-11-27 08:00:00');
        $id = $this->createOrder([
            'status' => 'SOURCE_CONFIRMED', 'shipping_fee_status' => 'CONFIRMED',
            'shipping_fee' => '30000.00', 'stock_deducted_at' => '2026-11-26 10:00:00',
        ]);
        $this->db->table('payments')->insert([
            'order_id' => $id, 'payment_kind' => 'DEPOSIT', 'method' => 'TRANSFER',
            'amount' => '50000.00', 'status' => 'VERIFIED', 'created_at' => self::NOW,
            'verified_at' => self::NOW, 'idempotency_key' => 'mail-test-verified',
        ]);
        $this->db->table('payments')->insert([
            'order_id' => $id, 'payment_kind' => 'DEPOSIT', 'method' => 'TRANSFER',
            'amount' => '40000.00', 'status' => 'PENDING', 'created_at' => self::NOW,
            'idempotency_key' => 'mail-test-pending',
        ]);

        $this->assertSame(['sent' => 4, 'failed' => 0], $service->processOrder($id, $now));
        $body = implode("\n", array_column($sent, 2));
        $this->assertStringContainsString('40.000 đ', $body);
        $this->assertStringContainsString('280.000 đ', $body);
        $this->assertSame(['guest@example.test'], array_values(array_unique(array_column($sent, 0))));
        $this->assertSame(['sent' => 0, 'failed' => 0], $service->processOrder($id, $now));
        $this->assertCount(4, $sent);

        $this->db->table('orders')->where('id', $id)->update(['status' => 'PREPARING']);
        $this->assertSame(1, $service->processOrder($id, $now)['sent']);
        $this->db->table('orders')->where('id', $id)->update(['status' => 'HANDED_OVER', 'handed_over_at' => self::NOW]);
        $this->assertSame(1, $service->processOrder($id, $now)['sent']);
        $this->db->table('orders')->where('id', $id)->update(['status' => 'DELIVERED']);
        $this->assertSame(1, $service->processOrder($id, $now)['sent']);
        $this->assertStringContainsString('Giao hàng thành công', $sent[6][1]);
        $this->assertSame(1, $this->rows('orders'));
    }

    public function testFailedEmailRetriesWithoutChangingOrderAndSkipsObsoleteReminder(): void
    {
        $now = new DateTimeImmutable('2026-11-27 08:00:00');
        $id = $this->createOrder([
            'status' => 'SOURCE_CONFIRMED', 'shipping_fee_status' => 'CONFIRMED',
            'stock_deducted_at' => self::NOW,
        ]);
        $before = $this->db->table('orders')->where('id', $id)->get()->getRowArray();
        $fail = new TransactionEmailService($this->db, static fn () => false);
        $this->assertSame(['sent' => 0, 'failed' => 3], $fail->processOrder($id, $now));
        $this->assertSame(['sent' => 0, 'failed' => 0], $fail->processOrder($id, $now->modify('+30 seconds')));
        $this->assertSame($before, $this->db->table('orders')->where('id', $id)->get()->getRowArray());
        $this->assertSame(1, $this->rows('orders'));

        $sent = [];
        $retry = new TransactionEmailService($this->db, $this->recordTransport($sent));
        $this->assertSame(['sent' => 3, 'failed' => 0], $retry->processOrder($id, $now->modify('+2 hours')));
        $this->assertStringNotContainsString('Nhắc hạn cọc', implode("\n", array_column($sent, 1)));
        $this->assertStringContainsString('Đã đến hạn cọc', implode("\n", array_column($sent, 1)));
        $this->assertSame(1, $this->rows('transaction_email_outbox', ['state' => 'SKIPPED']));
        $this->assertSame(3, $this->rows('transaction_email_outbox', ['state' => 'SENT']));
    }

    public function testCancellationAndRefundUpdatesAreDistinct(): void
    {
        $id = $this->createOrder(['status' => 'CANCELLED']);
        $this->db->table('cancellations')->insert([
            'order_id' => $id, 'cancelled_by' => 'SELLER', 'reason' => 'Hết nguồn',
            'cancelled_at' => self::NOW, 'before_handover' => 1,
        ]);
        $cancellationId = (int) $this->db->insertID();
        $this->db->table('refunds')->insert(['cancellation_id' => $cancellationId, 'amount' => '50000.00', 'status' => 'PENDING']);
        $sent = [];
        $service = new TransactionEmailService($this->db, $this->recordTransport($sent));
        $now = new DateTimeImmutable('2026-11-27 10:00:00');
        $this->assertSame(3, $service->processOrder($id, $now)['sent']);
        $this->db->table('refunds')->where('cancellation_id', $cancellationId)->update(['status' => 'FAILED']);
        $this->assertSame(1, $service->processOrder($id, $now)['sent']);
        $this->assertStringContainsString('Hoàn tiền chưa thành công', $sent[3][1]);
        $this->db->table('refunds')->where('cancellation_id', $cancellationId)->update(['status' => 'COMPLETED']);
        $this->assertSame(1, $service->processOrder($id, $now)['sent']);
        $this->assertStringContainsString('Đã hoàn tiền', $sent[4][1]);
        $this->assertStringContainsString('50.000 đ', $sent[4][2]);
        $this->assertSame(0, $service->processOrder($id, $now)['sent']);
    }

    public function testRejectedPaymentAndUnconfirmedSourceDoNotInstructDeposit(): void
    {
        $id = $this->createOrder(['status' => 'NEEDS_COORDINATION']);
        $this->db->table('payments')->insert([
            'order_id' => $id, 'payment_kind' => 'DEPOSIT', 'method' => 'TRANSFER',
            'amount' => '50000.00', 'status' => 'REJECTED', 'created_at' => self::NOW,
            'idempotency_key' => 'mail-test-rejected',
        ]);
        $sent = [];
        $service = new TransactionEmailService($this->db, $this->recordTransport($sent));
        $this->assertSame(['sent' => 2, 'failed' => 0], $service->processOrder($id, new DateTimeImmutable('2026-11-27 08:00:00')));
        $this->assertStringContainsString('chưa được chấp nhận', $sent[1][2]);
        $this->assertStringNotContainsString('Nhắc hạn cọc', implode("\n", array_column($sent, 1)));
    }

    /** Real SMTP is opt-in and restricted to the local CODE-07 Mailpit container. */
    private function recordTransport(array &$sent): callable
    {
        return function (string $to, string $subject, string $body) use (&$sent): bool {
            $sent[] = [$to, $subject, $body];
            if (getenv('CODE19_SMTP_TEST') !== '1') {
                return true;
            }
            $this->assertSame('mailpit', config('Email')->SMTPHost);
            $this->assertStringEndsWith('@example.test', $to);
            $this->assertTrue(TransactionEmailService::sendSmtp($to, $subject, $body));
            $query = rawurlencode('subject:"' . $subject . '"');
            $response = json_decode(file_get_contents('http://mailpit:8025/api/v1/search?query=' . $query), true, 512, JSON_THROW_ON_ERROR);
            foreach ($response['messages'] as $summary) {
                if ($summary['Subject'] !== $subject) {
                    continue;
                }
                $mail = json_decode(file_get_contents('http://mailpit:8025/api/v1/message/' . $summary['ID']), true, 512, JSON_THROW_ON_ERROR);
                if (! in_array($to, array_column($mail['To'], 'Address'), true)) {
                    continue;
                }
                $plain = static fn (string $text): string => trim(preg_replace('/\s+/u', ' ', $text));
                if ($plain($mail['Text']) === $plain($body)) {
                    return true;
                }
            }
            $this->fail('Mailpit did not receive the expected recipient and content for ' . $subject);
        };
    }
}
