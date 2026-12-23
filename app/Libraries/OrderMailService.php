<?php

namespace App\Libraries;

use Config\Services;
use Throwable;

class OrderMailService
{
    // Gửi email xác nhận đơn hàng
    public function sendConfirmation(
        string $recipient,
        string $orderCode,
        string $secret
    ): bool {
        $subject = '[AquaFish] Xác nhận đơn hàng ' . $orderCode;

        $message = "Đơn hàng của bạn đã được ghi nhận.\n\n"
            . "Mã đơn hàng: {$orderCode}\n"
            . "Mã tra cứu: {$secret}\n"
            . "Mã tra cứu có hiệu lực trong 72 giờ.\n\n"
            . "Vui lòng không chia sẻ mã tra cứu cho người khác.";

        return $this->send($recipient, $subject, $message);
    }

    // Gửi mã tra cứu mới
    public function sendNewAccessToken(
        string $recipient,
        string $orderCode,
        string $secret
    ): bool {
        $subject = '[AquaFish] Mã tra cứu mới - ' . $orderCode;

        $message = "Mã tra cứu đơn hàng của bạn đã được cấp lại.\n\n"
            . "Mã đơn hàng: {$orderCode}\n"
            . "Mã tra cứu mới: {$secret}\n"
            . "Mã mới có hiệu lực trong 72 giờ.\n"
            . "Mã tra cứu cũ không còn hiệu lực.\n\n"
            . "Vui lòng không chia sẻ mã tra cứu cho người khác.";

        return $this->send($recipient, $subject, $message);
    }

    // Gửi email bằng cấu hình SMTP hiện có
    private function send(
        string $recipient,
        string $subject,
        string $message
    ): bool {
        try {
            $config = config('Email');

            if (
                $config->protocol !== 'smtp'
                || $config->SMTPHost === ''
                || $config->fromEmail === ''
            ) {
                log_message('warning', 'Order SMTP is not configured.');
                return false;
            }

            $email = Services::email(null, false);

            $email->setFrom(
                $config->fromEmail,
                $config->fromName
            );

            $email->setTo($recipient);
            $email->setSubject($subject);
            $email->setMailType('text');
            $email->setMessage($message);

            if (!$email->send()) {
                log_message('warning', 'Order email sending failed.');
                return false;
            }

            return true;

        } catch (Throwable $exception) {
            log_message('error', 'Order email service failed.');
            return false;
        }
    }
}
