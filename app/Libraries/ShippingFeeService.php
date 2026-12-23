<?php

namespace App\Libraries;

use CodeIgniter\Database\BaseConnection;
use Config\Database;
use Throwable;

/**
 * CODE-13 · Phí giao (docs/code-04-contract.md mục 3, thao tác P1).
 *
 * Điểm xuất phát: đơn SINGLE lấy trại cung ứng hiện hành, đơn MULTI lấy `orders.hub_farm_id`.
 * Công thức và Haversine dùng lại của CODE-12 (SourceAllocationService) để hai task không lệch nhau.
 */
class ShippingFeeService
{
    public const STATUS_ESTIMATED = 'ESTIMATED';
    public const STATUS_CONFIRMED = 'CONFIRMED';

    /** Trạng thái đơn đã kết thúc: không chốt phí hay sửa tọa độ nữa. */
    private const CLOSED_STATUSES = ['HANDED_OVER', 'DELIVERED', 'CANCELLED'];

    private BaseConnection $db;
    private SourceAllocationService $allocation;

    public function __construct(?BaseConnection $db = null, ?SourceAllocationService $allocation = null)
    {
        $this->db         = $db ?? Database::connect();
        $this->allocation = $allocation ?? new SourceAllocationService($this->db);
    }

    /**
     * Tính phí theo trại xuất phát hiện hành và tọa độ giao.
     *
     * @param array<string, mixed> $order
     *
     * @return array{ok: bool, reason: ?string, message: ?string, origin: ?array<string, mixed>, distance_km: ?float, fee: ?int}
     */
    public function quote(array $order): array
    {
        $fail = static fn (string $reason, string $message): array => [
            'ok' => false, 'reason' => $reason, 'message' => $message, 'origin' => null, 'distance_km' => null, 'fee' => null,
        ];

        if ($order['shipping_latitude'] === null || $order['shipping_longitude'] === null) {
            return $fail('NO_COORDINATES', 'Đơn chưa có tọa độ giao hàng. Nhập tọa độ trước khi chốt phí.');
        }

        $origin = $this->originFarm($order);
        if ($origin === null) {
            return $fail('NO_ORIGIN', $order['allocation_type'] === 'MULTI'
                ? 'Đơn gom chưa có trại đầu mối.'
                : 'Đơn chưa có phương án nguồn (trại cung ứng). Điều phối nguồn trước khi chốt phí.');
        }
        if ($origin['latitude'] === null || $origin['longitude'] === null) {
            return $fail('ORIGIN_NO_COORDINATES', 'Trại xuất phát chưa có tọa độ.');
        }

        $distance = $this->allocation->haversineKm(
            (float) $origin['latitude'],
            (float) $origin['longitude'],
            (float) $order['shipping_latitude'],
            (float) $order['shipping_longitude'],
        );

        return [
            'ok'          => true,
            'reason'      => null,
            'message'     => null,
            'origin'      => $origin,
            'distance_km' => round($distance, 2),
            'fee'         => $this->allocation->calculateEstimatedShippingFee($distance),
        ];
    }

    /**
     * P1 · Admin tổng chốt phí. Phí đúng bằng phí dự kiến khách đã thấy (hoặc chưa có phí dự kiến) thì
     * chốt ngay. Phí khác dự kiến phải chờ khách đồng ý — quy trình đó chờ nhóm chốt (Issue #17, L4).
     *
     * @return array{order: array<string, mixed>, fee: int, replayed: bool}
     */
    public function confirm(int $orderId): array
    {
        $this->db->transBegin();

        try {
            $order = $this->lockOrder($orderId);

            if ($order['shipping_fee_status'] === self::STATUS_CONFIRMED) {
                $this->db->transCommit();

                return ['order' => $order, 'fee' => (int) round((float) $order['shipping_fee']), 'replayed' => true];
            }
            $this->assertOpen($order);

            $quote = $this->quote($order);
            if (! $quote['ok']) {
                throw new PaymentException((string) $quote['message']);
            }

            $estimated = (int) round((float) $order['shipping_fee']);
            if ($estimated > 0 && $estimated !== $quote['fee']) {
                // TODO(CODE-13, chờ chốt L4): lưu phí mới chờ khách đồng ý + thời điểm đồng ý.
                throw new PaymentException(sprintf(
                    'Phí theo trại xuất phát hiện tại là %s, khác phí dự kiến %s đã báo khách. '
                    . 'Cần khách đồng ý phí mới trước khi chốt — quy trình này đang chờ nhóm thống nhất (Issue #17).',
                    self::money($quote['fee']),
                    self::money($estimated),
                ));
            }

            $this->db->table('orders')->where('id', $orderId)->update([
                'shipping_fee'        => number_format($quote['fee'], 2, '.', ''),
                'shipping_fee_status' => self::STATUS_CONFIRMED,
            ]);

            if ($this->db->transStatus() === false || $this->db->transCommit() === false) {
                throw new PaymentException('Không lưu được phí giao, vui lòng thử lại.');
            }
        } catch (Throwable $e) {
            $this->db->transRollback();

            throw $e;
        }

        return ['order' => $this->findOrder($orderId), 'fee' => $quote['fee'], 'replayed' => false];
    }

