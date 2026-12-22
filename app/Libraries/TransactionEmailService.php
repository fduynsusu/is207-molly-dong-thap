<?php

namespace App\Libraries;

use CodeIgniter\Database\BaseConnection;
use Config\Database;
use Config\Services;
use DateTimeImmutable;
use RuntimeException;
use Throwable;

/**
 * CODE-19. Discover committed order events and record one durable delivery per event.
 * SMTP is executed only after the delivery row has been claimed; no business row is changed.
 */
final class TransactionEmailService
{
    private const TABLE = 'transaction_email_outbox';
    private const OPEN = ['PENDING_SOURCE', 'NEEDS_COORDINATION', 'SOURCE_CONFIRMED'];
    private BaseConnection $db;
    private \Closure $send;

    /** The optional transport is used by tests; the default uses CODE-07 SMTP configuration. */
    public function __construct(?BaseConnection $db = null, ?callable $send = null)
    {
        $this->db = $db ?? Database::connect();
        $this->send = $send === null ? self::sendSmtp(...) : \Closure::fromCallable($send);
    }

    /** Discover notifications for one existing order and deliver pending/retryable messages. */
    public function processOrder(int $orderId, ?DateTimeImmutable $now = null): array
    {
        $now ??= new DateTimeImmutable();
        $eligible = $this->recordOrder($orderId, $now);

        return $this->deliverOrder($orderId, $now, $eligible);
    }

    /** Persist the current event snapshots, without SMTP. Call only after business commit. */
    public function recordOrder(int $orderId, ?DateTimeImmutable $now = null): array
    {
        $now ??= new DateTimeImmutable();
        $order = $this->db->table('orders')->where('id', $orderId)->get()->getRowArray();
        if ($order === null) {
            throw new RuntimeException('Order not found for transaction email.');
        }

        $events = $this->events($order, $now);
        foreach ($events as $event) {
            // Never replace the original snapshot or reset attempts on a duplicate event.
            $inserted = $this->db->query(
                'INSERT INTO ' . self::TABLE . ' (order_id, event_key, event_type, recipient, subject, body, next_attempt_at, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE event_key = event_key',
                [$orderId, $event['key'], $event['type'], $order['buyer_email'],
                    $event['subject'], $event['body'], $this->date($now), $this->date($now)]
            );
            if ($inserted === false) {
                throw new RuntimeException('Could not persist transaction email.');
            }
        }

        // Stop obsolete pending deadline notifications when the payment/order state changes.
        $eligible = array_column($events, 'key');
        foreach (['DEPOSIT_DUE', 'DEPOSIT_EXPIRED'] as $type) {
            $key = $orderId . ':' . $type;
            if (! in_array($key, $eligible, true)) {
                $this->db->table(self::TABLE)->where('event_key', $key)
                    ->where('state', 'PENDING')->where('claim_token', null)
                    ->update(['state' => 'SKIPPED']);
            }
        }

        return $eligible;
    }

    /** Process orders created since the explicitly configured go-live time, in bounded batches. */
    public function processSince(string $since): array
    {
        $result = ['orders' => 0, 'sent' => 0, 'failed' => 0];
        $lastId = 0;
        do {
            $orders = $this->db->table('orders')->select('id')->where('created_at >=', $since)
                ->where('id >', $lastId)->orderBy('id')->limit(100)->get()->getResultArray();
            foreach ($orders as $order) {
                $lastId = (int) $order['id'];
                $counts = $this->processOrder($lastId);
                $result['orders']++;
                $result['sent'] += $counts['sent'];
                $result['failed'] += $counts['failed'];
            }
        } while (count($orders) === 100);

        return $result;
    }

