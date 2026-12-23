<?php

namespace App\Controllers;

use App\Libraries\AdminStockService;
use App\Libraries\AuthService;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Database;
use InvalidArgumentException;
use Throwable;

/**
 * Farm-scoped stock management controller for FARM_ADMIN and SUPER_ADMIN.
 */
class AdminStockController extends BaseController
{
    public function index(): string
    {
        $auth = new AuthService();
        $user = $auth->currentUser();
        $db   = Database::connect();

        $farms = $auth->isSuperAdmin()
            ? $db->table('farms')->orderBy('id', 'ASC')->get()->getResultArray()
            : $db->table('farms')->where('id', (int) ($user['farm_id'] ?? 0))->get()->getResultArray();

        $allowedFarmIds = array_map(static fn (array $f): int => (int) $f['id'], $farms);
        $requestedFarm  = (int) ($this->request->getGet('farm_id') ?? 0);

        if ($requestedFarm > 0 && in_array($requestedFarm, $allowedFarmIds, true)) {
            $filterFarmIds = [$requestedFarm];
        } else {
            $filterFarmIds = $allowedFarmIds;
        }

        $stocks = [];
        if ($filterFarmIds !== []) {
            $stocks = $db->table('skus s')
                ->select('s.id AS sku_id, s.sku_code, s.sale_unit, s.grade, s.unit_price, s.is_active AS sku_active, p.name AS product_name, c.name AS category_name, f.id AS farm_id, f.name AS farm_name, COALESCE(fs.stock_quantity, 0) AS stock_quantity')
                ->join('products p', 'p.id = s.product_id')
                ->join('categories c', 'c.id = p.category_id')
                ->join('farms f', 'f.id IN (' . implode(',', $filterFarmIds) . ')', 'inner')
                ->join('farm_stocks fs', 'fs.sku_id = s.id AND fs.farm_id = f.id', 'left')
                ->orderBy('f.id', 'ASC')
                ->orderBy('s.sku_code', 'ASC')
                ->get()
                ->getResultArray();
        }

        $movements = [];
        if ($filterFarmIds !== []) {
            $movements = $db->table('stock_movements sm')
                ->select('sm.*, s.sku_code, f.name AS farm_name, u.full_name AS performer_name')
                ->join('skus s', 's.id = sm.sku_id')
                ->join('farms f', 'f.id = sm.farm_id')
                ->join('users u', 'u.id = sm.performed_by', 'left')
                ->whereIn('sm.farm_id', $filterFarmIds)
                ->orderBy('sm.id', 'DESC')
                ->limit(50)
                ->get()
                ->getResultArray();
        }

        return view('admin/stocks/index', [
            'user'           => $user,
            'farms'          => $farms,
            'selectedFarmId' => $requestedFarm,
            'stocks'         => $stocks,
            'movements'      => $movements,
        ]);
    }

    public function adjust(): ResponseInterface
    {
        $auth   = new AuthService();
        $user   = $auth->currentUser();
        $farmId = (int) $this->request->getPost('farm_id');
        $skuId  = (int) $this->request->getPost('sku_id');
        $delta  = (int) $this->request->getPost('quantity_delta');
        $reason = (string) $this->request->getPost('reason');
        $key    = (string) ($this->request->getPost('idempotency_key') ?? '');

        if (! $auth->canAccessFarm($farmId)) {
            $msg = 'Bạn không được phép điều chỉnh tồn kho ngoài trại được phân công.';
            if ($this->expectsJson()) {
                return $this->response->setStatusCode(403)->setJSON(['error' => $msg]);
            }

            return redirect()->back()->with('error', $msg);
        }

        try {
            $result = (new AdminStockService())->adjustStock(
                $farmId,
                $skuId,
                $delta,
                $reason,
                (int) ($user['id'] ?? 0),
                $key
            );

            if ($this->expectsJson()) {
                return $this->response->setJSON($result);
            }

            $msg = $result['idempotent_replay']
                ? 'Yêu cầu điều chỉnh đã được ghi nhận trước đó (không ghi lặp).'
                : sprintf('Đã điều chỉnh tồn kho (%+d), tồn mới: %d.', $result['quantity_delta'], $result['new_quantity']);

            return redirect()->to('/admin/stocks')->with('success', $msg);
        } catch (InvalidArgumentException $exception) {
            if ($this->expectsJson()) {
                return $this->response->setStatusCode(422)->setJSON(['error' => $exception->getMessage()]);
            }

            return redirect()->back()->withInput()->with('error', $exception->getMessage());
        } catch (Throwable $exception) {
            if ($this->expectsJson()) {
                return $this->response->setStatusCode(500)->setJSON(['error' => 'Lỗi hệ thống khi điều chỉnh tồn kho.']);
            }

            return redirect()->back()->with('error', 'Lỗi hệ thống khi điều chỉnh tồn kho.');
        }
    }

    private function expectsJson(): bool
    {
        return $this->request->isAJAX()
            || str_contains($this->request->getHeaderLine('Accept'), 'application/json');
    }
}
