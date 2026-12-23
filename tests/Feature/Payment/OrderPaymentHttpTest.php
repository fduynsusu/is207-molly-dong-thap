<?php

namespace Tests\Feature\Payment;

use App\Controllers\Checkout;
use App\Controllers\OrderController;
use App\Libraries\AuthService;
use App\Libraries\CheckoutService;
use App\Libraries\OrderAccess;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\MigrationRunner;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;
use Config\Database;
use Config\Security;
use Config\Services;

/**
 * CODE-13 · Luồng HTTP: chi tiết đơn phía người mua, hướng dẫn cọc theo ba điều kiện,
 * báo chuyển cọc có CSRF + chống gửi lặp, trang Admin tổng xác minh khoản thu.
 */
final class OrderPaymentHttpTest extends CIUnitTestCase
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

    public function testOrderPageIsOnlyForPlacingSessionOwnerOrGrantedLookup(): void
    {
        $owner = $this->user('customer1@aquafish.local');
        $other = $this->user('customer2@aquafish.local');
        $code  = $this->order(['customer_id' => $owner['id']])['order_code'];

        $this->assertNotFound(fn () => $this->get('/don-hang/' . $code));
        $this->assertNotFound(fn () => $this->withSession([AuthService::SESSION_KEY => $other])->get('/don-hang/' . $code));

        $this->withSession([Checkout::PLACED_SESSION => [$code => null]])->get('/don-hang/' . $code)->assertOK();
        $this->withSession([AuthService::SESSION_KEY => $owner])->get('/don-hang/' . $code)->assertOK();
        $this->withSession([OrderAccess::GRANTED_SESSION => [$code => true]])->get('/don-hang/' . $code)->assertOK();
    }

    public function testDepositInstructionsAppearOnlyWhenAllThreeConditionsHold(): void
    {
        $waiting = $this->order(['status' => 'PENDING_SOURCE'])['order_code'];
        $page    = $this->withSession([Checkout::PLACED_SESSION => [$waiting => null]])->get('/don-hang/' . $waiting);
        $page->assertOK();
        $page->assertSee('Đã tiếp nhận yêu cầu');
        $page->assertDontSee('Hướng dẫn cọc sau xác nhận');

        $noFee = $this->order(['shipping_fee_status' => 'ESTIMATED'])['order_code'];
        $page  = $this->withSession([Checkout::PLACED_SESSION => [$noFee => null]])->get('/don-hang/' . $noFee);
        $page->assertSee('AquaFish đang chốt phí giao');
        $page->assertDontSee('Hướng dẫn cọc sau xác nhận');

        $late = $this->order(['created_at' => date('Y-m-d H:i:s', time() - 90000), 'deposit_deadline' => date('Y-m-d H:i:s', time() - 3600)])['order_code'];
        $page = $this->withSession([Checkout::PLACED_SESSION => [$late => null]])->get('/don-hang/' . $late);
        $page->assertSee('Đơn đã quá hạn cọc');
        $page->assertDontSee('Hướng dẫn cọc sau xác nhận');

        $ready = $this->order()['order_code'];
        $page  = $this->withSession([Checkout::PLACED_SESSION => [$ready => null]])->get('/don-hang/' . $ready);
        $page->assertSee('Hướng dẫn cọc sau xác nhận');
        $page->assertSee('Nội dung chuyển khoản: <strong>' . $ready . '</strong>');
        $page->assertSee('Đã chuyển · chờ đối chiếu');
        $page->assertSee('Phí giao (đã chốt)');
        $page->assertSee('330.000 đ');
    }

    public function testDepositDeclarationIsSavedOnceAndShownAsUnderReview(): void
    {
        $code    = $this->order()['order_code'];
        $key     = CheckoutService::newIdempotencyKey();
        $session = [Checkout::PLACED_SESSION => [$code => null], OrderController::DEPOSIT_KEY_SESSION => [$code => $key]];
        $form    = ['idempotency_key' => $key, 'amount' => '90.000', 'paid_at' => date('Y-m-d\TH:i', time() - 600), 'reference_code' => 'FT26355000001'];

        $this->withSession($session)->post('/don-hang/' . $code . '/bao-chuyen-coc', $this->withCsrf($form))
            ->assertRedirectTo(site_url('don-hang/' . $code));
        $this->withSession($session)->post('/don-hang/' . $code . '/bao-chuyen-coc', $this->withCsrf($form))
            ->assertRedirectTo(site_url('don-hang/' . $code));

        $payments = $this->testDb->table('payments')->get()->getResultArray();
        $this->assertCount(1, $payments);
        $this->assertSame(['DEPOSIT', 'PENDING', '90000.00', $key], [$payments[0]['payment_kind'], $payments[0]['status'], $payments[0]['amount'], $payments[0]['idempotency_key']]);

        $page = $this->withSession([Checkout::PLACED_SESSION => [$code => null]])->get('/don-hang/' . $code);
        $page->assertSee('Đã ghi nhận thông báo của bạn');
        $page->assertSee('Đang đối chiếu khoản cọc');
    }

    public function testDeclarationIsRejectedWhileSourceIsNotConfirmed(): void
    {
        $code = $this->order(['status' => 'PENDING_SOURCE'])['order_code'];
        $form = ['idempotency_key' => CheckoutService::newIdempotencyKey(), 'amount' => '90.000', 'paid_at' => date('Y-m-d\TH:i'), 'reference_code' => 'FT1'];

        $this->withSession([Checkout::PLACED_SESSION => [$code => null]])
            ->post('/don-hang/' . $code . '/bao-chuyen-coc', $this->withCsrf($form))
            ->assertSessionHas('deposit_error');

        $this->assertSame(0, $this->testDb->table('payments')->countAllResults());
    }

    public function testDeclarationWithoutCsrfIsRejected(): void
    {
        $code = $this->order()['order_code'];
        $form = ['idempotency_key' => CheckoutService::newIdempotencyKey(), 'amount' => '90.000', 'paid_at' => date('Y-m-d\TH:i'), 'reference_code' => 'FT1'];

        try {
            $result = $this->withSession([Checkout::PLACED_SESSION => [$code => null]])->post('/don-hang/' . $code . '/bao-chuyen-coc', $form);
            $this->assertNotSame(200, $result->response()->getStatusCode());
        } catch (\CodeIgniter\Security\Exceptions\SecurityException) {
            // CSRF filter từ chối yêu cầu ghi thiếu token.
        }

        $this->assertSame(0, $this->testDb->table('payments')->countAllResults());
    }

    public function testOverduePagesFollowFarmLateAndCustomerLateBranches(): void
    {
        $created = date('Y-m-d H:i:s', time() - 100000);
        $expired = date('Y-m-d H:i:s', time() - 13600);

        $farmLate = $this->order(['created_at' => $created, 'deposit_deadline' => $expired, 'stock_deducted_at' => date('Y-m-d H:i:s', time() - 3600)]);
        $page     = $this->withSession([Checkout::PLACED_SESSION => [$farmLate['order_code'] => null]])->get('/don-hang/' . $farmLate['order_code']);
        $page->assertSee('Nguồn xác nhận sau khi đơn đã quá hạn');
        $page->assertSee('Không chuyển cọc cho đơn cũ');
        $page->assertDontSee('Hướng dẫn cọc sau xác nhận');

        $customerLate = $this->order(['created_at' => $created, 'deposit_deadline' => $expired, 'stock_deducted_at' => $created]);
        $page         = $this->withSession([Checkout::PLACED_SESSION => [$customerLate['order_code'] => null]])->get('/don-hang/' . $customerLate['order_code']);
        $page->assertSee('Chi tiết đơn · Quá hạn cọc');
        $page->assertDontSee('Không chuyển cọc cho đơn cũ');

        $super = $this->user('superadmin@aquafish.local');
        $admin = $this->withSession([AuthService::SESSION_KEY => $super])->get('/admin/payments/' . $customerLate['id']);
        $admin->assertSee('Quá hạn · khách chưa đủ cọc');
        $admin->assertSee('Đối soát xong · tiếp tục đơn');
        $this->withSession([AuthService::SESSION_KEY => $super])->get('/admin/payments/' . $farmLate['id'])->assertSee('Quá hạn · nguồn xác nhận trễ');

        // Chưa đủ cọc: bấm tiếp tục bị từ chối, đơn giữ nguyên.
        $this->withSession([AuthService::SESSION_KEY => $super])
            ->post('/admin/payments/' . $customerLate['id'] . '/continue', $this->withCsrf([]))
            ->assertSessionHas('error');
        $this->withSession([AuthService::SESSION_KEY => $this->user('farm1@aquafish.local')])
            ->post('/admin/payments/' . $customerLate['id'] . '/continue', $this->withCsrf([]))
            ->assertStatus(403);
        $this->assertSame('SOURCE_CONFIRMED', $this->testDb->table('orders')->where('id', $customerLate['id'])->get()->getRow()->status);
    }

    public function testOnlySuperAdminReachesPaymentDeskAndVerifies(): void
    {
        $order     = $this->order();
        $super     = $this->user('superadmin@aquafish.local');
        $farmAdmin = $this->user('farm1@aquafish.local');
        $this->testDb->table('payments')->insert([
            'order_id' => $order['id'], 'payment_kind' => 'DEPOSIT', 'method' => 'TRANSFER', 'amount' => '90000.00',
            'reference_code' => 'FT26355000002', 'status' => 'PENDING', 'paid_at' => date('Y-m-d H:i:s', time() - 600),
            'created_at' => date('Y-m-d H:i:s', time() - 500), 'idempotency_key' => CheckoutService::newIdempotencyKey(),
        ]);
        $paymentId = (int) $this->testDb->insertID();

        $this->get('/admin/payments')->assertRedirectTo('/login');
        $this->withSession([AuthService::SESSION_KEY => $farmAdmin])->get('/admin/payments')->assertStatus(403);
        $this->withSession([AuthService::SESSION_KEY => $this->user('customer1@aquafish.local')])->get('/admin/payments/' . $order['id'])->assertStatus(403);

        $desk = $this->withSession([AuthService::SESSION_KEY => $super])->get('/admin/payments');
        $desk->assertOK();
        $desk->assertSee($order['order_code']);

        $detail = $this->withSession([AuthService::SESSION_KEY => $super])->get('/admin/payments/' . $order['id']);
        $detail->assertOK();
        $detail->assertSee('Xác minh 90.000 đ');

        $this->withSession([AuthService::SESSION_KEY => $farmAdmin])
            ->post('/admin/payments/verify/' . $paymentId, $this->withCsrf(['decision' => 'VERIFIED', 'received_at' => date('Y-m-d\TH:i')]))
            ->assertStatus(403);
        $this->assertSame('PENDING', $this->payment($paymentId)['status']);

        $this->withSession([AuthService::SESSION_KEY => $super])
            ->post('/admin/payments/verify/' . $paymentId, $this->withCsrf(['decision' => 'VERIFIED', 'received_at' => date('Y-m-d\TH:i')]))
            ->assertRedirectTo(site_url('admin/payments/' . $order['id']));

        $payment = $this->payment($paymentId);
        $this->assertSame('VERIFIED', $payment['status']);
        $this->assertSame((int) $super['id'], (int) $payment['verified_by']);
        $saved = $this->testDb->table('orders')->where('id', $order['id'])->get()->getRowArray();
        $this->assertSame('DEPOSIT_PAID', $saved['payment_status']);
        $this->assertSame('PREPARING', $saved['status']);
    }

    /**
     * Đơn đã xác nhận nguồn tại trại 1, phí chốt 30.000, đặt 1 giờ trước (còn trong hạn cọc).
     *
     * @return array<string, mixed>
     */
    private function order(array $override = []): array
    {
        $created = date('Y-m-d H:i:s', time() - 3600);
        $row     = array_replace([
            'order_code' => 'AQTEST-' . strtoupper(bin2hex(random_bytes(3))), 'customer_id' => null, 'order_type' => 'B2C',
            'buyer_email' => 'khach@example.test', 'recipient_name' => 'Khách demo', 'recipient_phone' => '0900000000',
            'shipping_address' => 'Cao Lãnh, Đồng Tháp', 'selected_payment_method' => 'COD',
            'shipping_latitude' => '10.4550000', 'shipping_longitude' => '105.6400000',
            'subtotal' => '300000.00', 'goods_total' => '300000.00', 'deposit_amount' => '90000.00',
            'shipping_fee' => '30000.00', 'shipping_fee_status' => 'CONFIRMED',
            'deposit_deadline' => date('Y-m-d H:i:s', strtotime($created) + 86400),
            'access_token_hash' => hash('sha256', 'x'), 'access_token_expires_at' => date('Y-m-d H:i:s', time() + 86400),
            'status' => 'SOURCE_CONFIRMED', 'payment_status' => 'UNPAID', 'allocation_type' => 'SINGLE',
            'stock_deducted_at' => $created, 'created_at' => $created, 'idempotency_key' => CheckoutService::newIdempotencyKey(),
        ], $override);
        $this->testDb->table('orders')->insert($row);
        $row['id'] = (int) $this->testDb->insertID();

        $this->testDb->table('order_items')->insert([
            'order_id' => $row['id'], 'sku_id' => 2, 'sku_code_snapshot' => 'MOLLY-DEN-CAP', 'product_name_snapshot' => 'Molly đen',
            'sale_unit_snapshot' => 'cap', 'grade_snapshot' => 'A', 'quantity' => 2, 'unit_price' => '150000.00', 'line_total' => '300000.00',
        ]);
        $itemId = (int) $this->testDb->insertID();
        $this->testDb->table('allocation_changes')->insert(['order_id' => $row['id'], 'reason' => 'test', 'created_at' => $created]);
        $this->testDb->table('order_allocations')->insert([
            'order_item_id' => $itemId, 'farm_id' => 1, 'quantity' => 2, 'allocation_change_id' => (int) $this->testDb->insertID(),
            'source_status' => 'CONFIRMED', 'is_current' => 1, 'created_at' => $created,
        ]);

        return $row;
    }

    private function assertNotFound(callable $request): void
    {
        try {
            $result = $request();
            $this->assertSame(404, $result->response()->getStatusCode());
        } catch (PageNotFoundException) {
            $this->addToAssertionCount(1);
        }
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

    /**
     * @return array<string, mixed>
     */
    private function payment(int $id): array
    {
        return $this->testDb->table('payments')->where('id', $id)->get()->getRowArray();
    }
}
