<?php

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;
use RuntimeException;
use Throwable;

final class DemoSeeder extends Seeder
{
    public function run()
    {
        if (ENVIRONMENT === 'production') {
            throw new RuntimeException('DemoSeeder is disabled in production.');
        }

        // Explicit IDs are safe only on an empty catalog. Never overwrite real stock.
        foreach (['farms', 'categories', 'products', 'product_images', 'skus', 'farm_stocks', 'b2b_prices'] as $table) {
            if ($this->db->table($table)->countAllResults() !== 0) {
                throw new RuntimeException('DemoSeeder requires an empty catalog: ' . $table);
            }
        }

        $this->db->transBegin();
        try {
            $this->insert('farms', [
                ['id' => 1, 'name' => 'Trại Molly Cao Lãnh (demo)', 'address' => 'Cao Lãnh, Đồng Tháp', 'latitude' => '10.4602000', 'longitude' => '105.6329000'],
                ['id' => 2, 'name' => 'Trại Molly Sa Đéc (demo)', 'address' => 'Sa Đéc, Đồng Tháp', 'latitude' => '10.2908000', 'longitude' => '105.7564000'],
            ]);
            $this->insert('categories', [
                ['id' => 1, 'name' => 'Molly'],
                ['id' => 2, 'name' => 'Guppy'],
            ]);
            $this->insert('products', [
                ['id' => 1, 'category_id' => 1, 'name' => 'Molly đen', 'description' => 'Dữ liệu minh họa, không phải hàng đang bán.'],
                ['id' => 2, 'category_id' => 2, 'name' => 'Guppy Full Red', 'description' => 'Dữ liệu minh họa, không phải hàng đang bán.'],
            ]);
            // AI illustrations from the Figma file (public/assets/img/demo); not photos of real stock.
            $this->insert('product_images', [
                ['id' => 1, 'product_id' => 1, 'image_url' => 'assets/img/demo/black-molly.jpg', 'sort_order' => 0],
                ['id' => 2, 'product_id' => 2, 'image_url' => 'assets/img/demo/guppy-full-red.jpg', 'sort_order' => 0],
            ]);
            $this->insert('skus', [
                ['id' => 1, 'product_id' => 1, 'sku_code' => 'MOLLY-DEN-CON', 'sale_unit' => 'con', 'grade' => 'A', 'unit_price' => '25000.00'],
                ['id' => 2, 'product_id' => 1, 'sku_code' => 'MOLLY-DEN-CAP', 'sale_unit' => 'cap', 'grade' => 'A', 'unit_price' => '45000.00'],
                ['id' => 3, 'product_id' => 2, 'sku_code' => 'GUPPY-FR-CAP', 'sale_unit' => 'cap', 'grade' => 'A', 'unit_price' => '120000.00'],
            ]);
            $this->insert('b2b_prices', [
                ['sku_id' => 1, 'unit_price' => '20000.00'],
                ['sku_id' => 2, 'unit_price' => '36000.00'],
                ['sku_id' => 3, 'unit_price' => '95000.00'],
            ]);
            $this->insert('farm_stocks', [
                ['farm_id' => 1, 'sku_id' => 1, 'stock_quantity' => 120],
                ['farm_id' => 1, 'sku_id' => 2, 'stock_quantity' => 35],
                ['farm_id' => 1, 'sku_id' => 3, 'stock_quantity' => 0],
                ['farm_id' => 2, 'sku_id' => 1, 'stock_quantity' => 80],
                ['farm_id' => 2, 'sku_id' => 2, 'stock_quantity' => 20],
                ['farm_id' => 2, 'sku_id' => 3, 'stock_quantity' => 25],
            ]);
            if ($this->db->transStatus() === false || $this->db->transCommit() === false) {
                throw new RuntimeException('Demo seed transaction failed.');
            }
        } catch (Throwable $exception) {
            $this->db->transRollback();
            throw $exception;
        }
    }

    private function insert(string $table, array $rows): void
    {
        if ($this->db->table($table)->insertBatch($rows) === false) {
            throw new RuntimeException('Demo seed insert failed: ' . $table);
        }
    }
}
