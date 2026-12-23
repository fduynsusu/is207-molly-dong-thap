<?php

namespace App\Libraries;

use RuntimeException;

/**
 * Lỗi nghiệp vụ của CODE-13 (phí giao, cọc, khoản thu). Thông điệp hiển thị được cho người dùng.
 */
class PaymentException extends RuntimeException
{
    /**
     * @param array<string, string> $fieldErrors tên trường => thông báo
     */
    public function __construct(string $message, private readonly array $fieldErrors = [])
    {
        parent::__construct($message);
    }

    /**
     * @return array<string, string>
     */
    public function getFieldErrors(): array
    {
        return $this->fieldErrors;
    }
}
