<?php

namespace App\Libraries;

use CodeIgniter\Database\BaseConnection;
use Config\Database;
use RuntimeException;
use Throwable;

final class OrderResendService
{
    private BaseConnection $db;
    private OrderAccessTokenService $tokens;
    private OrderRateLimitService $rateLimit;
    private OrderMailService $mail;

    public function __construct(
        ?BaseConnection $db = null,
        ?OrderAccessTokenService $tokens = null,
        ?OrderRateLimitService $rateLimit = null,
        ?OrderMailService $mail = null
    ) {
        $this->db = $db ?? Database::connect();
        $this->tokens = $tokens ?? new OrderAccessTokenService();
        $this->rateLimit = $rateLimit ?? new OrderRateLimitService();
        $this->mail = $mail ?? new OrderMailService();
    }

    // Yêu cầu cấp lại mã tra cứu
    public function resend(
        string $orderCode,
        string $email,
        string $ip
    ): void {
        $orderCode = strtoupper(trim($orderCode));
        $email = mb_strtolower(trim($email));

        // Kiểm tra giới hạn trước khi xác minh đơn hàng
        if (!$this->rateLimit->allowResend($ip, $orderCode)) {
            return;
        }

        if (
            $orderCode === ''
            || strlen($orderCode) > 32
            || !filter_var($email, FILTER_VALIDATE_EMAIL)
            || strlen($email) > 254
        ) {
            return;
        }

        $this->db->transBegin();

        try {
            // Khóa bản ghi để tránh cấp lại mã đồng thời
            $order = $this->db->query(
                'SELECT id, order_code, buyer_email
                 FROM orders
                 WHERE order_code = ?
                 AND customer_id IS NULL
                 FOR UPDATE',
                [$orderCode]
            )->getRowArray();

            // Không tiết lộ đơn hàng có tồn tại hay không
            if (
                $order === null
                || mb_strtolower($order['buyer_email']) !== $email
            ) {
                $this->db->transRollback();
                return;
            }

            // Sinh mã tra cứu mới
            $token = $this->tokens->generate();

            // Chỉ lưu hash và thời hạn
            $updated = $this->db->table('orders')
                ->where('id', $order['id'])
                ->update([
                    'access_token_hash' =>
                        $token['access_token_hash'],

                    'access_token_expires_at' =>
                        $token['access_token_expires_at'],
                ]);

            if (!$updated || !$this->db->transStatus()) {
                throw new RuntimeException(
                    'Cannot update order access token.'
                );
            }

            // Gửi mã mới đến email của đơn hàng
            $sent = $this->mail->sendNewAccessToken(
                $order['buyer_email'],
                $order['order_code'],
                $token['secret']
            );

            if (!$sent) {
                $this->db->transRollback();
                return;
            }

            if (!$this->db->transCommit()) {
                throw new RuntimeException(
                    'Cannot commit order access token.'
                );
            }

        } catch (Throwable $exception) {
            $this->db->transRollback();

            log_message(
                'error',
                'Order access token resend failed.'
            );
        }
    }
}
