<?php

namespace App\Models;

use App\Libraries\CatalogFilter;
use CodeIgniter\Database\BaseBuilder;
use CodeIgniter\Database\BaseConnection;
use RuntimeException;

/**
 * Read-only queries for the public catalog. Only active SKUs of active products are visible.
 * Wholesale prices (b2b_prices) and per-farm stock are deliberately never selected here.
 */
final class CatalogModel
{
    private const COLUMNS = 's.id, s.sku_code, s.sale_unit, s.grade, s.unit_price, '
        . 'p.id AS product_id, p.name AS product_name, p.description, c.id AS category_id, c.name AS category_name';

    private const FIRST_IMAGE = '(SELECT pi.image_url FROM product_images pi WHERE pi.product_id = p.id '
        . 'ORDER BY pi.sort_order, pi.id LIMIT 1) AS image_url';

    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? db_connect();
    }

    /**
     * @return array{items: list<array>, pager: array{page: int, per_page: int, total: int, total_pages: int}}
     */
    public function search(array $filters, int $perPage = CatalogFilter::PER_PAGE): array
    {
        $total      = $this->filtered($filters)->select('p.id')->groupBy('p.id')->countAllResults();
        $totalPages = max(1, (int) ceil($total / $perPage));
        $page       = min(max(1, (int) $filters['page']), $totalPages);

        // Group only SKUs matching the filters. The cheapest matching SKU opens the detail page.
        $matching = $this->filtered($filters)->select(self::COLUMNS)->select(self::FIRST_IMAGE, false)
            ->select('ROW_NUMBER() OVER (PARTITION BY p.id ORDER BY s.unit_price, s.id) AS variant_rank', false)
            ->select('MAX(s.unit_price) OVER (PARTITION BY p.id) AS max_price', false)
            ->select('COUNT(*) OVER (PARTITION BY p.id) AS variant_count', false)
            ->select('MAX(s.id) OVER (PARTITION BY p.id) AS newest_sku_id', false);
        $builder = $this->db->newQuery()->fromSubquery($matching, 'matched')->where('variant_rank', 1);
        $this->applySort($builder, $filters['sort']);

        return [
            'items' => $this->rows($builder->limit($perPage, ($page - 1) * $perPage)),
            'pager' => ['page' => $page, 'per_page' => $perPage, 'total' => $total, 'total_pages' => $totalPages],
        ];
    }

    /** Categories that currently have at least one visible SKU. */
    public function categories(): array
    {
        $builder = $this->db->table('categories c')
            ->select('c.id, c.name, COUNT(s.id) AS sku_count')
            ->join('products p', 'p.category_id = c.id AND p.is_active = 1')
            ->join('skus s', 's.product_id = p.id AND s.is_active = 1')
            ->groupBy(['c.id', 'c.name'])
            ->orderBy('c.name');

        return $this->rows($builder);
    }

    /**
     * @return array{sku: array, images: list<string>, variants: list<array>}|null
     */
    public function findBySkuCode(string $skuCode): ?array
    {
        $builder = $this->filtered(CatalogFilter::defaults())->select(self::COLUMNS)->select(self::FIRST_IMAGE, false)
            ->where('s.sku_code', $skuCode)->limit(1);
        $sku = $this->rows($builder)[0] ?? null;
        if ($sku === null) {
            return null;
        }

        $images = $this->rows($this->db->table('product_images')->select('image_url')
            ->where('product_id', $sku['product_id'])->orderBy('sort_order')->orderBy('id'));

        $variants = $this->rows($this->db->table('skus')->select('sku_code, sale_unit, grade, unit_price')
            ->where('product_id', $sku['product_id'])->where('is_active', 1)
            ->orderBy('unit_price')->orderBy('id'));

        return ['sku' => $sku, 'images' => array_column($images, 'image_url'), 'variants' => $variants];
    }

    private function filtered(array $filters): BaseBuilder
    {
        $builder = $this->db->table('skus s')
            ->join('products p', 'p.id = s.product_id')
            ->join('categories c', 'c.id = p.category_id')
            ->where('s.is_active', 1)
            ->where('p.is_active', 1);

        if ($filters['q'] !== '') {
            // Query Builder appends ESCAPE '!' but does not escape wildcards in the value itself,
            // so escape them here; otherwise "%" or "_" would match the whole catalog.
            $term = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $filters['q']);
            $builder->groupStart()->like('p.name', $term)->orLike('s.sku_code', $term)->groupEnd();
        }
        if ($filters['category'] !== []) {
            $builder->whereIn('p.category_id', $filters['category']);
        }
        if ($filters['unit'] !== []) {
            $builder->whereIn('s.sale_unit', $filters['unit']);
        }
        if ($filters['min_price'] !== null) {
            $builder->where('s.unit_price >=', $filters['min_price']);
        }
        if ($filters['max_price'] !== null) {
            $builder->where('s.unit_price <=', $filters['max_price']);
        }

        return $builder;
    }

    private function applySort(BaseBuilder $builder, string $sort): void
    {
        match ($sort) {
            'price_asc'  => $builder->orderBy('unit_price', 'ASC')->orderBy('product_id', 'ASC'),
            'price_desc' => $builder->orderBy('unit_price', 'DESC')->orderBy('product_id', 'ASC'),
            'name'       => $builder->orderBy('product_name', 'ASC')->orderBy('product_id', 'ASC'),
            // 'featured' has no agreed rule yet (see CatalogFilter::SORTS) and falls back to newest.
            default      => $builder->orderBy('newest_sku_id', 'DESC')->orderBy('product_id', 'ASC'),
        };
    }

    private function rows(BaseBuilder $builder): array
    {
        $query = $builder->get();
        if ($query === false) {
            throw new RuntimeException('Catalog query failed.');
        }

        return $query->getResultArray();
    }
}
