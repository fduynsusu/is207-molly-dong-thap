<?php

namespace Tests\Feature;

use App\Libraries\PricingService;
use CodeIgniter\Test\CIUnitTestCase;
use InvalidArgumentException;

final class PricingServiceTest extends CIUnitTestCase
{
    // Kiểm tra các ngưỡng giảm giá
    public function testDiscountThresholds(): void
    {
        $pricing = new PricingService();

        $this->assertSame(0.0, $pricing->getDiscountRate(999999));
        $this->assertSame(0.10, $pricing->getDiscountRate(1000000));
        $this->assertSame(0.10, $pricing->getDiscountRate(4999999));
        $this->assertSame(0.25, $pricing->getDiscountRate(5000000));
    }

    // Kiểm tra tính giá B2C
    public function testB2cPricing(): void
    {
        $pricing = new PricingService();
        $result = $pricing->calculate(2000000);

        $this->assertSame(2000000, $result['subtotal']);
        $this->assertSame(0.10, $result['discount_rate']);
        $this->assertSame(200000, $result['discount_amount']);
        $this->assertSame(1800000, $result['goods_total']);
        $this->assertSame(540000, $result['deposit_amount']);
    }

    // Kiểm tra giá sỉ không cộng ưu đãi B2C
    public function testB2bPricing(): void
    {
        $pricing = new PricingService();
        $result = $pricing->calculate(5000000, true);

        $this->assertSame(0.0, $result['discount_rate']);
        $this->assertSame(0, $result['discount_amount']);
        $this->assertSame(5000000, $result['goods_total']);
        $this->assertSame(1500000, $result['deposit_amount']);
    }

    // Kiểm tra quy tắc làm tròn
    public function testRounding(): void
    {
        $pricing = new PricingService();

        $this->assertSame(100000, $pricing->roundMoney(100499));
        $this->assertSame(101000, $pricing->roundMoney(100500));

        $result = $pricing->calculate(1005000);

        $this->assertSame(101000, $result['discount_amount']);
        $this->assertSame(904000, $result['goods_total']);
        $this->assertSame(271000, $result['deposit_amount']);
    }

    // Từ chối tiền hàng âm
    public function testInvalidSubtotal(): void
    {
        $pricing = new PricingService();

        $this->expectException(InvalidArgumentException::class);

        $pricing->calculate(-1000);
    }
}
