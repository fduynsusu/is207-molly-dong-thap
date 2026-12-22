<?php

namespace App\Controllers;

use App\Libraries\AuthService;
use App\Libraries\SourceAllocationService;
use App\Libraries\SourceConfirmationService;
use App\Libraries\TransactionEmailService;
use App\Libraries\AdminNotificationService;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Database;
use InvalidArgumentException;

/**
 * CODE-12: Admin controller for viewing source allocations (farm-scoped for FARM_ADMIN)
 * and coordinating multi-farm / source-change plans (SUPER_ADMIN only).
 */
class AdminAllocationController extends BaseController
{
    public function index(): string
    {
        $auth = new AuthService();
        $user = $auth->currentUser();
        $db   = Database::connect();

        if ($auth->isSuperAdmin()) {
            $orders = $db->table('orders o')
                ->select('o.*, f.name AS hub_farm_name')
                ->join('farms f', 'f.id = o.hub_farm_id', 'left')
                ->orderBy('o.id', 'DESC')
                ->get()
                ->getResultArray();
        } else {
            $farmId = (int) ($user['farm_id'] ?? 0);
            $orders = $db->table('orders o')
                ->select('DISTINCT o.*, f.name AS hub_farm_name', false)
                ->join('order_items oi', 'oi.order_id = o.id')
                ->join('order_allocations oa', 'oa.order_item_id = oi.id AND oa.is_current = 1')
                ->join('farms f', 'f.id = o.hub_farm_id', 'left')
                ->where('oa.farm_id', $farmId)
                ->orderBy('o.id', 'DESC')
                ->get()
                ->getResultArray();
        }

        return view('admin/allocations/index', [
            'user'   => $user,
            'orders' => $orders,
        ]);
    }

    public function show(int $orderId): ResponseInterface|string
    {
        $auth  = new AuthService();
        $user  = $auth->currentUser();
        $db    = Database::connect();
        $order = $db->table('orders')->where('id', $orderId)->get()->getRowArray();

        if (! is_array($order)) {
            return $this->response->setStatusCode(404)->setBody('Không tìm thấy đơn hàng.');
        }

        $items = $db->table('order_items oi')
            ->select('oi.*, (SELECT pi.image_url FROM product_images pi WHERE pi.product_id = s.product_id ORDER BY pi.sort_order ASC, pi.id ASC LIMIT 1) AS image_url')
            ->join('skus s', 's.id = oi.sku_id', 'left')
            ->where('oi.order_id', $orderId)
            ->get()
            ->getResultArray();

        $allocBuilder = $db->table('order_allocations oa')
            ->select('oa.*, oi.sku_id, oi.sku_code_snapshot, f.name AS farm_name, (SELECT pi.image_url FROM product_images pi WHERE pi.product_id = s.product_id ORDER BY pi.sort_order ASC, pi.id ASC LIMIT 1) AS image_url')
            ->join('order_items oi', 'oi.id = oa.order_item_id')
            ->join('skus s', 's.id = oi.sku_id', 'left')
            ->join('farms f', 'f.id = oa.farm_id')
            ->where('oi.order_id', $orderId)
            ->where('oa.is_current', 1);

        if (! $auth->isSuperAdmin()) {
            $farmId = (int) ($user['farm_id'] ?? 0);
            $allocBuilder->where('oa.farm_id', $farmId);
            $currentAllocations = $allocBuilder->get()->getResultArray();

            if ($currentAllocations === []) {
                return $this->response->setStatusCode(403)->setBody(view('errors/html/error_403', [
                    'message' => 'Bạn không được phép xem đơn hàng ngoài phạm vi trại được phân công.',
                ]));
            }
        } else {
            $currentAllocations = $allocBuilder->get()->getResultArray();
        }

        $farms = $db->table('farms')->where('is_active', 1)->orderBy('id', 'ASC')->get()->getResultArray();

        $stockMatrix = [];
        foreach ($items as $item) {
            $skuId = (int) $item['sku_id'];
            foreach ($farms as $farm) {
                $fId = (int) $farm['id'];
                $row = $db->table('farm_stocks')->where(['farm_id' => $fId, 'sku_id' => $skuId])->get()->getRowArray();
                $stockMatrix[$skuId][$fId] = is_array($row) ? (int) $row['stock_quantity'] : 0;
            }
        }

        $changes = $db->table('allocation_changes ac')
            ->select('ac.*, u.full_name AS actor_name')
            ->join('users u', 'u.id = ac.changed_by', 'left')
            ->where('ac.order_id', $orderId)
            ->orderBy('ac.id', 'DESC')
            ->get()
            ->getResultArray();

        return view('admin/allocations/show', [
            'user'               => $user,
            'order'              => $order,
            'items'              => $items,
            'currentAllocations' => $currentAllocations,
            'farms'              => $farms,
            'stockMatrix'        => $stockMatrix,
            'changes'            => $changes,
        ]);
    }

