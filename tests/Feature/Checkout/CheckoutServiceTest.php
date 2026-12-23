<?php

namespace Tests\Feature\Checkout;

use App\Libraries\B2bService;
use App\Libraries\CheckoutException;
use App\Libraries\CheckoutService;
use App\Models\B2bProfileModel;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\MigrationRunner;
use CodeIgniter\Test\CIUnitTestCase;
use Config\Database;

/**
 * CODE-11 · Tiêu chí nghiệm thu (PCCV) trên db-test:
 * lưu đơn B2C/B2B, cọc 30% sau giảm làm tròn nghìn, gửi lặp cùng khóa chỉ một đơn,
 * đặt xong không giữ/trừ tồn, giá do máy chủ tính, hồ sơ B2B sai quyền bị từ chối.
 */
final class CheckoutServiceTest extends CIUnitTestCase
{
    // DemoSeeder: SKU 1 MOLLY-DEN-CON 25.000 (sỉ 20.000), SKU 2 MOLLY-DEN-CAP 45.000 (sỉ 36.000),
    // SKU 3 GUPPY-FR-CAP 120.000 (sỉ 95.000).
    private const BUYER = [
        'recipient_name'   => 'Khách hàng demo',
        'recipient_phone'  => '0900 000 001',
        'buyer_email'      => 'Khach.Demo@Example.com',
        'shipping_address' => '12 Nguyễn Huệ',
        'ward'             => 'Phường Bến Nghé',
        'province'         => 'TP. Hồ Chí Minh',
        'payment_method'   => 'COD',
    ];

    private BaseConnection $testDb;
    private MigrationRunner $runner;
    private CheckoutService $checkout;

    protected function setUp(): void
    {
        parent::setUp();

        $this->testDb     = Database::connect('tests');
        $this->runner = service('migrations', null, $this->testDb, false);
        $this->runner->setNamespace('App')->setGroup('tests');
        $this->runner->latest();

        Database::seeder('tests')->call('DemoSeeder');
        Database::seeder('tests')->call('AuthDemoSeeder');

        $this->checkout = new CheckoutService($this->testDb);
    }

    protected function tearDown(): void
    {
        $this->runner->regress(0);
        Database::forge('tests')->dropTable('migrations', true);

        parent::tearDown();
    }

    public function testGuestB2cOrderIsSavedWithSnapshotDepositAndDeadline(): void
    {
        $stockBefore = $this->stockSnapshot();

        $result = $this->checkout->placeOrder([1 => 2, 3 => 1], self::BUYER, CheckoutService::newIdempotencyKey());
        $order  = $result['order'];

        $this->assertFalse($result['replayed']);
        $this->assertMatchesRegularExpression('/^AQ\d{6}-[A-Z2-9]{6}$/', $order['order_code']);
        $this->assertSame('B2C', $order['order_type']);
        $this->assertNull($order['customer_id']);
        $this->assertNull($order['b2b_profile_id']);
        $this->assertSame('khach.demo@example.com', $order['buyer_email']);
        $this->assertSame('0900000001', $order['recipient_phone']);
        $this->assertSame('12 Nguyễn Huệ, Phường Bến Nghé, TP. Hồ Chí Minh', $order['shipping_address']);
        $this->assertSame('COD', $order['selected_payment_method']);

        // 2 × 25.000 + 1 × 120.000 = 170.000 < 1 triệu → 0%; cọc 51.000.
        $this->assertSame(170000.0, (float) $order['subtotal']);
        $this->assertSame(0.0, (float) $order['discount_rate']);
        $this->assertSame(170000.0, (float) $order['goods_total']);
        $this->assertSame(51000.0, (float) $order['deposit_amount']);
        $this->assertSame(0.0, (float) $order['shipping_fee']);

        // Trạng thái theo đề xuất #15: chưa có phương án nguồn (CODE-12 nối sau).
        $this->assertSame('NEEDS_COORDINATION', $order['status']);
        $this->assertSame('UNPAID', $order['payment_status']);
        $this->assertSame('ESTIMATED', $order['shipping_fee_status']);
        $this->assertNull($order['allocation_type']);
        $this->assertNull($order['stock_deducted_at']);

        // Hạn cọc gốc 24h, mã tra cứu 72h, chỉ lưu hash.
        $created = strtotime($order['created_at']);
        $this->assertSame(24 * 3600, strtotime($order['deposit_deadline']) - $created);
        $this->assertSame(72 * 3600, strtotime($order['access_token_expires_at']) - $created);
        $this->assertMatchesRegularExpression('/^[A-Z2-9]{10}$/', $result['access_code']);
        $this->assertSame(hash('sha256', $result['access_code']), $order['access_token_hash']);

        // Snapshot từng dòng.
        $this->assertCount(2, $result['items']);
        $this->assertSame(
            ['MOLLY-DEN-CON', 'Molly đen', 'con', 'A', 2, 25000.0, 50000.0],
            $this->lineSummary($result['items'][0])
        );
        $this->assertSame('GUPPY-FR-CAP', $result['items'][1]['sku_code_snapshot']);

        // Đặt xong chưa giữ/trừ tồn, chưa có phân bổ hay biến động kho.
        $this->assertSame($stockBefore, $this->stockSnapshot());
        $this->assertSame(0, $this->testDb->table('order_allocations')->countAllResults());
        $this->assertSame(0, $this->testDb->table('stock_movements')->countAllResults());
    }

