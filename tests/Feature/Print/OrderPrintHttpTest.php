<?php

namespace Tests\Feature\Print;

use App\Libraries\AuthService;
use App\Libraries\CheckoutService;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\MigrationRunner;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;
use Config\Database;

/**
 * CODE-16 · F14: Admin tổng in toàn đơn; phiếu Admin trại chỉ có phần được giao (MH16-A, MH16-B).
 */
final class OrderPrintHttpTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    private const CAO_LANH = 'Trại Molly Cao Lãnh (demo)';
    private const SA_DEC   = 'Trại Molly Sa Đéc (demo)';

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
        $this->runner->regress(0);
        Database::forge('tests')->dropTable('migrations', true);

        parent::tearDown();
    }

    public function testSuperAdminPrintsWholeMultiFarmOrderWithMoneyFromPayments(): void
    {
        $order = $this->multiOrder();
        $this->testDb->table('payments')->insert([
            'order_id' => $order['id'], 'payment_kind' => 'DEPOSIT', 'method' => 'BANK_TRANSFER', 'amount' => '100000.00',
            'reference_code' => 'CK-PRINT-1', 'status' => 'VERIFIED', 'paid_at' => $order['created_at'],
            'verified_at' => $order['created_at'], 'created_at' => $order['created_at'],
        ]);

        $page = $this->as('superadmin@aquafish.local')->get('/admin/orders/' . $order['id'] . '/print');

        $page->assertOK();
        $page->assertSee('Bản in đơn hàng');
        $page->assertSee($order['order_code']);
        $page->assertSee('Guppy Full Red');
        $page->assertSee('GUPPY-FR-CAP');
        $page->assertSee(self::CAO_LANH . ': 2 cặp · ' . self::SA_DEC . ': 1 cặp');
        $page->assertSee(self::SA_DEC . ': 4 con');
        $page->assertSee('Ưu đãi B2B 5%');
        $page->assertSee('−20.000 đ');
        $page->assertSee('Phí giao (đã chốt)');
        $page->assertSee('Tổng đơn');
        $page->assertSee('410.000 đ');           // 380.000 tiền hàng + 30.000 phí
        $page->assertSee('Cọc yêu cầu');
        $page->assertSee('Còn phải thu');
        $page->assertSee('310.000 đ');           // 410.000 − 100.000 đã xác minh
        $page->assertSee('prep-sheet');
        $page->assertDontSee('0912345678');      // Figma MH16-A: không in thông tin cá nhân người nhận
        $page->assertDontSee('Người nhận bí mật');
    }

    public function testOnlySuperAdminOpensFullPrint(): void
    {
        $order = $this->multiOrder();

        $this->as('farm1@aquafish.local')->get('/admin/orders/' . $order['id'] . '/print')->assertStatus(403);
        $this->as('customer1@aquafish.local')->get('/admin/orders/' . $order['id'] . '/print')->assertStatus(403);
        $this->withSession([])->get('/admin/orders/' . $order['id'] . '/print')->assertRedirectTo('/login');
        $this->assertNotFound(fn () => $this->as('superadmin@aquafish.local')->get('/admin/orders/999999/print'));
    }

    public function testFarmSheetShowsOnlyItsOwnPartAndWhereToHandOver(): void
    {
        $order = $this->multiOrder();

        $sheet = $this->as('farm1@aquafish.local')->get('/admin/orders/' . $order['id'] . '/farms/1/prep-sheet');

        $sheet->assertOK();
        $sheet->assertSee('Phiếu chuẩn bị · ' . self::CAO_LANH);
        $sheet->assertSee('Guppy Full Red');
        $sheet->assertSee('2 cặp');
        $sheet->assertSee('□ Đã soạn');
        $sheet->assertSee('Bàn giao về trại đầu mối');
        $sheet->assertDontSee('Molly đen');      // dòng chỉ phân bổ cho Sa Đéc
        $sheet->assertDontSee('1 cặp');          // phần Guppy của Sa Đéc
        $sheet->assertDontSee('Phần đầu mối cần tiếp nhận');
        $sheet->assertDontSee(' đ<');            // không có tiền
        $sheet->assertDontSee('0912345678');
    }

    public function testHubFarmSheetAlsoListsWhatItReceivesFromOtherFarms(): void
    {
        $order = $this->multiOrder();

        $sheet = $this->as('farm2@aquafish.local')->get('/admin/orders/' . $order['id'] . '/farms/2/prep-sheet');

        $sheet->assertOK();
        $sheet->assertSee('Phiếu chuẩn bị · ' . self::SA_DEC);
        $sheet->assertSee('Molly đen');
        $sheet->assertSee('4 con');
        $sheet->assertSee('1 cặp');
        $sheet->assertSee('Phần đầu mối cần tiếp nhận');
        $sheet->assertSee('Guppy Full Red từ ' . self::CAO_LANH);
        $sheet->assertSee('Chưa ghi nhận');
    }

    public function testFarmAdminCannotPrintAnotherFarmsSheetButSuperAdminCan(): void
    {
        $order = $this->multiOrder();

        $this->as('farm1@aquafish.local')->get('/admin/orders/' . $order['id'] . '/farms/2/prep-sheet')->assertStatus(403);
        $this->as('customer1@aquafish.local')->get('/admin/orders/' . $order['id'] . '/farms/1/prep-sheet')->assertStatus(403);
        $this->as('superadmin@aquafish.local')->get('/admin/orders/' . $order['id'] . '/farms/2/prep-sheet')->assertOK();
    }

    public function testSheetIsNotFoundWithoutCurrentAllocationOrWhenCancelled(): void
    {
        $single = $this->multiOrder(['allocation_type' => 'SINGLE', 'hub_farm_id' => null], [1 => [1 => 3], 2 => []]);
        $this->assertNotFound(fn () => $this->as('farm2@aquafish.local')->get('/admin/orders/' . $single['id'] . '/farms/2/prep-sheet'));

        // Phân bổ cũ (is_current = 0) sau đổi nguồn không còn thuộc phiếu của trại.
        $this->testDb->table('order_allocations')->whereIn('order_item_id', $single['item_ids'])->update(['is_current' => 0]);
        $this->assertNotFound(fn () => $this->as('farm1@aquafish.local')->get('/admin/orders/' . $single['id'] . '/farms/1/prep-sheet'));

        $cancelled = $this->multiOrder(['status' => 'CANCELLED']);
        $this->assertNotFound(fn () => $this->as('farm1@aquafish.local')->get('/admin/orders/' . $cancelled['id'] . '/farms/1/prep-sheet'));
    }

    public function testReadinessWarningFollowsPreparingStatus(): void
    {
        $waiting = $this->multiOrder(['status' => 'SOURCE_CONFIRMED']);
        $this->as('farm1@aquafish.local')->get('/admin/orders/' . $waiting['id'] . '/farms/1/prep-sheet')
            ->assertSee('Chưa chuyển sang chuẩn bị hàng');
        $this->as('superadmin@aquafish.local')->get('/admin/orders/' . $waiting['id'] . '/print')
            ->assertSee('Chưa đủ điều kiện chuẩn bị hàng');

        $ready = $this->multiOrder(['status' => 'PREPARING']);
        $this->as('farm1@aquafish.local')->get('/admin/orders/' . $ready['id'] . '/farms/1/prep-sheet')
            ->assertDontSee('Chưa chuyển sang chuẩn bị hàng');
        $this->as('superadmin@aquafish.local')->get('/admin/orders/' . $ready['id'] . '/print')
            ->assertDontSee('Chưa đủ điều kiện chuẩn bị hàng');
    }

    public function testAdminPagesLinkToTheirPrintView(): void
    {
        $order = $this->multiOrder();

        $this->as('superadmin@aquafish.local')->get('/admin/payments/' . $order['id'])
            ->assertSee('admin/orders/' . $order['id'] . '/print');
        $this->as('farm1@aquafish.local')->get('/admin/allocations/' . $order['id'])
            ->assertSee('admin/orders/' . $order['id'] . '/farms/1/prep-sheet');
    }

    /**
     * Đơn B2B gom hai trại, đầu mối Sa Đéc (#2):
     *  - Guppy Full Red 3 cặp: Cao Lãnh 2 + Sa Đéc 1
     *  - Molly đen 4 con: Sa Đéc 4
     *
     * @param array<string, mixed>        $override
     * @param array<int, array<int, int>> $plan     item (1|2) => [farm_id => quantity]
     *
     * @return array<string, mixed>
     */
    private function multiOrder(array $override = [], ?array $plan = null): array
    {
        $plan ??= [1 => [1 => 2, 2 => 1], 2 => [2 => 4]];
        $created = date('Y-m-d H:i:s', time() - 3600);
        $row     = array_replace([
            'order_code' => 'AQPRINT-' . strtoupper(bin2hex(random_bytes(3))), 'customer_id' => null, 'order_type' => 'B2B',
            'buyer_email' => 'si@example.test', 'recipient_name' => 'Người nhận bí mật', 'recipient_phone' => '0912345678',
            'shipping_address' => 'Cao Lãnh, Đồng Tháp', 'selected_payment_method' => 'COD',
            'shipping_latitude' => '10.4550000', 'shipping_longitude' => '105.6400000',
            'subtotal' => '400000.00', 'discount_rate' => '0.0500', 'discount_amount' => '20000.00', 'goods_total' => '380000.00',
            'deposit_amount' => '114000.00', 'shipping_fee' => '30000.00', 'shipping_fee_status' => 'CONFIRMED',
            'deposit_deadline' => date('Y-m-d H:i:s', strtotime($created) + 86400),
            'access_token_hash' => hash('sha256', 'x'), 'access_token_expires_at' => date('Y-m-d H:i:s', time() + 86400),
            'status' => 'SOURCE_CONFIRMED', 'payment_status' => 'UNPAID', 'allocation_type' => 'MULTI', 'hub_farm_id' => 2,
            'stock_deducted_at' => $created, 'created_at' => $created, 'idempotency_key' => CheckoutService::newIdempotencyKey(),
        ], $override);
        $this->testDb->table('orders')->insert($row);
        $row['id'] = (int) $this->testDb->insertID();

        $this->testDb->table('allocation_changes')->insert(['order_id' => $row['id'], 'reason' => 'test', 'created_at' => $created]);
        $changeId = (int) $this->testDb->insertID();

        $items = [
            1 => ['sku_id' => 3, 'sku_code_snapshot' => 'GUPPY-FR-CAP', 'product_name_snapshot' => 'Guppy Full Red', 'sale_unit_snapshot' => 'cap', 'quantity' => 3, 'unit_price' => '80000.00', 'line_total' => '240000.00'],
            2 => ['sku_id' => 1, 'sku_code_snapshot' => 'MOLLY-DEN-CON', 'product_name_snapshot' => 'Molly đen', 'sale_unit_snapshot' => 'con', 'quantity' => 4, 'unit_price' => '40000.00', 'line_total' => '160000.00'],
        ];
        $row['item_ids'] = [];
        foreach ($items as $key => $item) {
            $this->testDb->table('order_items')->insert($item + ['order_id' => $row['id'], 'grade_snapshot' => 'A']);
            $itemId            = (int) $this->testDb->insertID();
            $row['item_ids'][] = $itemId;
            foreach ($plan[$key] ?? [] as $farmId => $quantity) {
                $this->testDb->table('order_allocations')->insert([
                    'order_item_id' => $itemId, 'farm_id' => $farmId, 'quantity' => $quantity, 'allocation_change_id' => $changeId,
                    'source_status' => 'CONFIRMED', 'is_current' => 1, 'created_at' => $created,
                ]);
            }
        }

        return $row;
    }

    private function as(string $email): self
    {
        $user = $this->testDb->table('users')->where('email', $email)->get()->getRowArray();
        $this->assertIsArray($user);

        return $this->withSession([AuthService::SESSION_KEY => $user]);
    }

    private function assertNotFound(callable $request): void
    {
        try {
            $result = $request();
        } catch (PageNotFoundException) {
            $this->addToAssertionCount(1);

            return;
        }
        $result->assertStatus(404);
    }
}
