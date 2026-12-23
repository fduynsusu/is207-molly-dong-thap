<?php

namespace App\Controllers;

use App\Libraries\OrderPrintService;
use CodeIgniter\Exceptions\PageNotFoundException;

/**
 * CODE-16 · F14 In đơn và phiếu chuẩn bị theo trại.
 *
 * - GET admin/orders/{id}/print: Admin tổng in toàn đơn (route chỉ SUPER_ADMIN).
 * - GET admin/orders/{id}/farms/{farm}/prep-sheet: phiếu chuẩn bị của một trại. Filter `farm_scope` chặn
 *   FARM_ADMIN xem trại khác (403); trại không có phân bổ hiện hành trong đơn → 404.
 */
class AdminPrintController extends BaseController
{
    public function order(int $orderId): string
    {
        $data = (new OrderPrintService())->fullOrder($orderId);
        if ($data === null) {
            throw PageNotFoundException::forPageNotFound('Không tìm thấy đơn hàng.');
        }

        $farms = [];
        foreach ($data['items'] as $item) {
            foreach ($item['sources'] as $source) {
                $farms[(int) $source['farm_id']] = (string) $source['farm_name'];
            }
        }
        ksort($farms);

        return view('admin/print/order', $data + [
            'title'       => 'In đơn ' . $data['order']['order_code'],
            'farms'       => $farms,
            'adminActive' => 'allocations',
            'adminCrumb'  => 'Vận hành  /  Điều phối đơn  /  Bản in ' . $data['order']['order_code'],
            'adminBack'   => [site_url('admin/allocations/' . $orderId), 'Đơn'],
        ]);
    }

    public function farmSheet(int $orderId, int $farmId): string
    {
        $data = (new OrderPrintService())->farmSheet($orderId, $farmId);
        if ($data === null) {
            throw PageNotFoundException::forPageNotFound('Trại không có phần hàng trong đơn này.');
        }

        return view('admin/print/farm', $data + [
            'title'       => 'Phiếu chuẩn bị ' . $data['order']['order_code'],
            'adminActive' => 'allocations',
            'adminCrumb'  => 'Vận hành  /  Đơn được giao  /  Phiếu chuẩn bị',
            'adminBack'   => [site_url('admin/allocations/' . $orderId), 'Đơn'],
        ]);
    }
}