    /**
     * Admin tổng nhập/chỉnh tọa độ giao khi khách không chia sẻ vị trí ở checkout. Chỉ khi phí chưa chốt.
     *
     * @return array<string, mixed> đơn sau khi cập nhật
     */
    public function updateCoordinates(int $orderId, string $latitude, string $longitude): array
    {
        [$lat, $lng] = self::parseCoordinates($latitude, $longitude);

        $order = $this->findOrder($orderId);
        $this->assertOpen($order);
        if ($order['shipping_fee_status'] === self::STATUS_CONFIRMED) {
            throw new PaymentException('Phí giao đã chốt, không sửa tọa độ được nữa.');
        }

        $this->db->table('orders')->where('id', $orderId)->update([
            'shipping_latitude'  => number_format($lat, 7, '.', ''),
            'shipping_longitude' => number_format($lng, 7, '.', ''),
        ]);

        return $this->findOrder($orderId);
    }

    /**
     * Kiểm tra cặp tọa độ (cả hai cùng có). Dùng chung cho checkout và Admin.
     *
     * @return array{0: float, 1: float}
     */
    public static function parseCoordinates(string $latitude, string $longitude): array
    {
        $latitude  = trim($latitude);
        $longitude = trim($longitude);
        if (! is_numeric($latitude) || ! is_numeric($longitude)) {
            throw new PaymentException('Tọa độ không hợp lệ.', ['coordinates' => 'Nhập vĩ độ và kinh độ dạng số, ví dụ 10.4550, 105.6400.']);
        }

        $lat = (float) $latitude;
        $lng = (float) $longitude;
        if ($lat < -90 || $lat > 90 || $lng < -180 || $lng > 180) {
            throw new PaymentException('Tọa độ không hợp lệ.', ['coordinates' => 'Vĩ độ trong khoảng −90…90, kinh độ trong khoảng −180…180.']);
        }

        return [$lat, $lng];
    }

    /**
     * Trại xuất phát hiện hành: MULTI → trại đầu mối; SINGLE → trại duy nhất trong phân bổ hiện hành.
     *
     * @param array<string, mixed> $order
     *
     * @return array<string, mixed>|null
     */
    public function originFarm(array $order): ?array
    {
        if ($order['allocation_type'] === 'MULTI') {
            return $order['hub_farm_id'] === null ? null : $this->farm((int) $order['hub_farm_id']);
        }

        $farmIds = array_column($this->db->table('order_allocations oa')
            ->distinct()->select('oa.farm_id')
            ->join('order_items oi', 'oi.id = oa.order_item_id')
            ->where('oi.order_id', (int) $order['id'])
            ->where('oa.is_current', 1)
            ->get()->getResultArray(), 'farm_id');

        return count($farmIds) === 1 ? $this->farm((int) $farmIds[0]) : null;
    }

    /**
     * @return array<string, mixed>
     */
    public function findOrder(int $orderId): array
    {
        $order = $this->db->table('orders')->where('id', $orderId)->get()->getRowArray();
        if (! is_array($order)) {
            throw new PaymentException('Không tìm thấy đơn hàng.');
        }

        return $order;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function farm(int $farmId): ?array
    {
        $farm = $this->db->table('farms')->where('id', $farmId)->get()->getRowArray();

        return is_array($farm) ? $farm : null;
    }

    /**
     * @return array<string, mixed>
     */
    private function lockOrder(int $orderId): array
    {
        $order = $this->db->query('SELECT * FROM orders WHERE id = ? FOR UPDATE', [$orderId])->getRowArray();
        if (! is_array($order)) {
            throw new PaymentException('Không tìm thấy đơn hàng.');
        }

        return $order;
    }

    /**
     * @param array<string, mixed> $order
     */
    private function assertOpen(array $order): void
    {
        if (in_array($order['status'], self::CLOSED_STATUSES, true)) {
            throw new PaymentException('Đơn đã bàn giao, đã giao hoặc đã hủy — không thay đổi phí giao.');
        }
    }

    public static function money(float|int $amount): string
    {
        return number_format($amount, 0, ',', '.') . ' đ';
    }
}