    public function coordinate(int $orderId): RedirectResponse
    {
        $user         = (new AuthService())->currentUser();
        $allocRaw     = $this->request->getPost('alloc');
        $hubFarmRaw   = $this->request->getPost('hub_farm_id');
        $reason       = (string) ($this->request->getPost('reason') ?? '');
        $hubFarmId    = ($hubFarmRaw !== null && $hubFarmRaw !== '' && (int) $hubFarmRaw > 0) ? (int) $hubFarmRaw : null;
        $allocations  = [];

        if (is_array($allocRaw)) {
            foreach ($allocRaw as $itemId => $farmMap) {
                if (! is_array($farmMap)) {
                    continue;
                }
                foreach ($farmMap as $farmId => $qty) {
                    $allocations[(int) $itemId][(int) $farmId] = (int) $qty;
                }
            }
        }

        try {
            $res = (new SourceAllocationService())->coordinateOrder(
                $orderId,
                $allocations,
                $hubFarmId,
                (int) ($user['id'] ?? 0),
                $reason
            );

            (new AdminNotificationService())->publishOrderEvent(
                $orderId,
                'ALLOCATION_UPDATED',
                'Phương án điều phối nguồn hàng đã được cập nhật.'
            );

            return redirect()->to('/admin/allocations/' . $orderId)->with(
                'success',
                "Đã lưu phương án điều phối ({$res['allocation_type']}) cho đơn #{$orderId}."
            );
        } catch (InvalidArgumentException $exception) {
            return redirect()->back()->withInput()->with('error', $exception->getMessage());
        }
    }

    public function confirm(int $orderId): RedirectResponse
    {
        $user = (new AuthService())->currentUser();

        try {
            $res = (new SourceConfirmationService())->confirmAndDeduct(
                $orderId,
                (int) ($user['id'] ?? 0),
                (string) ($user['role'] ?? ''),
                isset($user['farm_id']) ? (int) $user['farm_id'] : null
            );

            $flashKey = $res['confirmed'] ? 'success' : 'error';
            if ($res['confirmed']) {
                // The source transaction has committed. SMTP runs separately in the dispatcher.
                try {
                    (new TransactionEmailService())->recordOrder($orderId);
                } catch (\Throwable) {
                    // The dispatcher can rediscover the committed status.
                    log_message('error', 'CODE-19 could not record source confirmation for order #{id}.', ['id' => $orderId]);
                }

                (new AdminNotificationService())->publishOrderEvent(
                    $orderId,
                    'SOURCE_CONFIRMED',
                    'Nguồn hàng đã được xác nhận và trừ tồn thành công.'
                );
            }

            return redirect()->to('/admin/allocations/' . $orderId)->with($flashKey, $res['reason']);
        } catch (InvalidArgumentException $exception) {
            return redirect()->back()->with('error', $exception->getMessage());
        }
    }

    public function reject(int $orderId): RedirectResponse
    {
        $auth   = new AuthService();
        $user   = $auth->currentUser();
        $farmId = (int) ($user['farm_id'] ?? 0);
        $reason = (string) ($this->request->getPost('reason') ?? '');

        if ($auth->isSuperAdmin()) {
            $farmId = (int) ($this->request->getPost('farm_id') ?? 0);
        }

        try {
            (new SourceConfirmationService())->rejectSourceBeforeDeduction(
                $orderId,
                (int) ($user['id'] ?? 0),
                $farmId,
                $reason
            );

            (new AdminNotificationService())->publishOrderEvent(
                $orderId,
                'SOURCE_REJECTED',
                'Nguồn hàng bị từ chối và đơn cần được điều phối lại.'
            );

            return redirect()->to('/admin/allocations/' . $orderId)->with('success', 'Đã từ chối nguồn và chuyển đơn về NEEDS_COORDINATION.');
        } catch (InvalidArgumentException $exception) {
            return redirect()->back()->with('error', $exception->getMessage());
        }
    }

    public function exceptionChange(int $orderId): RedirectResponse
    {
        $user        = (new AuthService())->currentUser();
        $allocRaw    = $this->request->getPost('alloc');
        $hubFarmRaw  = $this->request->getPost('hub_farm_id');
        $reason      = (string) ($this->request->getPost('reason') ?? '');
        $hubFarmId   = ($hubFarmRaw !== null && $hubFarmRaw !== '' && (int) $hubFarmRaw > 0) ? (int) $hubFarmRaw : null;
        $allocations = [];

        if (is_array($allocRaw)) {
            foreach ($allocRaw as $itemId => $farmMap) {
                if (! is_array($farmMap)) {
                    continue;
                }
                foreach ($farmMap as $farmId => $qty) {
                    $allocations[(int) $itemId][(int) $farmId] = (int) $qty;
                }
            }
        }

        try {
            $res = (new SourceConfirmationService())->changeSourceAfterDeduction(
                $orderId,
                $allocations,
                $hubFarmId,
                (int) ($user['id'] ?? 0),
                $reason
            );

            (new AdminNotificationService())->publishOrderEvent(
                $orderId,
                'SOURCE_EXCEPTION_CHANGED',
                'Nguồn hàng ngoại lệ sau trừ tồn đã được cập nhật.'
            );

            return redirect()->to('/admin/allocations/' . $orderId)->with(
                'success',
                "Đã đổi nguồn ngoại lệ sau trừ tồn ({$res['allocation_type']}) cho đơn #{$orderId}."
            );
        } catch (InvalidArgumentException $exception) {
            return redirect()->back()->withInput()->with('error', $exception->getMessage());
        }
    }
}
