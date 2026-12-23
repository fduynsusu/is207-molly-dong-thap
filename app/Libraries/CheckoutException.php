<?php

namespace App\Libraries;

use RuntimeException;

/**
 * Lỗi nghiệp vụ khi đặt hàng: thông báo hiển thị được cho khách,
 * kèm lỗi theo từng trường của form (nếu có).
 */
class CheckoutException extends RuntimeException
{
    /**
     * @param array<string, string> $fieldErrors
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
