<?php

namespace Tests\Feature\Catalog;

use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;
use CodeIgniter\Test\TestResponse;
use Config\Database;
use DOMDocument;
use DOMXPath;

/**
 * CODE-05 · public catalog. Migrates the TD baseline on the empty db-test, reseeds the demo
 * catalog before every test and leaves db-test empty afterwards (ReviewedSchemaTest and the
 * CODE-04 contract tests require an empty database).
 */
final class CatalogTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    private const TABLES = [
        'stock_movements', 'refunds', 'cancellations', 'payments',
        'order_allocations', 'allocation_changes', 'order_items', 'orders',
        'b2b_prices', 'b2b_profiles', 'farm_stocks', 'skus', 'product_images',
        'products', 'categories', 'users', 'farms',
    ];

    /** sku_code => [sale_unit, unit_price, price_text] from DemoSeeder (price uses a non-breaking space). */
    private const DEMO = [
        'MOLLY-DEN-CON' => ['con', 25000, "25.000\u{00A0}đ"],
        'MOLLY-DEN-CAP' => ['cap', 45000, "45.000\u{00A0}đ"],
        'GUPPY-FR-CAP'  => ['cap', 120000, "120.000\u{00A0}đ"],
    ];

    private static bool $migrated = false;

    protected function setUp(): void
    {
        parent::setUp();
        $this->db = Database::connect('tests');

        if (! self::$migrated) {
            $this->assertSame('db-test', $this->db->hostname);
            $this->assertStringEndsWith('_test', $this->db->database);
            $this->assertSame([], $this->db->query('SHOW TABLES')->getResultArray(), 'Catalog tests need an empty db-test.');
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

    // CAT-01 · two products representing three demo SKUs.
    public function testApiGroupsDemoProductsWithPriceAndUnit(): void
    {
        $data = $this->json('api/catalog');

        $this->assertSame(2, $data['pager']['total']);
        $actual = [];
        foreach ($data['items'] as $item) {
            $actual[$item['sku_code']] = [$item['sale_unit'], $item['unit_price'], $item['price_text']];
        }
        ksort($actual);
        $expected = self::DEMO;
        unset($expected['MOLLY-DEN-CAP']);
        ksort($expected);
        $this->assertSame($expected, $actual);
        $molly = $data['items'][1];
        $this->assertSame(2, $molly['variant_count']);
        $this->assertSame("25.000\u{00A0}đ – 45.000\u{00A0}đ", $molly['price_range']);
        $this->assertSame(['Cặp', 'Con'], $this->column($this->json('api/catalog?sort=name'), 'sale_unit_label'));
    }

    public function testCatalogAndHomePagesRenderDemoSkus(): void
    {
        foreach (['san-pham', '/'] as $path) {
            $result = $this->get($path);
            $result->assertStatus(200);
            foreach (self::DEMO as $code => [, , $priceText]) {
                if ($code !== 'MOLLY-DEN-CAP') {
                    $this->assertLinksTo($result, $code);
                }
                $result->assertSee($priceText);
            }
            $result->assertSee('2 quy cách');
            $result->assertSee('Chọn mua');
            $this->assertSame(2, substr_count($result->getBody(), 'class="product-card"'));
            $result->assertSee('Quy cách: cặp (2 con)');
            $result->assertSee('Khám phá cá cảnh', 'h1');
            // Demo images from DemoSeeder (Figma illustrations) are rendered on the cards.
            $this->assertStringContainsString('src="' . base_url('assets/img/demo/guppy-full-red.jpg') . '"', $result->getBody());
            $this->assertStringContainsString('src="' . base_url('assets/img/demo/black-molly.jpg') . '"', $result->getBody());
        }
    }

    // CAT-02 / CAT-03 · search, filters and sort.
    public function testSearchFilterAndSort(): void
    {
        $this->assertSame(['GUPPY-FR-CAP'], $this->codes('api/catalog?q=guppy'));
        $this->assertSame(['MOLLY-DEN-CON'], $this->codes('api/catalog?q=molly-den&sort=price_desc'));
        $this->assertSame(['MOLLY-DEN-CON'], $this->codes('api/catalog?category=1&sort=price_desc'));
        $this->assertSame(['GUPPY-FR-CAP', 'MOLLY-DEN-CAP'], $this->codes('api/catalog?unit=cap&sort=price_desc'));
        $this->assertSame([], $this->codes('api/catalog?unit=bo'));
        $this->assertSame(['MOLLY-DEN-CAP'], $this->codes('api/catalog?min_price=40000&max_price=100000'));
        $this->assertSame(['MOLLY-DEN-CON', 'GUPPY-FR-CAP'], $this->codes('api/catalog?sort=price_asc'));
        $this->assertSame(['GUPPY-FR-CAP', 'MOLLY-DEN-CON'], $this->codes('api/catalog?sort=newest'));
        // "featured" is the Figma default; until the team defines it, it orders like "newest".
        $this->assertSame($this->codes('api/catalog?sort=newest'), $this->codes('api/catalog'));
        $this->assertSame('featured', $this->json('api/catalog')['filters']['sort']);

        // Server-rendered page applies the same filters.
        $result = $this->get('san-pham?q=guppy');
        $this->assertLinksTo($result, 'GUPPY-FR-CAP');
        $this->assertStringNotContainsString('/san-pham/MOLLY-DEN-CAP', $result->getBody());
        $result->assertSee('1 sản phẩm cho “guppy”');
    }

    // MH01 sidebar · multi-select "Loại cá" and "Quy cách", price presets.
    public function testMultiSelectFiltersAndPricePresets(): void
    {
        $all = ['GUPPY-FR-CAP', 'MOLLY-DEN-CON'];
        $this->assertSame($all, $this->codes('api/catalog?category[]=1&category[]=2&sort=price_desc'));
        $this->assertSame($all, $this->codes('api/catalog?unit[]=con&unit[]=cap&sort=price_desc'));
        $this->assertSame(['MOLLY-DEN-CAP'], $this->codes('api/catalog?category[]=1&unit[]=cap'));
        $this->assertSame([2, 1], $this->json('api/catalog?category[]=2&category[]=1&category[]=1')['filters']['category'], 'Duplicates removed.');
        $this->assertSame(['con', 'cap'], $this->json('api/catalog?unit[]=cap&unit[]=con')['filters']['unit']);

        $this->assertSame(['MOLLY-DEN-CON'], $this->codes('api/catalog?price=lt50&sort=price_desc'));
        $this->assertSame([], $this->codes('api/catalog?price=50-150&category[]=1'));
        $this->assertSame(['GUPPY-FR-CAP'], $this->codes('api/catalog?price=50-150'));
        $this->assertSame([], $this->codes('api/catalog?price=gt150'));

        $page = $this->get('san-pham?category%5B%5D=1&unit%5B%5D=cap&price=lt50');
        $page->assertStatus(200);
        $page->assertSee('1 sản phẩm');
        $body = $page->getBody();
        $this->assertMatchesRegularExpression('/name="category\[\]" value="1"\s+checked/', $body);
        $this->assertMatchesRegularExpression('/name="unit\[\]" value="cap" checked/', $body);
        $this->assertMatchesRegularExpression('/name="price" value="lt50" checked/', $body);
    }

    // Store menu (Config\StoreNav): category items stay "Sắp có" until the category has visible SKUs.
    public function testMenuPlaceholdersBecomeLinksWhenDataExists(): void
    {
        $body = $this->get('/')->getBody();
        $this->assertSame('soon', $this->navState($body, 'Cây thủy sinh'));
        $this->assertSame('link', $this->navState($body, 'Tra cứu đơn hàng'));
        $this->assertStringContainsString('href="' . site_url('orders/lookup') . '"', $body);
        $this->assertSame('link', $this->navState($body, 'Cá cảnh'));

        $this->db->table('categories')->insert(['id' => 3, 'name' => 'Cây thủy sinh']);
        $this->db->table('products')->insert(['id' => 3, 'category_id' => 3, 'name' => 'Rong đuôi chó']);
        $this->assertSame('soon', $this->navState($this->get('/')->getBody(), 'Cây thủy sinh'), 'No SKU yet → still a placeholder.');

        $this->db->table('skus')->insert(['product_id' => 3, 'sku_code' => 'RONG-BO', 'sale_unit' => 'bo', 'unit_price' => 30000]);
        $body = $this->get('/')->getBody();
        $this->assertSame('link', $this->navState($body, 'Cây thủy sinh'));
        $this->assertStringContainsString('href="' . site_url('san-pham') . '?category%5B%5D=3"', $body);
    }

    // CAT-04 · LIKE wildcards are matched literally.
    public function testLikeWildcardsAreEscaped(): void
    {
        $this->assertSame([], $this->codes('api/catalog?q=%25'));
        $this->assertSame([], $this->codes('api/catalog?q=_'));
        $this->assertSame([], $this->codes('api/catalog?q=MOLLY_DEN'));
    }

    // CAT-05 · invalid parameters are rejected with 422 and no internals.
    public function testInvalidParametersReturn422(): void
    {
        foreach ([
            'unit=xyz'                    => 'unit',
            'sort=id%3B%20DROP%20TABLE%20skus' => 'sort',
            'page=-1'                     => 'page',
            'page=abc'                    => 'page',
            'category=0'                  => 'category',
            'category[]=1&category[]=x'   => 'category',
            'unit[]=con&unit[]=xyz'       => 'unit',
            'unit[][]=con'                => 'unit',
            'price=cheap'                 => 'price',
            'price=lt50&min_price=1'      => 'price',
            'min_price=50000&max_price=1' => 'max_price',
            'q=' . str_repeat('a', 101)   => 'q',
            'q[]=x'                       => 'q',
        ] as $query => $field) {
            $result = $this->get('api/catalog?' . $query);
            $result->assertStatus(422);
            $body = json_decode($result->getJSON(), true);
            $this->assertArrayHasKey($field, $body['errors'], $query);
            $this->assertStringNotContainsStringIgnoringCase('sql', $result->getBody());
        }
        $this->assertTrue($this->db->tableExists('skus', false));

        // The HTML page falls back to defaults instead of failing.
        $page = $this->get('san-pham?unit=xyz&page=abc');
        $page->assertStatus(200);
        $page->assertSee('2 sản phẩm');
    }

    // CAT-06 · pagination (12 per page) and out-of-range page clamping.
    public function testPagination(): void
    {
        $rows = [];
        for ($i = 1; $i <= 13; $i++) {
            $productId = $i + 2;
            $this->db->table('products')->insert(['id' => $productId, 'category_id' => 1, 'name' => 'Test ' . $i]);
            $rows[] = ['product_id' => $productId, 'sku_code' => sprintf('TEST-%02d', $i), 'sale_unit' => 'con', 'unit_price' => 10000 + $i];
        }
        $this->db->table('skus')->insertBatch($rows);

        $first = $this->json('api/catalog?sort=price_asc');
        $this->assertSame(['page' => 1, 'per_page' => 12, 'total' => 15, 'total_pages' => 2], $first['pager']);
        $this->assertCount(12, $first['items']);
        $this->assertSame('TEST-01', $first['items'][0]['sku_code']);

        $second = $this->json('api/catalog?sort=price_asc&page=2');
        $this->assertSame(2, $second['pager']['page']);
        $this->assertSame(['TEST-13', 'MOLLY-DEN-CON', 'GUPPY-FR-CAP'], $this->column($second, 'sku_code'));

        $this->assertSame(2, $this->json('api/catalog?page=99')['pager']['page']);

        $page = $this->get('san-pham?sort=price_asc&page=2');
        $this->assertLinksTo($page, 'GUPPY-FR-CAP');
        $this->assertStringNotContainsString('/san-pham/TEST-01"', $page->getBody());
        $this->assertStringContainsString('aria-current="page">2<', $page->getBody());
    }

    // CAT-07 · inactive SKUs/products are hidden from list and detail.
    public function testInactiveSkusAndProductsAreHidden(): void
    {
        $this->db->table('skus')->where('sku_code', 'GUPPY-FR-CAP')->update(['is_active' => 0]);
        $this->assertSame(['MOLLY-DEN-CON'], $this->codes('api/catalog?sort=price_desc'));
        $this->assertNotFound('san-pham/GUPPY-FR-CAP');

        $this->db->table('products')->where('id', 1)->update(['is_active' => 0]);
        $this->assertSame([], $this->codes('api/catalog'));
        $this->assertNotFound('san-pham/MOLLY-DEN-CON');
        $this->get('san-pham')->assertSee('Không tìm thấy sản phẩm phù hợp.');
    }

    // Detail page shows price, sale unit and the other sale units of the same product.
    public function testDetailPageShowsSkuAndVariants(): void
    {
        $result = $this->get('san-pham/MOLLY-DEN-CAP');
        $result->assertStatus(200);
        $result->assertSee('Molly đen');
        $result->assertSee("45.000\u{00A0}đ / cặp");
        $result->assertSee('Quy cách bán: 1 cặp = 2 con');
        $result->assertSee('Phân loại');
        $result->assertSee('1 cặp');
        $result->assertSee('MOLLY-DEN-CAP');
        $this->assertStringContainsString('/san-pham/MOLLY-DEN-CON', $result->getBody());
        $this->assertMatchesRegularExpression('#data-sku="MOLLY-DEN-CAP"\s+data-price="45000"[^>]*aria-current="true"#', $result->getBody());
        $this->assertMatchesRegularExpression('#data-sku="MOLLY-DEN-CON"\s+data-price="25000"[^>]*aria-current="false"#', $result->getBody());
        $this->assertStringContainsString('data-soon=', $result->getBody());
        $result->assertSee('Ảnh minh họa AI');
    }

    // CAT-08 · unknown SKU → 404.
    public function testUnknownSkuReturns404(): void
    {
        $this->assertNotFound('san-pham/KHONG-CO');
    }

    // CAT-09 · wholesale prices and per-farm stock never reach public output.
    public function testPublicOutputHidesWholesalePriceAndStock(): void
    {
        $data = $this->json('api/catalog');
        $this->assertSame(
            ['sku_code', 'product_name', 'category', 'sale_unit', 'sale_unit_label', 'sale_unit_spec', 'grade', 'unit_price', 'price_text', 'image_url', 'url', 'variant_count', 'price_range'],
            array_keys($data['items'][0])
        );

        foreach (['api/catalog', 'san-pham', '/', 'san-pham/GUPPY-FR-CAP', 'san-pham/MOLLY-DEN-CON'] as $path) {
            $body = $this->get($path)->getBody();
            // Wholesale 20.000 / 36.000 / 95.000 (lookbehind avoids matching 120.000).
            $this->assertDoesNotMatchRegularExpression('/(?<![\d.])(20|36|95)\.?000(?:đ|\b)/u', $body, $path);
            $this->assertStringNotContainsString('stock', strtolower($body), $path);
            $this->assertStringNotContainsString('Cao Lãnh (demo)', $body, $path);
        }
    }

    // CAT-10 · product data is escaped in HTML and JSON is not rendered as markup.
    public function testProductNameIsEscaped(): void
    {
        $this->db->table('products')->where('id', 2)->update(['name' => '<script>alert(1)</script>Guppy']);

        foreach (['san-pham', 'san-pham/GUPPY-FR-CAP', '/'] as $path) {
            $body = $this->get($path)->getBody();
            $this->assertStringNotContainsString('<script>alert(1)</script>', $body, $path);
            $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;Guppy', $body, $path);
        }
    }

    public function testImageUrlsAreRestrictedToHttpOrRelativePaths(): void
    {
        $this->db->table('product_images')->emptyTable(); // drop the demo images first
        $this->db->table('product_images')->insertBatch([
            ['product_id' => 1, 'image_url' => 'javascript:alert(1)', 'sort_order' => 0],
            ['product_id' => 2, 'image_url' => 'uploads/products/guppy.jpg', 'sort_order' => 0],
        ]);

        $images = [];
        foreach ($this->json('api/catalog')['items'] as $item) {
            $images[$item['sku_code']] = $item['image_url'];
        }
        $this->assertNull($images['MOLLY-DEN-CON']);
        $this->assertStringEndsWith('/uploads/products/guppy.jpg', $images['GUPPY-FR-CAP']);
        $this->assertStringNotContainsString('javascript:', $this->get('san-pham/MOLLY-DEN-CON')->getBody());
    }

    private function json(string $path): array
    {
        $result = $this->get($path);
        $result->assertStatus(200);
        $result->assertHeader('Content-Type', 'application/json; charset=UTF-8');

        return json_decode($result->getJSON(), true, 512, JSON_THROW_ON_ERROR);
    }

    /** 'link' | 'soon' | null for the main menu item with this label. */
    private function navState(string $body, string $label): ?string
    {
        $dom = new DOMDocument();
        $dom->loadHTML('<?xml encoding="UTF-8">' . $body, LIBXML_NOERROR | LIBXML_NOWARNING);
        $nodes = (new DOMXPath($dom))->query('//nav[contains(@class,"main-nav")]//*[contains(concat(" ",@class," ")," nav-link ")]');
        foreach ($nodes as $node) {
            if (trim($node->textContent) === $label) {
                // Placeholders look like links (as in Figma) but carry data-soon and no real href.
                return $node->hasAttribute('data-soon') ? 'soon' : ($node->getAttribute('href') !== '#' ? 'link' : null);
            }
        }

        return null;
    }

    private function assertLinksTo(TestResponse $result, string $skuCode): void
    {
        $this->assertStringContainsString('href="' . site_url('san-pham/' . $skuCode) . '"', $result->getBody(), $skuCode);
    }

    private function codes(string $path): array
    {
        return $this->column($this->json($path), 'sku_code');
    }

    private function column(array $data, string $key): array
    {
        return array_column($data['items'], $key);
    }

    private function assertNotFound(string $path): void
    {
        try {
            $result = $this->get($path);
        } catch (PageNotFoundException) {
            $this->addToAssertionCount(1);

            return;
        }
        $this->assertInstanceOf(TestResponse::class, $result);
        $result->assertStatus(404);
    }

    private static function runner()
    {
        $runner = service('migrations', null, Database::connect('tests'), false);

        return $runner->setNamespace('App')->setGroup('tests');
    }
}