    /**
     * @return iterable<string, array{array<int, int>, float, float, float, float}>
     */
    public static function discountCases(): iterable
    {
        //                                  dòng hàng      tiền hàng   tỷ lệ  tiền giảm  cọc
        yield 'dưới 1 triệu, cọc làm tròn lên' => [[1 => 39], 975000.0, 0.0, 0.0, 293000.0];
        yield 'đúng 1 triệu → 10%'             => [[1 => 40], 1000000.0, 0.10, 100000.0, 270000.0];
        yield 'dưới 5 triệu → 10%'             => [[3 => 41], 4920000.0, 0.10, 492000.0, 1328000.0];
        yield 'đúng 5 triệu → 25%'             => [[1 => 200], 5000000.0, 0.25, 1250000.0, 1125000.0];
        yield 'cọc 40.500 → 41.000'            => [[2 => 3], 135000.0, 0.0, 0.0, 41000.0];
    }

    /**
     * @dataProvider discountCases
     *
     * @param array<int, int> $lines
     */
    public function testB2cDiscountThresholdsAndThousandRounding(
        array $lines,
        float $subtotal,
        float $rate,
        float $discount,
        float $deposit
    ): void {
        $order = $this->checkout->placeOrder($lines, self::BUYER, CheckoutService::newIdempotencyKey())['order'];

        $this->assertSame($subtotal, (float) $order['subtotal']);
        $this->assertSame($rate, (float) $order['discount_rate']);
        $this->assertSame($discount, (float) $order['discount_amount']);
        $this->assertSame($subtotal - $discount, (float) $order['goods_total']);
        $this->assertSame($deposit, (float) $order['deposit_amount']);
    }

    public function testResubmittingSameKeyReturnsTheSameSingleOrder(): void
    {
        $key = CheckoutService::newIdempotencyKey();

        $first  = $this->checkout->placeOrder([1 => 2], self::BUYER, $key);
        $second = $this->checkout->placeOrder([1 => 5, 2 => 1], self::BUYER, $key);

        $this->assertTrue($second['replayed']);
        $this->assertNull($second['access_code'], 'Gửi lặp không cấp mã bí mật mới.');
        $this->assertSame($first['order']['order_code'], $second['order']['order_code']);
        $this->assertSame(1, $this->testDb->table('orders')->countAllResults());
        $this->assertSame(1, $this->testDb->table('order_items')->countAllResults());
    }

    public function testOrderAlwaysCarriesAnIdempotencyKey(): void
    {
        foreach (['', 'abc', str_repeat('x', 36)] as $badKey) {
            try {
                $this->checkout->placeOrder([1 => 1], self::BUYER, $badKey);
                $this->fail('Khóa không hợp lệ phải bị từ chối: ' . $badKey);
            } catch (CheckoutException) {
                // Đúng: không cho tạo đơn thiếu khóa (L3).
            }
        }

        $this->assertSame(0, $this->testDb->table('orders')->countAllResults());
    }

