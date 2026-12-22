<?php

namespace App\Controllers;

use App\Libraries\CatalogFilter;
use App\Models\CatalogModel;
use CodeIgniter\Exceptions\PageNotFoundException;

class Catalog extends BaseController
{
    protected $helpers = ['url', 'catalog'];

    /** First page is rendered on the server; catalog.js takes over via /api/catalog. */
    public function index(): string
    {
        $filters = CatalogFilter::parse(
            $this->request->getGet() ?? []
        )['filters'];

        $model = new CatalogModel();
        $result = $model->search($filters);

        $filters['page'] = $result['pager']['page'];

        return view('catalog/index', [
            'title'       => 'Khám phá cá cảnh',
            'headerQuery' => $filters['q'],
            'filters'     => $filters,
            'items'       => array_map('catalog_item', $result['items']),
            'pager'       => $result['pager'],
            'categories'  => $model->categories(),
        ]);
    }

    public function show(string $skuCode): string
    {
        $model = new CatalogModel();
        $detail = $model->findBySkuCode($skuCode);

        if ($detail === null) {
            throw PageNotFoundException::forPageNotFound(
                'Không tìm thấy sản phẩm hoặc sản phẩm đã ngừng bán.'
            );
        }

        $item = catalog_item($detail['sku']);

        return view('catalog/show', [
            'title'       => $item['product_name'] . ' (' . $item['sale_unit_label'] . ')',
            'item'        => $item,
            'skuId'       => (int) $detail['sku']['id'],
            'description' => (string) $detail['sku']['description'],
            'categoryId'  => (int) $detail['sku']['category_id'],
            'images'      => array_values(
                array_filter(
                    array_map('catalog_image_url', $detail['images'])
                )
            ),
            'variants'    => $detail['variants'],
            'categories'  => $model->categories(),
        ]);
    }
}
