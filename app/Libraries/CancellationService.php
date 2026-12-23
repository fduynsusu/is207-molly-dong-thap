<?php

namespace App\Libraries;

use CodeIgniter\Database\BaseConnection;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

class CancellationService
{
    public const CANCEL01 = 'CANCEL01';
    public const CANCEL02 = 'CANCEL02';
    public const CANCEL03 = 'CANCEL03';

    private const CANCELLABLE_STATUSES = [
        'PENDING_SOURCE',
        'NEEDS_COORDINATION',
        'SOURCE_CONFIRMED',
        'PREPARING',
        'HANDED_OVER',
    ];

    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? db_connect();
    }

    public function cancel(
        int $orderId,
        int $actorId,
        string $cancelledBy,
        string $reason,
        bool $policyAccepted = false
    ): array {
        $reason = trim($reason);
        $cancelledBy = strtoupper(trim($cancelledBy));

        if (! in_array($cancelledBy, ['BUYER', 'SELLER'], true)) {
            throw new InvalidArgumentException('Bên yêu cầu hủy không hợp lệ.');
        }

        if ($reason === '' || mb_strlen($reason) > 400) {
            throw new InvalidArgumentException('Lý do hủy phải từ 1 đến 400 ký tự.');
        }

        $actor = $this->db->table('users')
            ->where('id', $actorId)
            ->where('is_active', 1)
            ->get()
            ->getRowArray();

        if (
            ! $actor
            || ! in_array($actor['role'], ['SUPER_ADMIN', 'FARM_ADMIN'], true)
        ) {
            throw new InvalidArgumentException('Không có quyền hủy đơn.');
        }

        $this->db->transBegin();

        try {
            $order = $this->db->query(
                'SELECT * FROM orders WHERE id = ? FOR UPDATE',
                [$orderId]
            )->getRowArray();

            if (! $order) {
                throw new InvalidArgumentException('Không tìm thấy đơn hàng.');
            }

            $this->assertScope($order, $actor);

            $existing = $this->db->table('cancellations')
                ->where('order_id', $orderId)
                ->get()
                ->getRowArray();

            if ($existing) {
                if ($order['status'] !== 'CANCELLED') {
                    throw new RuntimeException('Dữ liệu hủy đơn không nhất quán.');
                }

                $result = $this->result($existing, true);

                if (! $this->db->transCommit()) {
                    throw new RuntimeException('Không thể hoàn tất giao dịch.');
                }

                return $result;
            }

            if (! in_array($order['status'], self::CANCELLABLE_STATUSES, true)) {
                throw new InvalidArgumentException(
                    'Trạng thái hiện tại không cho phép hủy đơn.'
                );
            }

            if (
                $order['status'] === 'HANDED_OVER'
                && empty($order['handed_over_at'])
            ) {
                throw new RuntimeException(
                    'Đơn thiếu thời điểm bàn giao. Cần đối soát trước khi hủy.'
                );
            }

            $beforeHandover = empty($order['handed_over_at']);

            $rule = $this->resolveRule(
                $cancelledBy,
                $beforeHandover
            );

            if ($rule === self::CANCEL02 && ! $policyAccepted) {
                throw new InvalidArgumentException(
                    'Cần xác nhận khách đã chấp thuận điều kiện khấu trừ cọc.'
                );
            }

            // Chỉ sử dụng khoản thu đã được xác minh.
            $money = $this->db->query(
                "SELECT
                    COALESCE(SUM(
                        CASE
                            WHEN status = 'VERIFIED'
                            AND payment_kind = 'DEPOSIT'
                            THEN amount
                            ELSE 0
                        END
                    ), 0) AS verified_deposit,

                    COALESCE(SUM(
                        CASE
                            WHEN status = 'VERIFIED'
                            AND payment_kind = 'BALANCE'
                            THEN amount
                            ELSE 0
                        END
                    ), 0) AS verified_balance,

                    SUM(
                        CASE WHEN status = 'PENDING'
                        THEN 1 ELSE 0 END
                    ) AS pending_count
                 FROM payments
                 WHERE order_id = ?",
                [$orderId]
            )->getRowArray();

            if ((int) $money['pending_count'] > 0) {
                throw new InvalidArgumentException(
                    'Đơn còn khoản thu chờ xác minh. Vui lòng đối soát trước khi hủy.'
                );
            }

            if ((float) $money['verified_balance'] > 0) {
                throw new InvalidArgumentException(
                    'Đơn đã thu tiền ngoài cọc. Cần đối soát riêng trước khi hủy.'
                );
            }

            $verifiedDeposit = (string) $money['verified_deposit'];

            $forfeited = $rule === self::CANCEL02
                ? $verifiedDeposit
                : '0.00';

            $refundAmount = $rule === self::CANCEL02
                ? '0.00'
                : $verifiedDeposit;

            $auditReason = '[' . $rule . '] ' . $reason;

            if ($rule === self::CANCEL02) {
                $auditReason .= ' | Đã xác nhận điều kiện khấu trừ.';
            }

            $this->db->table('cancellations')->insert([
                'order_id'          => $orderId,
                'cancelled_by'      => $cancelledBy,
                'performed_by'      => $actorId,
                'reason'            => $auditReason,
                'cancelled_at'      => date('Y-m-d H:i:s'),
                'before_handover'   => $beforeHandover ? 1 : 0,
                'deposit_forfeited' => $forfeited,
            ]);

            $cancellationId = (int) $this->db->insertID();

            $update = ['status' => 'CANCELLED'];

            // Tạo yêu cầu hoàn tiền, chưa xác nhận đã hoàn tiền.
            if ((float) $refundAmount > 0) {
                $this->db->table('refunds')->insert([
                    'cancellation_id' => $cancellationId,
                    'amount'          => $refundAmount,
                    'status'          => 'PENDING',
                ]);

                $update['payment_status'] = 'REFUND_PENDING';
            }

            $this->db->table('orders')
                ->where('id', $orderId)
                ->update($update);

            if (
                $this->db->transStatus() === false
                || $this->db->transCommit() === false
            ) {
                throw new RuntimeException('Không thể lưu kết quả hủy đơn.');
            }

            $cancellation = $this->db->table('cancellations')
                ->where('id', $cancellationId)
                ->get()
                ->getRowArray();

            return $this->result($cancellation, false);

        } catch (Throwable $e) {
            $this->db->transRollback();

            throw $e;
        }
    }

    private function resolveRule(
        string $cancelledBy,
        bool $beforeHandover
    ): string {
        if ($cancelledBy === 'SELLER') {
            return self::CANCEL03;
        }

        return $beforeHandover
            ? self::CANCEL01
            : self::CANCEL02;
    }

    private function assertScope(array $order, array $actor): void
    {
        if ($actor['role'] === 'SUPER_ADMIN') {
            return;
        }

        $farms = $this->db->table('order_allocations oa')
            ->distinct()
            ->select('oa.farm_id')
            ->join('order_items oi', 'oi.id = oa.order_item_id')
            ->where('oi.order_id', $order['id'])
            ->where('oa.is_current', 1)
            ->get()
            ->getResultArray();

        if (
            $order['allocation_type'] !== 'SINGLE'
            || count($farms) !== 1
            || (int) $farms[0]['farm_id'] !== (int) $actor['farm_id']
        ) {
            throw new InvalidArgumentException(
                'Admin trại chỉ được hủy đơn một trại thuộc phạm vi của mình.'
            );
        }
    }

    private function result(array $cancellation, bool $replayed): array
    {
        $refund = $this->db->table('refunds')
            ->where('cancellation_id', $cancellation['id'])
            ->get()
            ->getRowArray();

        return [
            'cancelled'       => true,
            'rule'            => $this->resolveRule(
                $cancellation['cancelled_by'],
                (bool) $cancellation['before_handover']
            ),
            'cancellation'    => $cancellation,
            'refund'          => $refund,
            'refund_amount'   => $refund['amount'] ?? '0.00',
            'forfeited'       => $cancellation['deposit_forfeited'],
            'replayed'        => $replayed,
        ];
    }
}
