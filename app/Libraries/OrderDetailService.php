<?php

namespace App\Libraries;

use CodeIgniter\Database\BaseConnection;
use Config\Database;

/**
 * Dữ liệu cho trang chi tiết đơn phía người mua (Figma MH05-C, MH05, MH05-D, MH09-C, MH09-E).
 * Dùng chung cho trang kết quả đặt hàng (CODE-11) và trang chi tiết đơn (CODE-13).
 */
class OrderDetailService
{
    /** Trạng thái hiển thị, theo thứ tự ưu tiên khi xét. */
    public const STATE_CANCELLED      = 'cancelled';
    public const STATE_DEPOSIT_DONE   = 'deposit_done';   // MH05-D
    public const STATE_OVERDUE        = 'overdue';        // MH09-C (khách trễ) / MH09-G (trại trễ)
    public const STATE_PENDING_SOURCE = 'pending_source'; // MH05-C
    public const STATE_AWAITING_FEE   = 'awaiting_fee';
    public const STATE_DEPOSIT_OPEN   = 'deposit_open';   // MH05 · Đơn đã xác minh / MH09-E

    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? Database::connect();
    }

    /**
     * @return array<string, mixed>|null null khi không có đơn
     */
    public function build(string $orderCode, ?string $now = null): ?array
    {
        $saved = (new CheckoutService($this->db))->findOrderByCode($orderCode);
        if ($saved === null) {
            return null;
        }

        $order    = $saved['order'];
        $payments = new PaymentService($this->db);
        $summary  = $payments->summary($order);
        $gate     = $payments->depositGate($order, $now);
        $origin   = (new ShippingFeeService($this->db))->originFarm($order);

        return [
            'order'    => $order,
            'items'    => $saved['items'],
            'summary'  => $summary,
            'gate'     => $gate,
            'state'    => self::state($order, $summary, $gate),
            'overdue'  => $payments->overdueBranch($order, $now), // PaymentService::OVERDUE_* hoặc null
            'farmName' => $origin['name'] ?? null,
            'isHub'    => $order['allocation_type'] === 'MULTI',
        ];
    }

    /**
     * @param array<string, mixed> $order
     * @param array<string, mixed> $summary
     * @param array<string, bool>  $gate
     */
    public static function state(array $order, array $summary, array $gate): string
    {
        return match (true) {
            $order['status'] === 'CANCELLED'                               => self::STATE_CANCELLED,
            // Cọc đủ nhưng chuyển sau hạn (đơn vẫn SOURCE_CONFIRMED): còn chờ Admin đối soát → vẫn là quá hạn.
            $summary['verified_deposit'] >= $summary['deposit_required']
                && ! ($order['status'] === 'SOURCE_CONFIRMED' && ! $gate['before_deadline']) => self::STATE_DEPOSIT_DONE,
            ! $gate['before_deadline']                                     => self::STATE_OVERDUE,
            in_array($order['status'], ['PENDING_SOURCE', 'NEEDS_COORDINATION'], true) => self::STATE_PENDING_SOURCE,
            ! $gate['fee_confirmed']                                       => self::STATE_AWAITING_FEE,
            default                                                        => self::STATE_DEPOSIT_OPEN,
        };
    }
}
