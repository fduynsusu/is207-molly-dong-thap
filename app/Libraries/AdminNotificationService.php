<?php

namespace App\Libraries;

use CodeIgniter\Database\BaseConnection;
use Config\Database;
use DateTimeImmutable;
use Throwable;

/**
 * CODE-20: creates short-lived admin WebSocket credentials and publishes
 * committed order events to the internal CODE-07 WebSocket gateway.
 */
final class AdminNotificationService
{
    private const DEFAULT_PUBLIC_URL = 'ws://127.0.0.1:8081/__code07/ws';
    private const DEFAULT_INTERNAL_URL = 'http://websocket:8081/__code20/publish';

    public function __construct(private ?BaseConnection $db = null)
    {
        $this->db ??= Database::connect();
    }

    public function publicUrl(): string
    {
        return (string) env('CODE20_WS_PUBLIC_URL', self::DEFAULT_PUBLIC_URL);
    }

    /** @param array<string,mixed> $user */
    public function issueToken(array $user, int $ttl = 3600): string
    {
        $now = time();
        $payload = [
            'sub'      => (int) ($user['id'] ?? 0),
            'role'     => (string) ($user['role'] ?? ''),
            'farm_id'  => isset($user['farm_id']) ? (int) $user['farm_id'] : null,
            'channels' => array_values(array_filter([
                'account:' . (int) ($user['id'] ?? 0),
                ! empty($user['farm_id']) ? 'farm:' . (int) $user['farm_id'] : null,
                ($user['role'] ?? '') === 'SUPER_ADMIN' ? 'role:SUPER_ADMIN' : null,
            ])),
            'iat'      => $now,
            'exp'      => $now + $ttl,
        ];

        $encoded = $this->base64url((string) json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        $signature = $this->base64url(hash_hmac('sha256', $encoded, $this->secret(), true));

        return $encoded . '.' . $signature;
    }

    /**
     * Publish the current committed order state. The gateway filters delivery
     * again using the channels embedded in the authenticated WebSocket token.
     *
     * @return bool whether the gateway accepted the event
     */
    public function publishOrderEvent(int $orderId, string $eventType, string $message): bool
    {
        $order = $this->db->table('orders')->where('id', $orderId)->get()->getRowArray();
        if (! is_array($order)) {
            return false;
        }

        $itemIds = $this->db->table('order_items')
            ->select('id')->where('order_id', $orderId)->get()->getResultArray();
        $farmIds = $itemIds === [] ? [] : $this->db->table('order_allocations')
            ->select('farm_id')
            ->where('is_current', 1)
            ->whereIn('order_item_id', array_column($itemIds, 'id'))
            ->get()->getResultArray();

        $channels = ['role:SUPER_ADMIN'];
        foreach ($farmIds as $farm) {
            $channels[] = 'farm:' . (int) $farm['farm_id'];
        }

        return $this->publish([
            'event_key' => $orderId . ':' . strtoupper($eventType),
            'event_type' => strtoupper($eventType),
            'order' => [
                'id' => (int) $order['id'],
                'code' => (string) $order['order_code'],
                'status' => (string) $order['status'],
                'payment_status' => (string) $order['payment_status'],
                'deposit_deadline' => (string) $order['deposit_deadline'],
            ],
            'message' => $message,
            'channels' => array_values(array_unique($channels)),
            'occurred_at' => (new DateTimeImmutable())->format(DATE_ATOM),
        ]);
    }

    /** @param array<string,mixed> $event */
    public function publish(array $event): bool
    {
        $json = json_encode($event, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $context = stream_context_create([
            'http' => [
                'method' => 'POST',
                'header' => "Content-Type: application/json\r\nX-Code20-Secret: " . $this->secret() . "\r\n",
                'content' => $json,
                'timeout' => 2,
                'ignore_errors' => true,
            ],
        ]);

        try {
            $response = @file_get_contents((string) env('CODE20_WS_INTERNAL_URL', self::DEFAULT_INTERNAL_URL), false, $context);
            return is_string($response) && str_contains($response, 'accepted');
        } catch (Throwable $exception) {
            log_message('error', 'CODE-20 WebSocket publish failed: {message}', ['message' => $exception->getMessage()]);
            return false;
        }
    }

    private function secret(): string
    {
        return (string) env('CODE20_WS_SECRET', 'aquafish-code20-local-secret');
    }

    private function base64url(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