    private function events(array $order, DateTimeImmutable $now): array
    {
        $id = (int) $order['id'];
        $code = $order['order_code'];
        $deadline = new DateTimeImmutable($order['deposit_deadline']);
        $status = $order['status'];
        $payments = $this->db->table('payments')->where('order_id', $id)->orderBy('id')->get()->getResultArray();
        $verified = 0.0;
        $deposit = 0.0;
        foreach ($payments as $payment) {
            if ($payment['status'] === 'VERIFIED') {
                $verified += (float) $payment['amount'];
                if ($payment['payment_kind'] === 'DEPOSIT') {
                    $deposit += (float) $payment['amount'];
                }
            }
        }

        $missing = max(0, (float) $order['deposit_amount'] - $deposit);
        $money = static fn ($value): string => number_format((float) $value, 0, ',', '.') . ' đ';
        $deadlineText = $deadline->format('d/m/Y H:i');
        $events = [];
        $add = static function (string $type, string $title, string $message, string $suffix = '') use (&$events, $id, $code): void {
            $events[] = [
                'key' => $id . ':' . $type . $suffix,
                'type' => $type,
                'subject' => '[AquaFish] ' . $title . ' - ' . $code,
                'body' => "Mã đơn hàng: {$code}\n\n" . $message
                    . "\n\nTheo dõi đơn tại AquaFish. Khách mua không có tài khoản sử dụng mã tra cứu gửi riêng hoặc yêu cầu cấp lại mã.\nAquaFish",
            ];
        };

        $add('ORDER_PLACED', 'Xác nhận đặt hàng',
            'Đơn hàng đã được ghi nhận. Tiền hàng sau giảm: ' . $money($order['goods_total'])
            . '. Cọc yêu cầu: ' . $money($order['deposit_amount']) . '. Hạn cọc gốc: ' . $deadlineText
            . '. Vui lòng chờ xác nhận nguồn và phí giao trước khi chuyển cọc.');

        if (in_array($status, self::OPEN, true) && $missing > 0) {
            if ($now >= $deadline) {
                $add('DEPOSIT_EXPIRED', 'Đã đến hạn cọc',
                    'Hạn cọc gốc: ' . $deadlineText . '. Cọc còn thiếu: ' . $money($missing)
                    . '. Vui lòng tạm dừng chuyển tiền và liên hệ AquaFish để đối soát.');
            } elseif ($status === 'SOURCE_CONFIRMED' && $order['stock_deducted_at'] !== null
                && $order['shipping_fee_status'] === 'CONFIRMED' && $deadline <= $now->modify('+2 hours')) {
                $add('DEPOSIT_DUE', 'Nhắc hạn cọc',
                    'Cọc còn thiếu: ' . $money($missing) . '. Hạn cọc: ' . $deadlineText
                    . '. Nguồn và phí giao đã được xác nhận; vui lòng xem hướng dẫn thanh toán của đơn.');
            }
        }

        foreach ($payments as $payment) {
            if ($payment['status'] === 'VERIFIED') {
                $add('PAYMENT_VERIFIED', 'Đã xác minh khoản thu',
                    'Khoản thu đã xác minh: ' . $money($payment['amount'])
                    . '. Tổng đã xác minh: ' . $money($verified)
                    . '. Cọc còn thiếu: ' . $money($missing)
                    . ($order['shipping_fee_status'] === 'CONFIRMED'
                        ? '. Tổng còn phải trả: ' . $money(max(0, (float) $order['goods_total'] + (float) $order['shipping_fee'] - $verified)) : '. Phí giao đang dự kiến.'),
                    ':' . $payment['id']);
            } elseif ($payment['status'] === 'REJECTED') {
                $add('PAYMENT_REJECTED', 'Kết quả xác minh khoản thu',
                    'Khoản thu ' . $money($payment['amount']) . ' chưa được chấp nhận. Vui lòng liên hệ AquaFish để đối soát.',
                    ':' . $payment['id']);
            }
        }

        if ($order['stock_deducted_at'] !== null) {
            $add('SOURCE_CONFIRMED', 'Đã xác nhận nguồn', 'Trại cung ứng đã xác nhận nguồn hàng.');
        }
        if ($status === 'PREPARING') {
            $add('PREPARING', 'Đang chuẩn bị hàng', 'Đơn hàng đang được chuẩn bị.');
        }
        if ($order['handed_over_at'] !== null) {
            $add('HANDED_OVER', 'Đã bàn giao vận chuyển', 'Đơn hàng đã được bàn giao cho đơn vị vận chuyển.');
        }
        if ($status === 'DELIVERED') {
            $add('DELIVERED', 'Giao hàng thành công', 'Đơn hàng đã được ghi nhận giao thành công.');
        }

        $cancellation = $this->db->table('cancellations')->where('order_id', $id)->get()->getRowArray();
        if ($status === 'CANCELLED' && $cancellation !== null) {
            $add('CANCELLED', 'Đơn hàng đã hủy', 'Đơn hàng đã hủy. Lý do: ' . $cancellation['reason']);
            $refund = $this->db->table('refunds')->where('cancellation_id', $cancellation['id'])->get()->getRowArray();
            if ($refund !== null && in_array($refund['status'], ['PENDING', 'COMPLETED', 'FAILED'], true)) {
                $label = ['PENDING' => 'Đang chờ hoàn tiền', 'COMPLETED' => 'Đã hoàn tiền', 'FAILED' => 'Hoàn tiền chưa thành công'][$refund['status']];
                $add('REFUND_' . $refund['status'], $label, $label . '. Số tiền: ' . $money($refund['amount']) . '.');
            }
        }

        return $events;
    }