    public function testSnapshotPriceDoesNotChangeWhenCatalogPriceChanges(): void
    {
        $result = $this->checkout->placeOrder([1 => 2], self::BUYER, CheckoutService::newIdempotencyKey());

        $this->testDb->table('skus')->where('id', 1)->update(['unit_price' => '99000.00']);

        $item = $this->testDb->table('order_items')->where('order_id', $result['order']['id'])->get()->getRowArray();
        $this->assertSame(25000.0, (float) $item['unit_price']);
        $this->assertSame(50000.0, (float) $item['line_total']);
    }

    public function testOptionalNoteIsKeptWithShippingAddress(): void
    {
        $order = $this->checkout->placeOrder([1 => 1], ['note' => '  Gọi trước 30 phút  '] + self::BUYER, CheckoutService::newIdempotencyKey())['order'];

        $this->assertSame('12 Nguyễn Huệ, Phường Bến Nghé, TP. Hồ Chí Minh · Ghi chú: Gọi trước 30 phút', $order['shipping_address']);

        $this->expectException(CheckoutException::class);
        $this->checkout->placeOrder([1 => 1], ['note' => str_repeat('a', 201)] + self::BUYER, CheckoutService::newIdempotencyKey());
    }

    public function testInactiveSkuOrEmptyCartIsRejected(): void
    {
        $this->testDb->table('skus')->where('id', 2)->update(['is_active' => 0]);

        foreach ([[1 => 1, 2 => 1], [], [1 => 0], [1 => 1000]] as $lines) {
            try {
                $this->checkout->placeOrder($lines, self::BUYER, CheckoutService::newIdempotencyKey());
                $this->fail('Giỏ không hợp lệ phải bị từ chối.');
            } catch (CheckoutException) {
            }
        }

        $this->assertSame(0, $this->testDb->table('orders')->countAllResults());
    }

    public function testInvalidBuyerInfoReturnsFieldErrors(): void
    {
        try {
            $this->checkout->placeOrder([1 => 1], [
                'recipient_name'  => '  ',
                'recipient_phone' => '12345',
                'buyer_email'     => 'khong-phai-email',
                'payment_method'  => 'CASH',
            ], CheckoutService::newIdempotencyKey());
            $this->fail('Thông tin sai phải bị từ chối.');
        } catch (CheckoutException $e) {
            $this->assertSame(
                ['recipient_name', 'recipient_phone', 'buyer_email', 'shipping_address', 'ward', 'province', 'payment_method'],
                array_keys($e->getFieldErrors())
            );
        }

        $this->assertSame(0, $this->testDb->table('orders')->countAllResults());
    }

    public function testApprovedCustomerB2bOrderUsesWholesaleWithoutB2cDiscount(): void
    {
        $customer  = $this->user('customer1@aquafish.local');
        $profileId = $this->b2bProfile((int) $customer['id'], 'customer1@aquafish.local', B2bProfileModel::STATUS_APPROVED);

        // 60 × 20.000 = 1.200.000 ≥ 1 triệu nhưng đơn B2B không cộng ưu đãi B2C.
        $result = $this->checkout->placeOrder([1 => 60], self::BUYER, CheckoutService::newIdempotencyKey(), [
            'customer_id'    => (int) $customer['id'],
            'b2b_profile_id' => $profileId,
        ]);
        $order = $result['order'];

        $this->assertSame('B2B', $order['order_type']);
        $this->assertSame($profileId, (int) $order['b2b_profile_id']);
        $this->assertSame((int) $customer['id'], (int) $order['customer_id']);
        $this->assertSame(1200000.0, (float) $order['subtotal']);
        $this->assertSame(0.0, (float) $order['discount_rate']);
        $this->assertSame(1200000.0, (float) $order['goods_total']);
        $this->assertSame(360000.0, (float) $order['deposit_amount']);
        $this->assertSame(20000.0, (float) $result['items'][0]['unit_price']);
    }

    public function testVerifiedGuestB2bProfileGetsWholesale(): void
    {
        $profileId = $this->b2bProfile(null, 'shop@example.test', B2bProfileModel::STATUS_APPROVED);

        $order = $this->checkout->placeOrder([3 => 2], self::BUYER, CheckoutService::newIdempotencyKey(), [
            'b2b_profile_id'       => $profileId,
            'verified_guest_email' => 'SHOP@example.test',
        ])['order'];

        $this->assertSame('B2B', $order['order_type']);
        $this->assertSame(190000.0, (float) $order['subtotal']);
    }

