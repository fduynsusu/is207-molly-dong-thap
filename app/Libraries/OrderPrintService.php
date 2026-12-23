<?php

namespace App\Libraries;

use CodeIgniter\Database\BaseConnection;
use Config\Database;

/**
 * CODE-16 · Dữ liệu cho màn in F14 (Figma MH16-A · Bản in đơn hàng, MH16-B · Phiếu chuẩn bị theo trại).
 *
 * - Bản in toàn đơn (Admin tổng): mọi dòng SKU, nguồn từng trại, ưu đãi / phí giao / cọc / còn lại lấy từ CODE-13.
 * - Phiếu trại: chỉ các phân bổ hiện hành (`is_current = 1`) của đúng một trại; trại đầu mối của đơn gom
 *   thấy thêm phần cần tiếp nhận từ trại khác. Phiếu trại không có tiền và thông tin người nhận.
 * Chỉ đọc, không đổi trạng thái đơn.
 */
class OrderPrintService
{
    /** Trạng thái đã đủ điều kiện chuẩn bị hàng (nguồn xác nhận + cọc đủ, mục 4.5 báo cáo). */
    public const READY_STATUSES = ['PREPARING', 'HANDED_OVER', 'DELIVERED'];

    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? Database::connect();
    }

    /**
     * MH16-A: toàn đơn. Trả null khi không có đơn.
     *
     * @return array{order: array<string, mixed>, items: list<array<string, mixed>>, lead_farm: ?string, summary: array<string, mixed>, ready: bool}|null
     */
    public function fullOrder(int $orderId): ?array
    {
        $order = $this->db->table('orders')->where('id', $orderId)->get()->getRowArray();
        if (! is_array($order)) {
            return null;
        }

        $items = $this->db->table('order_items')->where('order_id', $orderId)->orderBy('id')->get()->getResultArray();
        $byItem = [];
        foreach ($this->allocations($orderId) as $row) {
            $byItem[(int) $row['order_item_id']][] = $row;
        }
        foreach ($items as &$item) {
            $item['sources'] = $byItem[(int) $item['id']] ?? [];
        }
        unset($item);

        return [
            'order'     => $order,
            'items'     => $items,
            'lead_farm' => $this->leadFarmName($order, $byItem),
            'summary'   => (new PaymentService($this->db))->summary($order),
            'ready'     => in_array($order['status'], self::READY_STATUSES, true),
        ];
    }

    /**
     * MH16-B: phần được giao cho một trại. Trả null khi đơn không tồn tại, đã hủy, hoặc trại không có phân bổ hiện hành
     * (Admin trại không được biết đơn ngoài phạm vi của mình).
     *
     * @return array{order: array<string, mixed>, farm: array<string, mixed>, lines: list<array<string, mixed>>, inbound: list<array<string, mixed>>, hub_farm: ?array<string, mixed>, is_hub: bool, ready: bool}|null
     */
    public function farmSheet(int $orderId, int $farmId): ?array
    {
        $order = $this->db->table('orders')->where('id', $orderId)->get()->getRowArray();
        if (! is_array($order) || $order['status'] === 'CANCELLED') {
            return null;
        }

        $lines   = [];
        $inbound = [];
        foreach ($this->allocations($orderId) as $row) {
            if ((int) $row['farm_id'] === $farmId) {
                $lines[] = $row;
            } else {
                $inbound[] = $row;
            }
        }
        if ($lines === []) {
            return null;
        }

        $farm   = $this->db->table('farms')->select('id, name, address')->where('id', $farmId)->get()->getRowArray();
        $multi  = $order['allocation_type'] === 'MULTI' && $order['hub_farm_id'] !== null;
        $isHub  = $multi && (int) $order['hub_farm_id'] === $farmId;
        $hub    = $multi && ! $isHub
            ? $this->db->table('farms')->select('id, name, address')->where('id', (int) $order['hub_farm_id'])->get()->getRowArray()
            : null;

        // Chỉ lộ "phần đầu mối cần tiếp nhận" cho chính trại đầu mối; trại vệ tinh chỉ biết nơi bàn giao.
        $order = array_intersect_key($order, array_flip([
            'id', 'order_code', 'status', 'allocation_type', 'hub_farm_id', 'stock_deducted_at', 'handed_over_at', 'created_at',
        ]));

        return [
            'order'    => $order,
            'farm'     => $farm,
            'lines'    => $lines,
            'inbound'  => $isHub ? $inbound : [],
            'hub_farm' => is_array($hub) ? $hub : null,
            'is_hub'   => $isHub,
            'ready'    => in_array($order['status'], self::READY_STATUSES, true),
        ];
    }

    /**
     * Phân bổ hiện hành kèm dữ liệu SKU đã chụp lúc đặt.
     *
     * @return list<array<string, mixed>>
     */
    private function allocations(int $orderId): array
    {
        return $this->db->table('order_allocations oa')
            ->select('oa.id, oa.order_item_id, oa.farm_id, oa.quantity, oa.source_status, oa.confirmed_at, f.name AS farm_name,
                oi.sku_code_snapshot, oi.product_name_snapshot, oi.sale_unit_snapshot, oi.grade_snapshot')
            ->join('order_items oi', 'oi.id = oa.order_item_id')
            ->join('farms f', 'f.id = oa.farm_id')
            ->where('oi.order_id', $orderId)
            ->where('oa.is_current', 1)
            ->orderBy('oi.id')->orderBy('oa.farm_id')
            ->get()->getResultArray();
    }

    /**
     * Trại đầu mối: MULTI → `hub_farm_id`; SINGLE → trại duy nhất có phân bổ; chưa có phương án → null.
     *
     * @param array<string, mixed>                    $order
     * @param array<int, list<array<string, mixed>>> $byItem
     */
    private function leadFarmName(array $order, array $byItem): ?string
    {
        if ($order['hub_farm_id'] !== null) {
            $hub = $this->db->table('farms')->select('name')->where('id', (int) $order['hub_farm_id'])->get()->getRowArray();

            return is_array($hub) ? (string) $hub['name'] : null;
        }

        $names = [];
        foreach ($byItem as $rows) {
            foreach ($rows as $row) {
                $names[(string) $row['farm_name']] = true;
            }
        }

        return count($names) === 1 ? (string) array_key_first($names) : null;
    }
}
