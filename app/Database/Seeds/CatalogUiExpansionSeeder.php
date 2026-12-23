<?php

namespace App\Database\Seeds;

use App\Libraries\CatalogCsvImportService;
use CodeIgniter\Database\Seeder;
use RuntimeException;

final class CatalogUiExpansionSeeder extends Seeder
{
    public function run()
    {
        if (ENVIRONMENT !== 'development') {
            throw new RuntimeException('Catalog UI expansion is only for the development environment.');
        }

        $path = ROOTPATH . 'database/samples/catalog_ui_expansion.csv';

        if (!is_readable($path)) {
            throw new RuntimeException('Missing catalog_ui_expansion.csv.');
        }

        $handle = fopen($path, 'rb');
        if ($handle === false) {
            throw new RuntimeException('Cannot open demo CSV.');
        }

        $headers = fgetcsv($handle);
        $rows = [];
        while (($row = fgetcsv($handle)) !== false) {
            if ($row === [null] || count($row) !== count($headers)) {
                fclose($handle);
                throw new RuntimeException('Invalid CSV row.');
            }
            $rows[] = array_combine($headers, $row);
        }
        fclose($handle);

        if (count($rows) !== 15) {
            throw new RuntimeException('Expected exactly 15 demo SKUs.');
        }

        $codes = array_column($rows, 'sku_code');
        $existingCount = $this->db->table('skus')
            ->whereIn('sku_code', $codes)
            ->countAllResults();

        if ($existingCount === count($codes)) {
            echo "All demo SKUs already exist. Nothing changed.\n";
            return;
        }

        if ($existingCount !== 0) {
            throw new RuntimeException('Partial demo SKU data exists. Stop to avoid modifying existing data.');
        }

        // Never attach a new demo SKU or image to an existing product.
        $seen = [];
        foreach ($rows as $row) {
            $image = ltrim($row['image_url'], '/');
            if (!is_file(ROOTPATH . 'public/' . $image)) {
                throw new RuntimeException('Missing product image: ' . $image);
            }

            $key = $row['category_name'] . '|' . $row['product_name'];
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;

            $found = $this->db->table('products p')
                ->join('categories c', 'c.id = p.category_id')
                ->where('c.name', $row['category_name'])
                ->where('p.name', $row['product_name'])
                ->countAllResults();

            if ($found > 0) {
                throw new RuntimeException('Product already exists: ' . $row['product_name']);
            }
        }

        foreach ([1, 2, 3] as $farmId) {
            if ($this->db->table('farms')
                ->where('id', $farmId)
                ->where('is_active', 1)
                ->countAllResults() !== 1) {
                throw new RuntimeException('Missing active demo farm #' . $farmId . '. Stop; no data inserted.');
            }
        }

        $admin = $this->db->table('users')->where('role', 'SUPER_ADMIN')
            ->orderBy('id', 'ASC')->get()->getRowArray();

        $performedBy = is_array($admin) ? (int) $admin['id'] : null;

        $result = (new CatalogCsvImportService($this->db))
            ->importCatalogCsv($path, $performedBy, 'AquaFish UI expansion - demo data');

        if (!$result['ok']) {
            throw new RuntimeException(implode(' | ', $result['errors']));
        }

        echo "Imported {$result['imported']} demo SKUs for 12 products.\n";
    }
}
