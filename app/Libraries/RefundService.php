<?php

namespace App\Libraries;

use CodeIgniter\Database\BaseConnection;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

class RefundService
{
    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? db_connect();
    }

    public function recordResult(
        int $refundId,
        int $actorId,
        string $decision,
        ?string $referenceCode = null
    ): array {
        $decision = strtoupper(trim($decision));
        $referenceCode = trim($referenceCode ?? '');

        if (! in_array($decision, ['COMPLETED', 'FAILED'], true)) {
            throw new InvalidArgumentException(
                'Kết quả hoàn tiền không hợp lệ.'
            );
        }

        if ($decision === 'COMPLETED' && $referenceCode === '') {
            throw new InvalidArgumentException(
                'Cần nhập mã giao dịch hoàn tiền.'
            );
        }

        if (mb_strlen($referenceCode) > 120) {
            throw new InvalidArgumentException(
                'Mã giao dịch tối đa 120 ký tự.'
            );
        }

        $actor = $this->db->table('users')
            ->where('id', $actorId)
            ->where('is_active', 1)
            ->get()
            ->getRowArray();

        if (! $actor || $actor['role'] !== 'SUPER_ADMIN') {
            throw new InvalidArgumentException(
                'Chỉ Admin tổng được xác nhận kết quả hoàn tiền.'
            );
        }

        $target = $this->db->table('refunds r')
            ->select('c.order_id')
            ->join('cancellations c', 'c.id = r.cancellation_id')
            ->where('r.id', $refundId)
            ->get()
            ->getRowArray();

        if (! $target) {
            throw new InvalidArgumentException(
                'Không tìm thấy yêu cầu hoàn tiền.'
            );
        }

        $this->db->transBegin();

        try {
            $order = $this->db->query(
                'SELECT * FROM orders WHERE id = ? FOR UPDATE',
                [$target['order_id']]
            )->getRowArray();

            $refund = $this->db->query(
                'SELECT * FROM refunds WHERE id = ? FOR UPDATE',
                [$refundId]
            )->getRowArray();

            if (! $order || ! $refund) {
                throw new RuntimeException(
                    'Dữ liệu hoàn tiền không tồn tại.'
                );
            }

            if ($order['status'] !== 'CANCELLED') {
                throw new InvalidArgumentException(
                    'Chỉ ghi nhận hoàn tiền cho đơn đã hủy.'
                );
            }

            if ((float) $refund['amount'] <= 0) {
                throw new InvalidArgumentException(
                    'Số tiền hoàn không hợp lệ.'
                );
            }

            // Đã hoàn thành thì không được hoàn lần hai.
            if ($refund['status'] === 'COMPLETED') {
                if (
                    $decision !== 'COMPLETED'
                    || $refund['reference_code'] !== $referenceCode
                ) {
                    throw new InvalidArgumentException(
                        'Khoản hoàn đã hoàn thành, không được thay đổi.'
                    );
                }

                if (! $this->db->transCommit()) {
                    throw new RuntimeException(
                        'Không thể hoàn tất giao dịch.'
                    );
                }

                return [
                    'refund'   => $refund,
                    'replayed' => true,
                ];
            }

            if (! in_array(
                $refund['status'],
                ['PENDING', 'FAILED'],
                true
            )) {
                throw new InvalidArgumentException(
                    'Trạng thái khoản hoàn không hợp lệ.'
                );
            }

            // Kiểm tra lại số cọc thực nhận và khoản khấu trừ.
            $money = $this->db->query(
                "SELECT COALESCE(SUM(
                    CASE
                        WHEN p.status = 'VERIFIED'
                        AND p.payment_kind = 'DEPOSIT'
                        THEN p.amount
                        ELSE 0
                    END
                ), 0) - c.deposit_forfeited AS refundable
                FROM cancellations c
                LEFT JOIN payments p ON p.order_id = c.order_id
                WHERE c.id = ?
                GROUP BY c.id, c.deposit_forfeited",
                [$refund['cancellation_id']]
            )->getRowArray();

            if (
                ! $money
                || round((float) $money['refundable'] * 100)
                    !== round((float) $refund['amount'] * 100)
            ) {
                throw new RuntimeException(
                    'Số tiền hoàn không khớp dữ liệu cọc thực nhận.'
                );
            }

            if (
                $refund['status'] === $decision
                && ($refund['reference_code'] ?? '') === $referenceCode
            ) {
                if (! $this->db->transCommit()) {
                    throw new RuntimeException(
                        'Không thể hoàn tất giao dịch.'
                    );
                }

                return [
                    'refund'   => $refund,
                    'replayed' => true,
                ];
            }

            $this->db->table('refunds')
                ->where('id', $refundId)
                ->update([
                    'status'         => $decision,
                    'reference_code' => $referenceCode !== ''
                        ? $referenceCode
                        : null,
                    'processed_by'   => $actorId,
                    'processed_at'   => date('Y-m-d H:i:s'),
                ]);

            $this->db->table('orders')
                ->where('id', $order['id'])
                ->update([
                    'payment_status' => $decision === 'COMPLETED'
                        ? 'REFUNDED'
                        : 'REFUND_PENDING',
                ]);

            if (
                $this->db->transStatus() === false
                || $this->db->transCommit() === false
            ) {
                throw new RuntimeException(
                    'Không thể lưu kết quả hoàn tiền.'
                );
            }

            log_message(
                'info',
                'CODE-18 refund={id} admin={admin} status={status}',
                [
                    'id'     => $refundId,
                    'admin'  => $actorId,
                    'status' => $decision,
                ]
            );

            return [
                'refund' => $this->db->table('refunds')
                    ->where('id', $refundId)
                    ->get()
                    ->getRowArray(),

                'replayed' => false,
            ];

        } catch (Throwable $e) {
            $this->db->transRollback();

            throw $e;
        }
    }
}