<?php

namespace App\Controllers;

use App\Libraries\AuthService;
use App\Libraries\FulfillmentService;
use App\Libraries\PaymentService;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Database;
use InvalidArgumentException;

/**
 * CODE-17: Admin operational fulfillment console (prepare, consolidate multi-farm, handover, delivered).
 */
class AdminFulfillmentController extends BaseController
{
    public function index(): string
    {
        $auth         = new AuthService();
        $user         = $auth->currentUser();
        $db           = Database::connect();
        $payments     = new PaymentService($db);
        $fulfillment  = new FulfillmentService($db, $payments);
        $statusFilter = trim((string) ($this->request->getGet('status') ?? ''));

        $validStatuses = ['PENDING_SOURCE', 'NEEDS_COORDINATION', 'SOURCE_CONFIRMED', 'PREPARING', 'HANDED_OVER', 'DELIVERED', 'CANCELLED'];

        if ($auth->isSuperAdmin()) {
            $builder = $db->table('orders o')
                ->select('o.*, f.name AS hub_farm_name')
                ->join('farms f', 'f.id = o.hub_farm_id', 'left')
                ->orderBy('o.id', 'DESC');
        } else {
            $farmId  = (int) ($user['farm_id'] ?? 0);
            $builder = $db->table('orders o')
                ->select('DISTINCT o.*, f.name AS hub_farm_name', false)
                ->join('order_items oi', 'oi.order_id = o.id')
                ->join('order_allocations oa', 'oa.order_item_id = oi.id AND oa.is_current = 1')
                ->join('farms f', 'f.id = o.hub_farm_id', 'left')
                ->where('oa.farm_id', $farmId)
                ->orderBy('o.id', 'DESC');
        }

        if ($statusFilter !== '' && in_array($statusFilter, $validStatuses, true)) {
            $builder->where('o.status', $statusFilter);
        }

        $orders = $builder->get()->getResultArray();
        foreach ($orders as &$order) {
            $allocs                 = $fulfillment->currentAllocations((int) $order['id']);
            $order['summary']       = $payments->summary($order);
            $order['consolidation'] = $fulfillment->consolidationProgress($allocs);
        }
        unset($order);

        return view('admin/fulfillment/index', [
            'title'         => 'Chuẩn bị & bàn giao đơn hàng',
            'adminActive'   => 'fulfillment',
            'adminCrumb'    => 'Vận hành   /   Chuẩn bị & giao hàng',
            'adminBack'     => [site_url('admin'), 'Tổng quan'],
            'user'          => $user,
            'orders'        => $orders,
            'statusFilter'  => $statusFilter,
            'validStatuses' => $validStatuses,
        ]);
    }

    public function show(int $orderId): ResponseInterface|string
    {
        $auth        = new AuthService();
        $user        = $auth->currentUser();
        $db          = Database::connect();
        $payments    = new PaymentService($db);
        $fulfillment = new FulfillmentService($db, $payments);

        $order = $db->table('orders o')
            ->select('o.*, f.name AS hub_farm_name')
            ->join('farms f', 'f.id = o.hub_farm_id', 'left')
            ->where('o.id', $orderId)
            ->get()
            ->getRowArray();

        if (! is_array($order)) {
            return $this->response->setStatusCode(404)->setBody('Không tìm thấy đơn hàng.');
        }

        $allocations = $fulfillment->currentAllocations($orderId);
        if (! $auth->isSuperAdmin()) {
            $farmId      = (int) ($user['farm_id'] ?? 0);
            $allocations = array_values(array_filter(
                $allocations,
                static fn (array $a): bool => (int) $a['farm_id'] === $farmId
            ));

            if ($allocations === []) {
                return $this->response->setStatusCode(403)->setBody(view('errors/html/error_403', [
                    'message' => 'Bạn không được phép truy cập đơn hàng ngoài phạm vi trại được phân công.',
                ]));
            }
        }

        return view('admin/fulfillment/show', [
            'title'         => 'Vận hành đơn ' . $order['order_code'],
            'adminActive'   => 'fulfillment',
            'adminCrumb'    => 'Vận hành   /   ' . $order['order_code'],
            'adminBack'     => [site_url('admin/fulfillment'), 'Danh sách vận hành'],
            'user'          => $user,
            'order'         => $order,
            'allocations'   => $allocations,
            'summary'       => $payments->summary($order),
            'consolidation' => $fulfillment->consolidationProgress($fulfillment->currentAllocations($orderId)),
        ]);
    }

    public function prepare(int $orderId): ResponseInterface|RedirectResponse
    {
        $user         = (new AuthService())->currentUser();
        $allocRaw     = $this->request->getPost('allocation_id');
        $allocationId = ($allocRaw !== null && $allocRaw !== '' && (int) $allocRaw > 0) ? (int) $allocRaw : null;

        try {
            $res = (new FulfillmentService())->markPreparing(
                $orderId,
                (int) ($user['id'] ?? 0),
                (string) ($user['role'] ?? ''),
                isset($user['farm_id']) ? (int) $user['farm_id'] : null,
                $allocationId
            );

            return redirect()->to('/admin/fulfillment/' . $orderId)->with('success', $res['message']);
        } catch (InvalidArgumentException $exception) {
            return $this->handleError($exception->getMessage());
        }
    }

    public function handover(int $orderId): ResponseInterface|RedirectResponse
    {
        $user = (new AuthService())->currentUser();

        try {
            $res = (new FulfillmentService())->handOver(
                $orderId,
                (int) ($user['id'] ?? 0),
                (string) ($user['role'] ?? ''),
                isset($user['farm_id']) ? (int) $user['farm_id'] : null
            );

            return redirect()->to('/admin/fulfillment/' . $orderId)->with('success', $res['message']);
        } catch (InvalidArgumentException $exception) {
            return $this->handleError($exception->getMessage());
        }
    }

    public function deliver(int $orderId): ResponseInterface|RedirectResponse
    {
        $user = (new AuthService())->currentUser();

        try {
            $res = (new FulfillmentService())->markDelivered(
                $orderId,
                (string) ($user['role'] ?? '')
            );

            return redirect()->to('/admin/fulfillment/' . $orderId)->with('success', $res['message']);
        } catch (InvalidArgumentException $exception) {
            return $this->handleError($exception->getMessage());
        }
    }

    private function handleError(string $message): ResponseInterface|RedirectResponse
    {
        if (
            str_contains($message, 'Từ chối thao tác chéo trại')
            || str_contains($message, 'Chỉ Admin tổng')
            || str_contains($message, 'chỉ do Admin tổng')
            || str_contains($message, 'không có quyền')
        ) {
            return $this->response->setStatusCode(403)->setBody(view('errors/html/error_403', [
                'message' => $message,
            ]));
        }

        return redirect()->back()->with('error', $message);
    }
}
