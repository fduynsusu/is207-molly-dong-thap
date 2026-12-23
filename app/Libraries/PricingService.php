<?php

declare(strict_types=1);

namespace App\Libraries;

use InvalidArgumentException;

class PricingService
{
    // Xác định tỷ lệ giảm giá B2C
    public function getDiscountRate(int $subtotal): float
    {
        if ($subtotal < 0) {
            throw new InvalidArgumentException('Tiền hàng không hợp lệ.');
        }

        if ($subtotal >= 5000000) {
            return 0.25;
        } elseif ($subtotal >= 1000000) {
            return 0.10;
        } else {
            return 0.0;
        }
    }

    // Làm tròn đến nghìn gần nhất
    public function roundMoney(float $amount): int
    {
        return (int) round($amount, -3, PHP_ROUND_HALF_UP);
    }

    // Tính giá chung cho giỏ hàng và checkout
    public function calculate(
        int $subtotal,
        bool $verifiedB2b = false
    ): array {
        if ($subtotal < 0) {
            throw new InvalidArgumentException('Tiền hàng không hợp lệ.');
        }

        // Giá sỉ đã xác minh không áp dụng giảm giá B2C
        if ($verifiedB2b) {
            $discountRate = 0.0;
        } else {
            $discountRate = $this->getDiscountRate($subtotal);
        }

        // Tính tiền giảm giá
        $discountAmount = $this->roundMoney(
            $subtotal * $discountRate
        );

        // Tính tiền hàng sau giảm
        $goodsTotal = $subtotal - $discountAmount;

        // Tính tiền cọc 30%
        $depositAmount = $this->roundMoney(
            $goodsTotal * 0.30
        );

        return [
            'subtotal'        => $subtotal,
            'discount_rate'   => $discountRate,
            'discount_amount' => $discountAmount,
            'goods_total'     => $goodsTotal,
            'deposit_amount'  => $depositAmount
        ];
    }
}