    public function testB2bProfileWithoutPermissionIsRejectedNotDowngraded(): void
    {
        $customer1 = $this->user('customer1@aquafish.local');
        $customer2 = $this->user('customer2@aquafish.local');
        $approved  = $this->b2bProfile((int) $customer1['id'], 'customer1@aquafish.local', B2bProfileModel::STATUS_APPROVED);
        $pending   = $this->b2bProfile((int) $customer1['id'], 'customer1@aquafish.local', B2bProfileModel::STATUS_PENDING);
        $guest     = $this->b2bProfile(null, 'shop@example.test', B2bProfileModel::STATUS_APPROVED);

        $cases = [
            'hồ sơ của người khác'   => ['customer_id' => (int) $customer2['id'], 'b2b_profile_id' => $approved],
            'hồ sơ chưa duyệt'       => ['customer_id' => (int) $customer1['id'], 'b2b_profile_id' => $pending],
            'Guest chưa xác minh'    => ['b2b_profile_id' => $guest],
            'Guest sai email'        => ['b2b_profile_id' => $guest, 'verified_guest_email' => 'khac@example.test'],
            'Guest dùng hồ sơ Customer' => ['b2b_profile_id' => $approved, 'verified_guest_email' => 'customer1@aquafish.local'],
            'hồ sơ không tồn tại'    => ['b2b_profile_id' => 999999],
        ];

        foreach ($cases as $label => $context) {
            try {
                $this->checkout->placeOrder([1 => 1], self::BUYER, CheckoutService::newIdempotencyKey(), $context);
                $this->fail('Phải từ chối giá sỉ: ' . $label);
            } catch (CheckoutException $e) {
                $this->assertArrayHasKey('b2b_profile_id', $e->getFieldErrors(), $label);
            }
        }

        $this->assertSame(0, $this->testDb->table('orders')->countAllResults());
    }

    public function testB2bOrderFailsWhenSkuHasNoWholesalePrice(): void
    {
        $customer  = $this->user('customer1@aquafish.local');
        $profileId = $this->b2bProfile((int) $customer['id'], 'customer1@aquafish.local', B2bProfileModel::STATUS_APPROVED);
        $this->testDb->table('b2b_prices')->where('sku_id', 2)->delete();

        $this->expectException(CheckoutException::class);
        $this->checkout->placeOrder([2 => 1], self::BUYER, CheckoutService::newIdempotencyKey(), [
            'customer_id'    => (int) $customer['id'],
            'b2b_profile_id' => $profileId,
        ]);
    }

    /**
     * @param array<string, mixed> $item
     *
     * @return list<mixed>
     */
    private function lineSummary(array $item): array
    {
        return [
            $item['sku_code_snapshot'], $item['product_name_snapshot'], $item['sale_unit_snapshot'], $item['grade_snapshot'],
            (int) $item['quantity'], (float) $item['unit_price'], (float) $item['line_total'],
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function stockSnapshot(): array
    {
        return $this->testDb->table('farm_stocks')->orderBy('farm_id')->orderBy('sku_id')->get()->getResultArray();
    }

    /**
     * @return array<string, mixed>
     */
    private function user(string $email): array
    {
        $user = $this->testDb->table('users')->where('email', $email)->get()->getRowArray();
        $this->assertIsArray($user);

        return $user;
    }

    private function b2bProfile(?int $userId, string $email, string $status): int
    {
        $service = new B2bService($this->testDb);
        $id      = $service->submitProfile($userId, [
            'business_name'    => 'Cửa hàng mẫu',
            'tax_code'         => '0312345678',
            'business_type'    => 'PET_SHOP',
            'business_address' => 'Sa Đéc, Đồng Tháp',
            'contact_name'     => 'Người liên hệ',
            'email'            => $email,
            'phone'            => '0908333444',
        ], 'private/b2b/sample.pdf');

        if ($status !== B2bProfileModel::STATUS_PENDING) {
            $admin = $this->user('superadmin@aquafish.local');
            $service->reviewProfile($id, (int) $admin['id'], $status, 'Kiểm thử CODE-11');
        }

        return $id;
    }
}
