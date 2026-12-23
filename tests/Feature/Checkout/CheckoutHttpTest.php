<?php

namespace Tests\Feature\Checkout;

use App\Controllers\Checkout;
use App\Libraries\AuthService;
use App\Libraries\CheckoutService;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\MigrationRunner;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;
use Config\Database;
use Config\Security;
use Config\Services;

/**
 * CODE-11 · Luồng HTTP của MH04: trang checkout, đặt hàng Ajax có CSRF,
 * bấm lặp chỉ một đơn, giá trình duyệt gửi lên bị bỏ qua, trang kết quả chỉ cho phiên vừa đặt.
 */
final class CheckoutHttpTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    private BaseConnection $testDb;
    private MigrationRunner $runner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->testDb = Database::connect('tests');
        $this->runner = service('migrations', null, $this->testDb, false);
        $this->runner->setNamespace('App')->setGroup('tests');
        $this->runner->latest();

        Database::seeder('tests')->call('DemoSeeder');
        Database::seeder('tests')->call('AuthDemoSeeder');
    }

    protected function tearDown(): void
    {
        unset($_COOKIE[config(Security::class)->cookieName]);
        Services::resetSingle('security');
        $this->runner->regress(0);
        Database::forge('tests')->dropTable('migrations', true);

        parent::tearDown();
    }

    public function testEmptyCartRedirectsBackToCart(): void
    {
        $this->get('/thanh-toan')->assertRedirectTo('/gio-hang');
    }

    public function testCheckoutPageShowsServerPricesAndIssuesKey(): void
    {
        $result = $this->withSession(['cart' => [1 => 2, 3 => 1]])->get('/thanh-toan');

        $result->assertOK();
        $result->assertSee('Hoàn tất yêu cầu đặt hàng');
        $result->assertSee('170.000 đ');            // tiền hàng
        $result->assertSee('51.000 đ');             // cọc 30%
        $result->assertSee('name="idempotency_key"');
        $result->assertSee('assets/js/checkout.js');

        $key = (string) session(Checkout::KEY_SESSION);
        $this->assertTrue(CheckoutService::isValidIdempotencyKey($key));
        $result->assertSee($key);
    }

    public function testAjaxOrderIsCreatedOnceAndBrowserPricesAreIgnored(): void
    {
        $key  = CheckoutService::newIdempotencyKey();
        $form = $this->validForm($key) + [
            // Giá giả từ trình duyệt: máy chủ không đọc các trường này.
            'unit_price' => '1', 'subtotal' => '1', 'deposit_amount' => '0', 'discount_rate' => '0.9',
        ];

        $session = ['cart' => [1 => 2], Checkout::KEY_SESSION => $key];

        $first = $this->withSession($session)->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->post('/thanh-toan', $this->withCsrf($form));
        $first->assertOK();
        $json = json_decode($first->getJSON(), true);
        $this->assertTrue($json['success']);

        $order = $this->testDb->table('orders')->get()->getRowArray();
        $this->assertSame($order['order_code'], $json['order_code']);
        $this->assertStringEndsWith('/dat-hang/thanh-cong/' . $order['order_code'], $json['redirect']);
        $this->assertSame(50000.0, (float) $order['subtotal']);
        $this->assertSame(15000.0, (float) $order['deposit_amount']);
        $this->assertNull(session('cart'), 'Giỏ được dọn sau khi đặt.');
        $this->assertNull(session(Checkout::KEY_SESSION), 'Khóa cũ bị thu hồi, lần render sau cấp khóa mới.');

        // Bấm lặp (cùng khóa) khi giỏ đã có hàng mới: vẫn một đơn, giỏ mới không bị xóa.
        $second = $this->withSession(['cart' => [2 => 1]])->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->post('/thanh-toan', $this->withCsrf($form));
        $second->assertOK();
        $this->assertSame($order['order_code'], json_decode($second->getJSON(), true)['order_code']);
        $this->assertSame(1, $this->testDb->table('orders')->countAllResults());
        $this->assertSame([2 => 1], session('cart'));
    }

    public function testValidationErrorsReturn422WithFieldErrors(): void
    {
        $form = ['recipient_phone' => 'abc'] + $this->validForm(CheckoutService::newIdempotencyKey());

        $result = $this->withSession(['cart' => [1 => 1]])->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->post('/thanh-toan', $this->withCsrf($form));

        $result->assertStatus(422);
        $json = json_decode($result->getJSON(), true);
        $this->assertFalse($json['success']);
        $this->assertArrayHasKey('recipient_phone', $json['errors']);
        $this->assertSame(0, $this->testDb->table('orders')->countAllResults());
    }

    public function testPostWithoutCsrfIsRejected(): void
    {
        try {
            $result = $this->withSession(['cart' => [1 => 1]])
                ->post('/thanh-toan', $this->validForm(CheckoutService::newIdempotencyKey()));
            $this->assertNotSame(200, $result->response()->getStatusCode());
        } catch (\CodeIgniter\Security\Exceptions\SecurityException) {
            // CSRF filter từ chối yêu cầu ghi thiếu token.
        }

        $this->assertSame(0, $this->testDb->table('orders')->countAllResults());
    }

    public function testCustomerOrderIsLinkedToAccountAndAdminsAreBlocked(): void
    {
        $customer = $this->user('customer1@aquafish.local');
        $key      = CheckoutService::newIdempotencyKey();

        $this->withSession([AuthService::SESSION_KEY => $customer, 'cart' => [1 => 1], Checkout::KEY_SESSION => $key])
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->post('/thanh-toan', $this->withCsrf($this->validForm($key)))
            ->assertOK();

        $order = $this->testDb->table('orders')->get()->getRowArray();
        $this->assertSame((int) $customer['id'], (int) $order['customer_id']);

        $farmAdmin = $this->user('farm1@aquafish.local');
        $this->withSession([AuthService::SESSION_KEY => $farmAdmin, 'cart' => [1 => 1]])
            ->get('/thanh-toan')->assertStatus(403);
    }

    public function testSuccessPageShowsAccessCodeOnceAndOnlyToPlacingSession(): void
    {
        $result = (new CheckoutService($this->testDb))
            ->placeOrder([1 => 1], $this->validForm(''), CheckoutService::newIdempotencyKey());
        $code   = $result['order']['order_code'];

        // Phiên khác (không vừa đặt đơn này) không xem được.
        try {
            $this->get('/dat-hang/thanh-cong/' . $code);
            $this->fail('Phiên khác không được xem trang kết quả đặt hàng.');
        } catch (\CodeIgniter\Exceptions\PageNotFoundException) {
            // 404 như mong đợi.
        }

        $page = $this->withSession([Checkout::PLACED_SESSION => [$code => $result['access_code']]])
            ->get('/dat-hang/thanh-cong/' . $code);
        $page->assertOK();
        $page->assertSee($code);
        $page->assertSee($result['access_code']);
        $page->assertSee('Đã tiếp nhận yêu cầu');
        $this->assertSame([$code => null], session(Checkout::PLACED_SESSION), 'Mã bí mật chỉ hiển thị một lần.');
    }

    /**
     * @return array<string, string>
     */
    private function validForm(string $key): array
    {
        return [
            'idempotency_key'  => $key,
            'recipient_name'   => 'Khách hàng demo',
            'recipient_phone'  => '0900000001',
            'buyer_email'      => 'khach.demo@example.com',
            'shipping_address' => '12 Nguyễn Huệ',
            'ward'             => 'Phường Bến Nghé',
            'province'         => 'TP. Hồ Chí Minh',
            'payment_method'   => 'COD',
            'b2b_profile_id'   => '',
        ];
    }

    /**
     * @param array<string, string> $form
     *
     * @return array<string, string>
     */
    private function withCsrf(array $form): array
    {
        $security = config(Security::class);
        Services::resetSingle('security');
        $service = Services::security();
        $_COOKIE[$security->cookieName] = $service->getHash();

        return $form + [$service->getTokenName() => $service->getHash()];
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
}
