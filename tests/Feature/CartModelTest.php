<?php

namespace Tests\Feature;

use App\Models\CartModel;
use CodeIgniter\Test\CIUnitTestCase;
use Config\Database;

final class CartModelTest extends CIUnitTestCase
{
    public function testCartModelQueries(): void
    {
        // Ket noi database test
        $db = Database::connect('tests');

        // Dam bao khong su dung database dev
        $this->assertStringEndsWith('_test', $db->database);
        $this->assertSame(
            [],
            $db->query('SHOW TABLES')->getResultArray()
        );

        $runner = service('migrations', null, $db, false);
        $runner->setNamespace('App')->setGroup('tests');

        try {
            // Tao bang va nap du lieu mau
            $this->assertTrue($runner->latest());
            Database::seeder('tests')->call('DemoSeeder');

            $model = new CartModel($db);

            // Kiem tra SKU hop le
            $sku = $model->findActiveSku(1);

            $this->assertNotNull($sku);
            $this->assertSame('MOLLY-DEN-CON', $sku['sku_code']);
            $this->assertSame('con', $sku['sale_unit']);
            $this->assertSame('25000.00', $sku['unit_price']);

            // Kiem tra quy cach ban theo cap
            $sku = $model->findActiveSku(2);

            $this->assertSame('cap', $sku['sale_unit']);
            $this->assertSame('45000.00', $sku['unit_price']);

            // Kiem tra gia si
            $this->assertSame(
                '20000.00',
                $model->findWholesalePrice(1)
            );

            // SKU khong ton tai
            $this->assertNull($model->findActiveSku(999));
            $this->assertNull($model->findWholesalePrice(999));

            // SKU ngung ban
            $db->table('skus')
                ->where('id', 1)
                ->update(['is_active' => 0]);

            $this->assertNull($model->findActiveSku(1));

            // San pham ngung ban
            $db->table('products')
                ->where('id', 1)
                ->update(['is_active' => 0]);

            $this->assertNull($model->findActiveSku(2));

        } finally {
            // Don dep database test
            $runner->regress(0);
            Database::forge('tests')
                ->dropTable('migrations', true);
        }
    }
}
