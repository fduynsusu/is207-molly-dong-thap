<?php

namespace Tests\Feature;

use App\Libraries\CartService;
use App\Models\CartModel;
use CodeIgniter\Session\Session;
use CodeIgniter\Test\CIUnitTestCase;
use InvalidArgumentException;
use DomainException;

final class CartServiceTest extends CIUnitTestCase
{
    private CartService $cart;
    private array $sessionData = [];
    private array $skus = [];
    private array $wholesalePrices = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->sessionData = [];

        // Du lieu SKU gia lap theo DemoSeeder
        $this->skus = [
            1 => [
                'id' => 1,
                'sku_code' => 'MOLLY-DEN-CON',
                'product_name' => 'Molly den',
                'sale_unit' => 'con',
                'unit_price' => '25000.00'
            ],
            2 => [
                'id' => 2,
                'sku_code' => 'MOLLY-DEN-CAP',
                'product_name' => 'Molly den',
                'sale_unit' => 'cap',
                'unit_price' => '45000.00'
            ]
        ];

        $this->wholesalePrices = [
            1 => '20000.00',
            2 => '36000.00'
        ];

        // Gia lap Session
        $session = $this->createMock(Session::class);

        $session->method('get')
            ->willReturnCallback(function ($key) {
                return $this->sessionData[$key] ?? null;
            });

        $session->method('set')
            ->willReturnCallback(function ($key, $value) {
                $this->sessionData[$key] = $value;
            });

        $session->method('remove')
            ->willReturnCallback(function ($key) {
                unset($this->sessionData[$key]);
            });

        // Gia lap CartModel
        $model = $this->createMock(CartModel::class);

        $model->method('findActiveSku')
            ->willReturnCallback(function ($id) {
                return $this->skus[$id] ?? null;
            });

        $model->method('findWholesalePrice')
            ->willReturnCallback(function ($id) {
                return $this->wholesalePrices[$id] ?? null;
            });

        $this->cart = new CartService($session, $model);
    }

    // 1. Kiem tra gio hang rong
    public function testEmptyCart(): void
    {
        $this->assertSame([], $this->cart->getCart());
        $this->assertSame(0, $this->cart->count());
        $this->assertFalse(
            $this->cart->getSummary()['can_checkout']
        );
    }

    // 2. Them, sua va xoa san pham
    public function testCartOperations(): void
    {
        $this->cart->add(1, 3);
        $this->cart->add(1, 2);
        $this->cart->add(2, 1);

        $this->assertSame(
            [1 => 5, 2 => 1],
            $this->cart->getCart()
        );

        $this->assertSame(6, $this->cart->count());

        $this->cart->update(1, 2);

        $this->assertSame(
            [1 => 2, 2 => 1],
            $this->cart->getCart()
        );

        $this->cart->remove(2);

        $this->assertSame(
            [1 => 2],
            $this->cart->getCart()
        );

        $this->cart->clear();

        $this->assertSame([], $this->cart->getCart());
    }

    // 3. Kiem tra tong tien B2C
    public function testRetailPricing(): void
    {
        $this->cart->add(1, 40);
        $summary = $this->cart->getSummary();

        $this->assertSame(
            1000000,
            $summary['pricing']['subtotal']
        );

        $this->assertSame(
            100000,
            $summary['pricing']['discount_amount']
        );

        $this->assertSame(
            900000,
            $summary['pricing']['goods_total']
        );

        $this->assertTrue($summary['can_checkout']);
    }

    // 4. Kiem tra gia B2B
    public function testWholesalePricing(): void
    {
        $this->cart->add(1, 100);
        $summary = $this->cart->getSummary(true);

        $this->assertSame(
            2000000,
            $summary['pricing']['subtotal']
        );

        $this->assertSame(
            0,
            $summary['pricing']['discount_amount']
        );
    }

    // 5. Tu choi so luong khong hop le
    public function testInvalidQuantity(): void
    {
        $this->expectException(
            InvalidArgumentException::class
        );

        $this->cart->add(1, 0);
    }

    // 6. Tu choi SKU khong ton tai
    public function testInvalidSku(): void
    {
        $this->expectException(
            InvalidArgumentException::class
        );

        $this->cart->add(999, 1);
    }

    // 7. Kiem tra khi gia san pham thay doi
    public function testPriceChanged(): void
    {
        $this->cart->add(1, 2);

        $this->skus[1]['unit_price'] = '30000.00';

        $summary = $this->cart->getSummary();

        $this->assertSame(
            60000,
            $summary['pricing']['subtotal']
        );
    }

    // 8. Kiem tra SKU ngung ban
    public function testUnavailableSku(): void
    {
        $this->cart->add(1, 2);

        unset($this->skus[1]);

        $summary = $this->cart->getSummary();

        $this->assertSame(
            [1],
            $summary['unavailable_sku_ids']
        );

        $this->assertFalse($summary['can_checkout']);
    }

    // 9. Kiem tra SKU chua co gia si
    public function testMissingWholesalePrice(): void
    {
        $this->cart->add(1, 2);

        unset($this->wholesalePrices[1]);

        $this->expectException(DomainException::class);

        $this->cart->getSummary(true);
    }
}