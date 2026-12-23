<?php

namespace App\Database\Seeds;

use App\Libraries\CatalogCsvImportService;
use CodeIgniter\Database\Seeder;
use RuntimeException;

/**
 * Seeds the realistic 29-product (49-SKU) demo dataset across 3 Dong Thap farms
 * using the shared CatalogCsvImportService and database/samples/catalog_import_sample.csv.
 */
final class CatalogDemoSeeder extends Seeder
{
    public function run()
    {
        if (ENVIRONMENT === 'production') {
            throw new RuntimeException('CatalogDemoSeeder is disabled in production.');
        }

        $this->ensureFarmsExist();

        $alreadySeeded = $this->db->table('skus')
            ->where('sku_code', 'AF26-MOL-01-CON')
            ->countAllResults();

        if ($alreadySeeded > 0) {
            return;
        }

        $adminQuery  = $this->db->table('users')
            ->where('role', 'SUPER_ADMIN')
            ->orderBy('id', 'ASC')
            ->get();
        $admin       = $adminQuery !== false ? $adminQuery->getRowArray() : null;
        $performedBy = is_array($admin) ? (int) $admin['id'] : null;
        $samplePath  = ROOTPATH . 'database/samples/catalog_import_sample.csv';

        $result = (new CatalogCsvImportService($this->db))
            ->importCatalogCsv($samplePath, $performedBy, 'Nạp bộ dữ liệu demo 29 sản phẩm');

        if (! $result['ok']) {
            throw new RuntimeException('CatalogDemoSeeder failed: ' . implode(' | ', $result['errors']));
        }
    }

    private function ensureFarmsExist(): void
    {
        $farms = [
            [
                'id'        => 1,
                'name'      => 'Trại Molly Cao Lãnh',
                'address'   => 'Phường Mỹ Phú, TP. Cao Lãnh, Đồng Tháp',
                'latitude'  => '10.4602000',
                'longitude' => '105.6329000',
                'is_active' => 1,
            ],
            [
                'id'        => 2,
                'name'      => 'Trại Molly Sa Đéc',
                'address'   => 'Phường Tân Quy Đông, TP. Sa Đéc, Đồng Tháp',
                'latitude'  => '10.2908000',
                'longitude' => '105.7564000',
                'is_active' => 1,
            ],
            [
                'id'        => 3,
                'name'      => 'Trại Molly Hồng Ngự',
                'address'   => 'Phường An Thạnh, TP. Hồng Ngự, Đồng Tháp',
                'latitude'  => '10.8002000',
                'longitude' => '105.3358000',
                'is_active' => 1,
            ],
        ];

        foreach ($farms as $farm) {
            $exists = $this->db->table('farms')->where('id', $farm['id'])->countAllResults();
            if ($exists === 0) {
                $this->db->table('farms')->insert($farm);
            }
        }
    }
}
