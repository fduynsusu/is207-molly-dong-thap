<?php

namespace App\Controllers;

use App\Libraries\AuthService;
use App\Libraries\OrderLookupService;
use CodeIgniter\Exceptions\PageNotFoundException;

class CustomerOrderController extends BaseController
{
    // Hiển thị lịch sử đơn hàng
    public function index()
    {
        $this->disableCache();

        $auth = new AuthService();
        $user = $auth->currentUser();

        if ($user === null) {
            return redirect()->to(site_url('login'));
        }

        if ($user['role'] !== 'CUSTOMER') {
            return $this->response
                ->setStatusCode(403)
                ->setBody('Bạn không có quyền truy cập.');
        }

        $service = new OrderLookupService();

        $orders = $service->getCustomerOrders(
            (int) $user['id']
        );

        return view('orders/history', [
            'orders' => $orders,
        ]);
    }

    // Hiển thị chi tiết đơn hàng
    public function detail(string $orderCode)
    {
        $this->disableCache();

        $auth = new AuthService();
        $user = $auth->currentUser();

        if ($user === null) {
            return redirect()->to(site_url('login'));
        }

        if ($user['role'] !== 'CUSTOMER') {
            return $this->response
                ->setStatusCode(403)
                ->setBody('Bạn không có quyền truy cập.');
        }

        $service = new OrderLookupService();

        $order = $service->getCustomerOrder(
            (int) $user['id'],
            $orderCode
        );

        if ($order === null) {
            throw PageNotFoundException::forPageNotFound(
                'Không tìm thấy đơn hàng.'
            );
        }

        return view('orders/detail', [
            'order' => $order,
            'isGuest' => false,
        ]);
    }

    // Không lưu cache thông tin đơn hàng
    private function disableCache(): void
    {
        $this->response->setHeader(
            'Cache-Control',
            'no-store, private, max-age=0'
        );

        $this->response->setHeader(
            'Pragma',
            'no-cache'
        );
    }
}
