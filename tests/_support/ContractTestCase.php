<?php

namespace Tests\Support;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Test\CIUnitTestCase;
use Config\Database;

/**
 * CODE-04 contract tests: run the TD baseline on the empty db-test, reseed the
 * demo catalog before every test and leave db-test empty again afterwards, so
 * ReviewedSchemaTest (which requires an empty database) still passes in any order.
 */
abstract class ContractTestCase extends CIUnitTestCase
{
    protected const NOW = '2026-11-26 09:00:00';

    private const TABLES = [
        'transaction_email_outbox', 'stock_movements', 'refunds', 'cancellations', 'payments',
        'order_allocations', 'allocation_changes', 'order_items', 'orders',
        'b2b_prices', 'b2b_profiles', 'farm_stocks', 'skus', 'product_images',
        'products', 'categories', 'users', 'farms',
    ];

    private static bool $migrated = false;

    // $db (BaseConnection) is inherited from CIUnitTestCase; set to the tests group in setUp().

    protected function setUp(): void
    {
        parent::setUp();
        $this->db = Database::connect('tests');

        if (! self::$migrated) {
            $this->assertSame('db-test', $this->db->hostname);
            $this->assertStringEndsWith('_test', $this->db->database);
            $this->assertSame([], $this->db->query('SHOW TABLES')->getResultArray(), 'Contract tests need an empty db-test.');
            $this->assertTrue(self::runner()->latest());
            self::$migrated = true;
        }

        $this->db->query('SET FOREIGN_KEY_CHECKS = 0');
        foreach (self::TABLES as $table) {
            $this->db->query('TRUNCATE TABLE `' . $table . '`');
        }
        $this->db->query('SET FOREIGN_KEY_CHECKS = 1');
        Database::seeder('tests')->setSilent(true)->call('DemoSeeder');
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$migrated) {
            self::runner()->regress(0);
            Database::forge('tests')->dropTable('migrations', true);
            self::$migrated = false;
        }
        parent::tearDownAfterClass();
    }

    private static function runner()
    {
        $runner = service('migrations', null, Database::connect('tests'), false);

        return $runner->setNamespace('App')->setGroup('tests');
    }

    /** Connection that returns false instead of throwing, to inspect MySQL error codes. */
    protected function lenient(): BaseConnection
    {
        return Database::connect(array_replace(config(Database::class)->tests, ['DBDebug' => false]), false);
    }

    /** Inserts through a non-throwing connection and returns the MySQL error code (0 = success). */
    protected function insertErrorCode(string $table, array $row): int
    {
        $db = $this->lenient();
        try {
            $db->table($table)->insert($row);

            return (int) $db->error()['code'];
        } finally {
            $db->close();
        }
    }

    protected function createUser(string $role, ?int $farmId = null): int
    {
        $this->db->table('users')->insert([
            'full_name'     => $role . ' demo',
            'email'         => strtolower($role) . '.' . uniqid() . '@example.test',
            'password_hash' => password_hash('not-a-real-password', PASSWORD_DEFAULT),
            'role'          => $role,
            'farm_id'       => $farmId,
        ]);

        return (int) $this->db->insertID();
    }

    /** Minimal valid order row following docs/code-04-contract.md (status vocabulary §2). */
    protected function orderRow(array $override = []): array
    {
        return array_replace([
            'order_code'              => 'AQ-' . strtoupper(bin2hex(random_bytes(4))),
            'customer_id'             => null,
            'b2b_profile_id'          => null,
            'order_type'              => 'B2C',
            'buyer_email'             => 'guest@example.test',
            'recipient_name'          => 'Khách demo',
            'recipient_phone'         => '0900000000',
            'shipping_address'        => 'Cao Lãnh, Đồng Tháp',
            'selected_payment_method' => 'TRANSFER',
            'shipping_latitude'       => '10.4550000',
            'shipping_longitude'      => '105.6400000',
            'subtotal'                => '300000.00',
            'goods_total'             => '300000.00',
            'deposit_amount'          => '90000.00',
            'deposit_deadline'        => '2026-11-27 09:00:00',
            'access_token_hash'       => hash('sha256', 'secret-token'),
            'access_token_expires_at' => '2026-11-29 09:00:00',
            'status'                  => 'PENDING_SOURCE',
            'payment_status'          => 'UNPAID',
            'created_at'              => self::NOW,
            'idempotency_key'         => 'order-' . bin2hex(random_bytes(8)),
        ], $override);
    }

    protected function createOrder(array $override = []): int
    {
        $this->db->table('orders')->insert($this->orderRow($override));

        return (int) $this->db->insertID();
    }

    /** Adds an order line with catalog snapshot taken from skus/products at "checkout". */
    protected function addItem(int $orderId, string $skuCode, int $quantity, ?string $unitPrice = null): int
    {
        $sku = $this->db->query(
            'SELECT s.id, s.sku_code, s.sale_unit, s.grade, s.unit_price, p.name FROM skus s JOIN products p ON p.id = s.product_id WHERE s.sku_code = ?',
            [$skuCode]
        )->getRowArray();
        $price = $unitPrice ?? $sku['unit_price'];

        $this->db->table('order_items')->insert([
            'order_id'              => $orderId,
            'sku_id'                => $sku['id'],
            'sku_code_snapshot'     => $sku['sku_code'],
            'product_name_snapshot' => $sku['name'],
            'sale_unit_snapshot'    => $sku['sale_unit'],
            'grade_snapshot'        => $sku['grade'],
            'quantity'              => $quantity,
            'unit_price'            => $price,
            'line_total'            => number_format((float) $price * $quantity, 2, '.', ''),
        ]);

        return (int) $this->db->insertID();
    }

    /** Creates an allocation plan (allocation_changes row) with the given [itemId, farmId, qty] lines. */
    protected function allocate(int $orderId, array $lines, ?int $changedBy = null, string $reason = 'AUTO_NEAREST_FULL'): int
    {
        $this->db->table('allocation_changes')->insert([
            'order_id'   => $orderId,
            'changed_by' => $changedBy,
            'reason'     => $reason,
            'created_at' => self::NOW,
        ]);
        $changeId = (int) $this->db->insertID();

        foreach ($lines as [$itemId, $farmId, $quantity]) {
            $this->db->table('order_allocations')->insert([
                'order_item_id'        => $itemId,
                'farm_id'              => $farmId,
                'quantity'             => $quantity,
                'allocation_change_id' => $changeId,
                'source_status'        => 'ASSIGNED',
                'is_current'           => 1,
                'created_at'           => self::NOW,
            ]);
        }

        return $changeId;
    }

    protected function stock(int $farmId, string $skuCode): int
    {
        return (int) $this->db->query(
            'SELECT fs.stock_quantity FROM farm_stocks fs JOIN skus s ON s.id = fs.sku_id WHERE fs.farm_id = ? AND s.sku_code = ?',
            [$farmId, $skuCode]
        )->getRow()->stock_quantity;
    }

    protected function rows(string $table, array $where = []): int
    {
        return $this->db->table($table)->where($where)->countAllResults();
    }
}