    private function deliverOrder(int $orderId, DateTimeImmutable $now, array $eligible): array
    {
        $counts = ['sent' => 0, 'failed' => 0];
        $at = $this->date($now);
        $rows = $this->db->table(self::TABLE)->where('order_id', $orderId)->where('state', 'PENDING')
            ->where('next_attempt_at <=', $at)->orderBy('id')->get()->getResultArray();

        foreach ($rows as $row) {
            $token = bin2hex(random_bytes(16));
            // Conditional claim coordinates concurrent workers; expired leases can be retried.
            $claimed = $this->db->query(
                'UPDATE ' . self::TABLE . ' SET claim_token = ?, claimed_until = ?, attempts = attempts + 1
                 WHERE id = ? AND state = ? AND next_attempt_at <= ?
                 AND (claimed_until IS NULL OR claimed_until <= ?)',
                [$token, $this->date($now->modify('+5 minutes')), $row['id'], 'PENDING', $at, $at]
            );
            if ($claimed === false) {
                throw new RuntimeException('Could not claim transaction email.');
            }
            if ($this->db->affectedRows() !== 1) {
                continue;
            }

            if (in_array($row['event_type'], ['DEPOSIT_DUE', 'DEPOSIT_EXPIRED'], true)
                && ! in_array($row['event_key'], $eligible, true)) {
                $this->finish((int) $row['id'], $token, ['state' => 'SKIPPED']);
                continue;
            }

            try {
                $sent = ($this->send)($row['recipient'], $row['subject'], $row['body']);
            } catch (Throwable) {
                $sent = false;
            }
            if ($sent) {
                $this->finish((int) $row['id'], $token, ['state' => 'SENT', 'sent_at' => $at, 'body' => '']);
                $counts['sent']++;
            } else {
                $delay = min(3600, 60 * (2 ** min(6, (int) $row['attempts'])));
                $this->finish((int) $row['id'], $token, ['next_attempt_at' => $this->date($now->modify("+{$delay} seconds"))]);
                log_message('error', 'CODE-19 SMTP failed; event {event} order #{id}, retry scheduled.', ['event' => $row['event_type'], 'id' => $orderId]);
                $counts['failed']++;
            }
        }

        return $counts;
    }

    private function finish(int $id, string $token, array $update): void
    {
        $updated = $this->db->table(self::TABLE)->where('id', $id)->where('claim_token', $token)
            ->update($update + ['claim_token' => null, 'claimed_until' => null]);
        if (! $updated || $this->db->affectedRows() !== 1) {
            throw new RuntimeException('Could not record transaction email delivery result.');
        }
    }

    public static function sendSmtp(string $recipient, string $subject, string $body): bool
    {
        $config = config('Email');
        if ($config->protocol !== 'smtp' || $config->SMTPHost === '' || $config->fromEmail === ''
            || filter_var($recipient, FILTER_VALIDATE_EMAIL) === false) {
            return false;
        }
        $email = Services::email(null, false);
        $email->setFrom($config->fromEmail, $config->fromName)->setTo($recipient)
            ->setSubject($subject)->setMailType('text')->setMessage($body);

        return $email->send();
    }

    private function date(DateTimeImmutable $date): string
    {
        return $date->format('Y-m-d H:i:s');
    }
}
