<?php

namespace App\Controllers;

use App\Libraries\OrderLookupService;
use App\Libraries\OrderRateLimitService;
use App\Libraries\OrderResendService;
use Throwable;

class OrderLookupController extends BaseController
{
    private const LOOKUP_MESSAGE =
        'Không thể tra cứu đơn hàng. Vui lòng kiểm tra thông tin hoặc thử lại sau.';

    private const RESEND_MESSAGE =
        'Nếu thông tin cung cấp phù hợp với đơn hàng, mã tra cứu mới sẽ được gửi đến email của bạn.';

    // Hiển thị form tra cứu đơn hàng
    public function index()
    {
        $this->disableCache();

        return view('orders/lookup', [
            'message' => '',
        ]);
    }

    // Xử lý tra cứu đơn hàng Guest
    public function lookup()
    {
        $this->disableCache();

        $orderCode = $this->request->getPost('order_code');
        $secret = $this->request->getPost('secret');

        $orderCode = is_string($orderCode)
            ? trim($orderCode) : '';

        $secret = is_string($secret)
            ? trim($secret) : '';

        $order = null;

        try {
            $service = new OrderLookupService();
            $rateLimit = new OrderRateLimitService();

            $order = $rateLimit->attemptLookup(
                $this->request->getIPAddress(),
                function () use ($service, $orderCode, $secret) {
                    if (
                        $orderCode === ''
                        || strlen($orderCode) > 32
                        || $secret === ''
                        || strlen($secret) > 128
                    ) {
                        return null;
                    }

                    return $service->lookupGuest(
                        $orderCode,
                        $secret
                    );
                }
            );

        } catch (Throwable $exception) {
            log_message('error', 'Guest order lookup failed.');
        }

        if ($order === null) {
            return view('orders/lookup', [
                'message' => self::LOOKUP_MESSAGE,
            ]);
        }

        return view('orders/detail', [
            'order' => $order,
            'isGuest' => true,
        ]);
    }

    // Hiển thị form cấp lại mã
    public function resendForm()
    {
        $this->disableCache();

        return view('orders/resend', [
            'message' => '',
        ]);
    }

    // Xử lý yêu cầu cấp lại mã
    public function resend()
    {
        $this->disableCache();

        $orderCode = $this->request->getPost('order_code');
        $email = $this->request->getPost('email');

        $orderCode = is_string($orderCode)
            ? trim($orderCode) : '';

        $email = is_string($email)
            ? trim($email) : '';

        try {
            $service = new OrderResendService();

            $service->resend(
                $orderCode,
                $email,
                $this->request->getIPAddress()
            );

        } catch (Throwable $exception) {
            log_message('error', 'Order resend request failed.');
        }

        return view('orders/resend', [
            'message' => self::RESEND_MESSAGE,
        ]);
    }

    // Không lưu cache các trang chứa thông tin đơn hàng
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
