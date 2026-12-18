<?php

namespace App\Controllers\Api;

use App\Controllers\BaseController;
use App\Libraries\CatalogFilter;
use App\Models\CatalogModel;
use CodeIgniter\HTTP\ResponseInterface;
use Throwable;

/**
 * GET /api/catalog — JSON for the Ajax catalog. Parameters: q, category[] , unit[], price
 * (preset) or min_price/max_price, sort, page. Invalid input → 422; database failure → 503 without internal details.
 */
class Catalog extends BaseController
{
    protected $helpers = ['url', 'catalog'];

    public function index(): ResponseInterface
    {
        $this->response->setHeader('Cache-Control', 'no-store');
        ['filters' => $filters, 'errors' => $errors] = CatalogFilter::parse($this->request->getGet() ?? []);

        if ($errors !== []) {
            return $this->response->setStatusCode(422)
                ->setJSON(['message' => 'Bộ lọc không hợp lệ.', 'errors' => $errors]);
        }

        try {
            $result = (new CatalogModel())->search($filters);
        } catch (Throwable $exception) {
            log_message('error', 'Catalog API failed: {message}', ['message' => $exception->getMessage()]);

            return $this->response->setStatusCode(503)
                ->setJSON(['message' => 'Không tải được danh sách sản phẩm. Vui lòng thử lại.']);
        }
        $filters['page'] = $result['pager']['page'];

        return $this->response->setJSON([
            'items'   => array_map('catalog_item', $result['items']),
            'pager'   => $result['pager'],
            'filters' => $filters,
        ]);
    }
}
