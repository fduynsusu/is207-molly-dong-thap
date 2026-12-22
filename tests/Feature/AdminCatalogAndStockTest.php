<?php

namespace Tests\Feature;

use App\Libraries\AuthService;
use App\Libraries\CatalogCsvImportService;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;
use Config\Database;
use Config\Security;
use Config\Services;

final class AdminCatalogAndStockTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    private \CodeIgniter\Database\BaseConnection $testDb;
    private \CodeIgniter\Database\MigrationRunner $runner;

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

    public function testFarmAdminIsBlockedFromGlobalCatalogAndCrossFarmStockAdjust(): void
    {
        $farmAdmin1 = $this->findUserByEmail('farm1@aquafish.local');

        $catalogRes = $this->withSession([AuthService::SESSION_KEY => $farmAdmin1])
            ->get('/admin/catalog');
        $catalogRes->assertStatus(403);

        $importRes = $this->withSession([AuthService::SESSION_KEY => $farmAdmin1])
            ->get('/admin/catalog/import');
        $importRes->assertStatus(403);

        // Cross-farm adjustment (farm_id = 2 by farm 1 admin) must be 403.
        $csrf     = $this->csrfPayload();
        $crossRes = $this->withSession([AuthService::SESSION_KEY => $farmAdmin1])
            ->withHeaders(['Accept' => 'application/json'])
            ->post('/admin/stocks/adjust', [
                $csrf['tokenName'] => $csrf['tokenValue'],
                'farm_id'          => '2',
                'sku_id'           => '1',
                'quantity_delta'   => '5',
                'reason'           => 'Cross farm attempt',
            ]);
        $crossRes->assertStatus(403);
    }

    public function testFarmAdminCanAdjustOwnFarmStockWithAuditAndNegativeBlock(): void
    {
        $farmAdmin1 = $this->findUserByEmail('farm1@aquafish.local');
        $csrf       = $this->csrfPayload();

        // DemoSeeder seeds farm 1, sku 1 with 120. Adjust +15 => 135.
        $res = $this->withSession([AuthService::SESSION_KEY => $farmAdmin1])
            ->withHeaders(['Accept' => 'application/json'])
            ->post('/admin/stocks/adjust', [
                $csrf['tokenName'] => $csrf['tokenValue'],
                'farm_id'          => '1',
                'sku_id'           => '1',
                'quantity_delta'   => '15',
                'reason'           => 'Kiểm kê định kỳ buổi sáng',
                'idempotency_key'  => 'key-adj-001',
            ]);
        $res->assertStatus(200);
        $json = json_decode($res->getJSON(), true);
        $this->assertSame(135, $json['new_quantity']);
        $this->assertFalse($json['idempotent_replay']);

        // Replay with same idempotency_key must not double-adjust.
        $csrf2  = $this->csrfPayload();
        $replay = $this->withSession([AuthService::SESSION_KEY => $farmAdmin1])
            ->withHeaders(['Accept' => 'application/json'])
            ->post('/admin/stocks/adjust', [
                $csrf2['tokenName'] => $csrf2['tokenValue'],
                'farm_id'           => '1',
                'sku_id'            => '1',
                'quantity_delta'    => '15',
                'reason'            => 'Kiểm kê định kỳ buổi sáng',
                'idempotency_key'   => 'key-adj-001',
            ]);
        $replay->assertStatus(200);
        $replayJson = json_decode($replay->getJSON(), true);
        $this->assertTrue($replayJson['idempotent_replay']);
        $this->assertSame(135, $replayJson['new_quantity']);

        // Negative stock must be rejected (422).
        $csrf3 = $this->csrfPayload();
        $neg   = $this->withSession([AuthService::SESSION_KEY => $farmAdmin1])
            ->withHeaders(['Accept' => 'application/json'])
            ->post('/admin/stocks/adjust', [
                $csrf3['tokenName'] => $csrf3['tokenValue'],
                'farm_id'           => '1',
                'sku_id'            => '1',
                'quantity_delta'    => '-500',
                'reason'            => 'Thử trừ âm',
                'idempotency_key'   => 'key-adj-neg',
            ]);
        $neg->assertStatus(422);
    }

    public function testSuperAdminCanManageCatalogAndHideSku(): void
    {
        $superAdmin = $this->findUserByEmail('superadmin@aquafish.local');
        $csrf       = $this->csrfPayload();

        $catRes = $this->withSession([AuthService::SESSION_KEY => $superAdmin])
            ->post('/admin/catalog/categories', [
                $csrf['tokenName'] => $csrf['tokenValue'],
                'name'             => 'Endler',
            ]);
        $catRes->assertRedirectTo('/admin/catalog');

        $cat = $this->testDb->table('categories')->where('name', 'Endler')->get()->getRowArray();
        $this->assertIsArray($cat);

        // Hide SKU #1 (soft discontinue).
        $csrf2     = $this->csrfPayload();
        $toggleRes = $this->withSession([AuthService::SESSION_KEY => $superAdmin])
            ->post('/admin/catalog/skus/1/toggle', [
                $csrf2['tokenName'] => $csrf2['tokenValue'],
            ]);
        $toggleRes->assertRedirectTo('/admin/catalog');

        $sku = $this->testDb->table('skus')->where('id', 1)->get()->getRowArray();
        $this->assertSame(0, (int) $sku['is_active']);
    }

    public function testCatalogDemoSeederImports20RealisticProductsAndMatchesStocksCsv(): void
    {
        Database::seeder('tests')->call('CatalogDemoSeeder');

        $productCount = $this->testDb->table('products')
            ->like('name', 'Test', 'both')
            ->countAllResults();
        $this->assertSame(0, $productCount);

        // 2 DemoSeeder products + 20 CatalogDemoSeeder products = 22 total (>= 20).
        $totalProducts = $this->testDb->table('products')->countAllResults();
        $this->assertGreaterThanOrEqual(22, $totalProducts);

        // Verify sample SKU & stock from stocks.csv: AF26-MOL-01-CON at farm 1 = 32, farm 3 = 10.
        $mol01 = $this->testDb->table('skus')->where('sku_code', 'AF26-MOL-01-CON')->get()->getRowArray();
        $this->assertIsArray($mol01);

        $stockFarm1 = $this->testDb->table('farm_stocks')
            ->where(['farm_id' => 1, 'sku_id' => (int) $mol01['id']])
            ->get()
            ->getRowArray();
        $stockFarm3 = $this->testDb->table('farm_stocks')
            ->where(['farm_id' => 3, 'sku_id' => (int) $mol01['id']])
            ->get()
            ->getRowArray();

        $this->assertSame(32, (int) $stockFarm1['stock_quantity']);
        $this->assertSame(10, (int) $stockFarm3['stock_quantity']);

        // Also verify importStocksCsv with database/samples/stocks.csv.
        $stockResult = (new CatalogCsvImportService($this->testDb))
            ->importStocksCsv(ROOTPATH . 'database/samples/stocks.csv', 1);
        $this->assertTrue($stockResult['ok']);
        $this->assertSame(147, $stockResult['imported']);
    }

    public function testCsvImportReportsLineLevelErrorsForDuplicatesMissingFieldsAndNegativeStock(): void
    {
        $tmpFile = tempnam(sys_get_temp_dir(), 'csv_err_');
        $csv     = implode("\n", [
            'category_name,product_name,sku_code,sale_unit,unit_price,farm_1_stock',
            'Molly,,AF26-ERR-01,con,25000,10',          // line 2: missing product_name
            'Molly,Molly Test,MOLLY-DEN-CON,con,25000,5', // line 3: duplicate SKU in DB
            'Molly,Molly Âm,AF26-ERR-02,con,25000,-3',    // line 4: negative stock
            'Molly,Molly Trùng,AF26-ERR-03,con,25000,5',  // line 5
            'Molly,Molly Trùng 2,AF26-ERR-03,cap,45000,5',// line 6: duplicate SKU in file
        ]);
        file_put_contents($tmpFile, $csv);

        try {
            $result = (new CatalogCsvImportService($this->testDb))->importCatalogCsv($tmpFile, 1);
            $this->assertFalse($result['ok']);
            $this->assertSame(0, $result['imported']);

            $joined = implode("\n", $result['errors']);
            $this->assertStringContainsString('Dòng 2:', $joined);
            $this->assertStringContainsString('Dòng 3:', $joined);
            $this->assertStringContainsString('Dòng 4:', $joined);
            $this->assertStringContainsString('Dòng 6:', $joined);
        } finally {
            @unlink($tmpFile);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function findUserByEmail(string $email): array
    {
        $user = $this->testDb->table('users')->where('email', $email)->get()->getRowArray();
        $this->assertIsArray($user);

        return $user;
    }

    /**
     * @return array{tokenName:string, tokenValue:string}
     */
    private function csrfPayload(): array
    {
        $security = config(Security::class);
        Services::resetSingle('security');
        $securityService = Services::security();

        $_COOKIE[$security->cookieName] = $securityService->getHash();

        return [
            'tokenName'  => $securityService->getTokenName(),
            'tokenValue' => $securityService->getHash(),
        ];
    }
}
