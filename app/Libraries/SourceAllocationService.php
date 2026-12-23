<?php

namespace App\Libraries;

use CodeIgniter\Database\BaseConnection;
use Config\AquaFish;
use Config\Database;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * CODE-12: Haversine distance calculation, nearest-sufficient single-farm auto-allocation,
 * and Super Admin multi-farm coordination with full allocation_changes history.
 */
class SourceAllocationService
{
    private BaseConnection $db;
    private AquaFish $config;

    public function __construct(?BaseConnection $db = null, ?AquaFish $config = null)
    {
        $this->db     = $db ?? Database::connect();
        $this->config = $config ?? config(AquaFish::class);
    }

    /**
     * Great-circle distance in kilometers using Haversine formula (R = 6,371 km).
     */
    public function haversineKm(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);

        $a = sin($dLat / 2) ** 2
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * (sin($dLng / 2) ** 2);

        $c = 2 * atan2(sqrt($a), sqrt(max(0.0, 1.0 - $a)));

        return $this->config->earthRadiusKm * $c;
    }

    /**
     * Simulated shipping fee: 30,000 VND for first 10 km + 3,000 VND per extra km (rounded up).
     */
    public function calculateEstimatedShippingFee(float $distanceKm): int
    {
        $extraKm = max(0, (int) ceil($distanceKm - $this->config->baseShippingDistanceKm));

        return $this->config->baseShippingFee + ($this->config->extraShippingFeePerKm * $extraKm);
    }

    /**
     * Propose initial source allocation for a newly created order (S1).
     *
     * @return array{status:string, reason:string, farm_id:?int, distance_km:?float, estimated_shipping_fee:int}
     */
    public function proposeInitialAllocation(int $orderId): array
    {
        $order = $this->db->table('orders')->where('id', $orderId)->get()->getRowArray();
        if (! is_array($order)) {
            throw new InvalidArgumentException('Không tìm thấy đơn hàng #' . $orderId . '.');
        }

        if ($order['status'] === 'CANCELLED') {
            throw new InvalidArgumentException(
                'Đơn đã hủy, không được điều phối lại.'
            );
        }

        $items = $this->db->table('order_items')->where('order_id', $orderId)->get()->getResultArray();
        if ($items === []) {
            throw new InvalidArgumentException('Đơn hàng không có dòng sản phẩm nào.');
        }

        // Unclear address (missing coordinates) -> NEEDS_COORDINATION for Super Admin review.
        if ($order['shipping_latitude'] === null || $order['shipping_longitude'] === null) {
            $this->db->table('orders')
                ->where('id', $orderId)
                ->where('status !=', 'CANCELLED')
                ->update([
                'status'          => 'NEEDS_COORDINATION',
                'allocation_type' => null,
                'hub_farm_id'     => null,
            ]);

            return [
                'status'                 => 'NEEDS_COORDINATION',
                'reason'                 => 'UNCLEAR_ADDRESS',
                'farm_id'                => null,
                'distance_km'            => null,
                'estimated_shipping_fee' => 0,
            ];
        }

        $shipLat = (float) $order['shipping_latitude'];
        $shipLng = (float) $order['shipping_longitude'];

        $farms = $this->db->table('farms')->where('is_active', 1)->get()->getResultArray();
        usort($farms, function (array $a, array $b) use ($shipLat, $shipLng): int {
            $distA = $this->haversineKm((float) $a['latitude'], (float) $a['longitude'], $shipLat, $shipLng);
            $distB = $this->haversineKm((float) $b['latitude'], (float) $b['longitude'], $shipLat, $shipLng);

            return $distA <=> $distB;
        });

        $chosenFarm     = null;
        $chosenDistance = null;

        foreach ($farms as $farm) {
            $farmId = (int) $farm['id'];
            if ($this->farmCoversAllItems($farmId, $items)) {
                $chosenFarm     = $farm;
                $chosenDistance = $this->haversineKm((float) $farm['latitude'], (float) $farm['longitude'], $shipLat, $shipLng);
                break;
            }
        }

        if ($chosenFarm === null) {
            $this->db->table('orders')
                ->where('id', $orderId)
                ->where('status !=', 'CANCELLED')
                ->update([
                'status'          => 'NEEDS_COORDINATION',
                'allocation_type' => null,
                'hub_farm_id'     => null,
            ]);

            return [
                'status'                 => 'NEEDS_COORDINATION',
                'reason'                 => 'NO_SINGLE_FARM_SUFFICIENT',
                'farm_id'                => null,
                'distance_km'            => null,
                'estimated_shipping_fee' => 0,
            ];
        }

        $chosenFarmId = (int) $chosenFarm['id'];
        $estimatedFee = $this->calculateEstimatedShippingFee((float) $chosenDistance);
        $now          = date('Y-m-d H:i:s');

        $this->db->transBegin();
        try {
            $lockedOrder = $this->db->query(
                'SELECT * FROM orders WHERE id = ? FOR UPDATE',
                [$orderId]
            )->getRowArray();

            if (
                ! $lockedOrder
                || $lockedOrder['status'] === 'CANCELLED'
                || $lockedOrder['stock_deducted_at'] !== null
            ) {
                throw new InvalidArgumentException(
                    'Đơn không còn đủ điều kiện điều phối.'
                );
            }

            $this->retireCurrentAllocations($items);

            $this->db->table('allocation_changes')->insert([
                'order_id'   => $orderId,
                'changed_by' => null,
                'reason'     => 'Đề xuất tự động trại gần nhất đủ toàn đơn',
                'created_at' => $now,
            ]);
            $changeId = (int) $this->db->insertID();

            foreach ($items as $item) {
                $this->db->table('order_allocations')->insert([
                    'order_item_id'        => (int) $item['id'],
                    'farm_id'              => $chosenFarmId,
                    'quantity'             => (int) $item['quantity'],
                    'allocation_change_id' => $changeId,
                    'source_status'        => 'ASSIGNED',
                    'confirmed_at'         => null,
                    'is_current'           => 1,
                    'created_at'           => $now,
                ]);
            }

            $this->db->table('orders')->where('id', $orderId)->update([
                'status'              => 'PENDING_SOURCE',
                'allocation_type'     => 'SINGLE',
                'hub_farm_id'         => null,
                'shipping_fee'        => number_format((float) $estimatedFee, 2, '.', ''),
                'shipping_fee_status' => 'ESTIMATED',
            ]);

            if ($this->db->transStatus() === false || $this->db->transCommit() === false) {
                throw new RuntimeException('Không thể lưu phương án đề xuất trại.');
            }

            return [
                'status'                 => 'PENDING_SOURCE',
                'reason'                 => 'SINGLE_FARM_FOUND',
                'farm_id'                => $chosenFarmId,
                'distance_km'            => round((float) $chosenDistance, 2),
                'estimated_shipping_fee' => $estimatedFee,
            ];
        } catch (Throwable $exception) {
            $this->db->transRollback();
            throw $exception;
        }
    }

    /**
     * Super Admin assigns or changes per-SKU/per-farm allocations (S2, before stock deduction).
     *
     * @param array<int, array<int, int>> $allocationsByItem [order_item_id => [farm_id => quantity]]
     *
     * @return array{order_id:int, allocation_type:string, hub_farm_id:?int, allocation_change_id:int}
     */
    public function coordinateOrder(
        int $orderId,
        array $allocationsByItem,
        ?int $hubFarmId,
        int $adminId,
        string $reason
    ): array {
        $cleanReason = trim($reason);
        if ($cleanReason === '') {
            throw new InvalidArgumentException('Vui lòng nhập lý do điều phối / đổi nguồn.');
        }

        $order = $this->db->table('orders')->where('id', $orderId)->get()->getRowArray();
        if (! is_array($order)) {
            throw new InvalidArgumentException('Không tìm thấy đơn hàng #' . $orderId . '.');
        }

        if ($order['status'] === 'CANCELLED') {
            throw new InvalidArgumentException(
                'Đơn đã hủy, không được điều phối lại.'
            );
        }

        if ($order['stock_deducted_at'] !== null) {
            throw new InvalidArgumentException('Đơn đã trừ tồn kho, không thể điều phối trực tiếp (phải qua luồng ngoại lệ sau trừ tồn).');
        }

        $items = $this->db->table('order_items')->where('order_id', $orderId)->get()->getResultArray();
        if ($items === []) {
            throw new InvalidArgumentException('Đơn hàng không có dòng sản phẩm.');
        }

        $activeFarms = [];
        foreach ($this->db->table('farms')->where('is_active', 1)->get()->getResultArray() as $f) {
            $activeFarms[(int) $f['id']] = $f;
        }

        $distinctFarmIds = [];
        $normalizedLines = [];

        foreach ($items as $item) {
            $itemId      = (int) $item['id'];
            $skuId       = (int) $item['sku_id'];
            $orderedQty  = (int) $item['quantity'];
            $farmMap     = $allocationsByItem[$itemId] ?? [];
            $sumForItem  = 0;

            foreach ($farmMap as $farmId => $qty) {
                $farmId = (int) $farmId;
                $qty    = (int) $qty;
                if ($qty <= 0) {
                    continue;
                }
                if (! isset($activeFarms[$farmId])) {
                    throw new InvalidArgumentException("Trại #{$farmId} không tồn tại hoặc đang ngừng hoạt động.");
                }

                $stockRow = $this->db->table('farm_stocks')
                    ->where(['farm_id' => $farmId, 'sku_id' => $skuId])
                    ->get()
                    ->getRowArray();
                $available = is_array($stockRow) ? (int) $stockRow['stock_quantity'] : 0;

                if ($available < $qty) {
                    throw new InvalidArgumentException(
                        sprintf('Trại #%d chỉ còn %d cho SKU #%d (cần %d).', $farmId, $available, $skuId, $qty)
                    );
                }

                $sumForItem += $qty;
                $distinctFarmIds[$farmId] = true;
                $normalizedLines[] = [
                    'order_item_id' => $itemId,
                    'farm_id'       => $farmId,
                    'quantity'      => $qty,
                ];
            }

            if ($sumForItem !== $orderedQty) {
                throw new InvalidArgumentException(
                    sprintf('Tổng phân bổ cho dòng #%d (%d) phải khớp số lượng đặt (%d).', $itemId, $sumForItem, $orderedQty)
                );
            }
        }

        $farmCount      = count($distinctFarmIds);
        $allocationType = $farmCount > 1 ? 'MULTI' : 'SINGLE';

        if ($allocationType === 'MULTI') {
            if ($hubFarmId === null || ! isset($activeFarms[$hubFarmId])) {
                throw new InvalidArgumentException('Đơn gom nhiều trại bắt buộc chọn trại đầu mối hợp lệ.');
            }
        } else {
            $hubFarmId = null;
        }

        $now = date('Y-m-d H:i:s');
        $this->db->transBegin();
        try {
            $lockedOrder = $this->db->query(
                'SELECT * FROM orders WHERE id = ? FOR UPDATE',
                [$orderId]
            )->getRowArray();

            if (
                ! $lockedOrder
                || $lockedOrder['status'] === 'CANCELLED'
                || $lockedOrder['stock_deducted_at'] !== null
            ) {
                throw new InvalidArgumentException(
                    'Đơn không còn đủ điều kiện điều phối.'
                );
            }

            $this->retireCurrentAllocations($items);

            $this->db->table('allocation_changes')->insert([
                'order_id'   => $orderId,
                'changed_by' => $adminId > 0 ? $adminId : null,
                'reason'     => mb_substr($cleanReason, 0, 500),
                'created_at' => $now,
            ]);
            $changeId = (int) $this->db->insertID();

            foreach ($normalizedLines as $line) {
                $this->db->table('order_allocations')->insert([
                    'order_item_id'        => $line['order_item_id'],
                    'farm_id'              => $line['farm_id'],
                    'quantity'             => $line['quantity'],
                    'allocation_change_id' => $changeId,
                    'source_status'        => 'ASSIGNED',
                    'confirmed_at'         => null,
                    'is_current'           => 1,
                    'created_at'           => $now,
                ]);
            }

            $this->db->table('orders')->where('id', $orderId)->update([
                'status'          => 'PENDING_SOURCE',
                'allocation_type' => $allocationType,
                'hub_farm_id'     => $hubFarmId,
            ]);

            if ($this->db->transStatus() === false || $this->db->transCommit() === false) {
                throw new RuntimeException('Không thể lưu phương án điều phối.');
            }

            return [
                'order_id'             => $orderId,
                'allocation_type'      => $allocationType,
                'hub_farm_id'          => $hubFarmId,
                'allocation_change_id' => $changeId,
            ];
        } catch (Throwable $exception) {
            $this->db->transRollback();
            throw $exception;
        }
    }

    /**
     * @param list<array<string, mixed>> $items
     */
    private function farmCoversAllItems(int $farmId, array $items): bool
    {
        foreach ($items as $item) {
            $stockRow = $this->db->table('farm_stocks')
                ->where(['farm_id' => $farmId, 'sku_id' => (int) $item['sku_id']])
                ->get()
                ->getRowArray();

            $available = is_array($stockRow) ? (int) $stockRow['stock_quantity'] : 0;
            if ($available < (int) $item['quantity']) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param list<array<string, mixed>> $items
     */
    private function retireCurrentAllocations(array $items): void
    {
        $itemIds = array_map(static fn (array $it): int => (int) $it['id'], $items);
        if ($itemIds !== []) {
            $this->db->table('order_allocations')
                ->whereIn('order_item_id', $itemIds)
                ->where('is_current', 1)
                ->update(['is_current' => 0]);
        }
    }
}
