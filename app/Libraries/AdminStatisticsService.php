<?php

namespace App\Libraries;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\BaseBuilder;
use DateTimeImmutable;
use InvalidArgumentException;
use RuntimeException;

class AdminStatisticsService
{
    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? db_connect();
    }

    public function summary(
        int $actorId,
        ?string $from = null,
        ?string $to = null
    ): array {
        $actor = $this->db->table('users')
            ->where('id', $actorId)
            ->where('is_active', 1)
            ->get()
            ->getRowArray();

        if (
            ! $actor
            || ! in_array(
                $actor['role'],
                ['SUPER_ADMIN', 'FARM_ADMIN'],
                true
            )
        ) {
            throw new InvalidArgumentException(
                'Không có quyền xem thống kê.'
            );
        }

        $from = $this->validateDate($from);
        $to = $this->validateDate($to);

        if ($from && $to && $from > $to) {
            throw new InvalidArgumentException(
                'Ngày bắt đầu không được sau ngày kết thúc.'
            );
        }

        $orders = $this->window(
            $this->db->table('orders o')
                ->select('o.id, o.status, o.goods_total, o.deposit_amount'),
            $from,
            $to
        )->get()->getResultArray();

        $lines = $this->window(
            $this->db->table('order_items oi')
                ->select(
                    'oi.id AS item_id, oi.order_id,
                     oi.quantity AS ordered_quantity,
                     oi.unit_price,
                     oa.farm_id,
                     oa.quantity AS allocated_quantity'
                )
                ->join('orders o', 'o.id = oi.order_id')
                ->join(
                    'order_allocations oa',
                    'oa.order_item_id = oi.id AND oa.is_current = 1',
                    'left'
                ),
            $from,
            $to
        )->get()->getResultArray();

        $paymentRows = $this->window(
            $this->db->table('payments p')
                ->select(
                    "p.order_id,
                     SUM(p.amount) AS received,
                     SUM(CASE
                         WHEN p.payment_kind = 'DEPOSIT'
                         THEN p.amount ELSE 0
                     END) AS deposit_received",
                    false
                )
                ->join('orders o', 'o.id = p.order_id')
                ->where('p.status', 'VERIFIED')
                ->groupBy('p.order_id'),
            $from,
            $to
        )->get()->getResultArray();

        $refundRows = $this->window(
            $this->db->table('refunds r')
                ->select('c.order_id, SUM(r.amount) AS refunded', false)
                ->join('cancellations c', 'c.id = r.cancellation_id')
                ->join('orders o', 'o.id = c.order_id')
                ->where('r.status', 'COMPLETED')
                ->groupBy('c.order_id'),
            $from,
            $to
        )->get()->getResultArray();

        $payments = array_column($paymentRows, null, 'order_id');
        $refunds = array_column($refundRows, null, 'order_id');

        $items = [];

        foreach ($lines as $line) {
            $orderId = (int) $line['order_id'];
            $itemId = (int) $line['item_id'];

            if (! isset($items[$orderId][$itemId])) {
                $items[$orderId][$itemId] = [
                    'quantity' => (int) $line['ordered_quantity'],
                    'price'    => $this->cents($line['unit_price']),
                    'farms'    => [],
                ];
            }

            if ($line['farm_id'] !== null) {
                $farmId = (int) $line['farm_id'];

                $items[$orderId][$itemId]['farms'][$farmId] =
                    ($items[$orderId][$itemId]['farms'][$farmId] ?? 0)
                    + (int) $line['allocated_quantity'];
            }
        }

        $farmRows = [];

        $farms = $this->db->table('farms')
            ->select('id, name')
            ->orderBy('id')
            ->get()
            ->getResultArray();

        foreach ($farms as $farm) {
            $farmRows[(int) $farm['id']] = [
                'farm_id' => (int) $farm['id'],
                'name'    => $farm['name'],
            ] + $this->emptyTotals();
        }

        $overview = $this->emptyTotals();

        foreach ($orders as $order) {
            $orderId = (int) $order['id'];

            $cancelled = $order['status'] === 'CANCELLED';

            $values = [
                'order_value' => $this->cents($order['goods_total']),

                'cancelled_value' => $cancelled
                    ? $this->cents($order['goods_total'])
                    : 0,

                'deposit_required' => $this->cents(
                    $order['deposit_amount']
                ),

                'deposit_received' => $this->cents(
                    $payments[$orderId]['deposit_received'] ?? 0
                ),

                'received' => $this->cents(
                    $payments[$orderId]['received'] ?? 0
                ),

                'refunded' => $this->cents(
                    $refunds[$orderId]['refunded'] ?? 0
                ),
            ];

            $weights = [];
            $quantities = [];

            foreach ($items[$orderId] ?? [] as $item) {
                $assigned = 0;

                foreach ($item['farms'] as $farmId => $qty) {
                    if ($qty <= 0) {
                        continue;
                    }

                    $assigned += $qty;

                    $quantities[$farmId] =
                        ($quantities[$farmId] ?? 0) + $qty;

                    $weights[$farmId] =
                        ($weights[$farmId] ?? 0)
                        + ($qty * $item['price']);
                }

                if ($assigned > $item['quantity']) {
                    throw new RuntimeException(
                        'Dữ liệu phân bổ vượt số lượng đặt.'
                    );
                }

                // Farm ID 0 là phần chưa phân bổ nguồn.
                $unassigned = $item['quantity'] - $assigned;

                if ($unassigned > 0) {
                    $quantities[0] =
                        ($quantities[0] ?? 0) + $unassigned;

                    $weights[0] =
                        ($weights[0] ?? 0)
                        + ($unassigned * $item['price']);
                }
            }

            if ($quantities === []) {
                $quantities = [0 => 0];
                $weights = [0 => 1];
            }

            if (array_sum($weights) <= 0) {
                $weights = $quantities;

                if (array_sum($weights) <= 0) {
                    $weights = [0 => 1];
                }
            }

            $this->addOrder(
                $overview,
                $order['status'],
                array_sum($quantities),
                $values
            );

            $splitValues = [];

            foreach ($values as $key => $value) {
                $splitValues[$key] = $this->split($value, $weights);
            }

            foreach ($quantities as $farmId => $quantity) {
                if (! isset($farmRows[$farmId])) {
                    $farmRows[$farmId] = [
                        'farm_id' => $farmId,
                        'name' => $farmId === 0
                            ? 'Chưa phân bổ nguồn'
                            : 'Trại #' . $farmId,
                    ] + $this->emptyTotals();
                }

                $share = [];

                foreach ($values as $key => $value) {
                    $share[$key] = $splitValues[$key][$farmId] ?? 0;
                }

                $this->addOrder(
                    $farmRows[$farmId],
                    $order['status'],
                    $quantity,
                    $share
                );
            }
        }

        // Admin trại chỉ nhận kết quả thuộc trại mình.
        if ($actor['role'] === 'FARM_ADMIN') {
            $farmId = (int) ($actor['farm_id'] ?? 0);

            if ($farmId <= 0 || ! isset($farmRows[$farmId])) {
                throw new InvalidArgumentException(
                    'Tài khoản không thuộc trại hợp lệ.'
                );
            }

            return [
                'scope'    => 'FARM',
                'overview' => $farmRows[$farmId],
                'farms'    => [$farmRows[$farmId]],
                'from'     => $from,
                'to'       => $to,
            ];
        }

        return [
            'scope'    => 'ALL',
            'overview' => $overview,
            'farms'    => array_values($farmRows),
            'from'     => $from,
            'to'       => $to,
        ];
    }

    private function emptyTotals(): array
    {
        return [
            'order_count'      => 0,
            'cancelled_count'  => 0,
            'delivered_count'  => 0,
            'quantity'         => 0,
            'order_value'      => 0,
            'cancelled_value'  => 0,
            'active_value'     => 0,
            'deposit_required' => 0,
            'deposit_received' => 0,
            'received'         => 0,
            'refunded'         => 0,
            'net_received'     => 0,
        ];
    }

    private function addOrder(
        array &$totals,
        string $status,
        int $quantity,
        array $values
    ): void {
        $totals['order_count']++;
        $totals['quantity'] += $quantity;

        if ($status === 'CANCELLED') {
            $totals['cancelled_count']++;
        }

        if ($status === 'DELIVERED') {
            $totals['delivered_count']++;
        }

        foreach ($values as $key => $value) {
            $totals[$key] += $value;
        }

        $totals['active_value'] =
            $totals['order_value'] - $totals['cancelled_value'];

        $totals['net_received'] =
            $totals['received'] - $totals['refunded'];
    }

    // Phân bổ theo tỷ trọng, giữ tổng tiền chính xác đến 0,01 đồng.
    private function split(int $amount, array $weights): array
    {
        $weights = array_filter(
            $weights,
            static fn ($value): bool => $value > 0
        );

        if ($weights === []) {
            return [0 => $amount];
        }

        ksort($weights);

        $total = array_sum($weights);
        $shares = [];
        $fractions = [];
        $allocated = 0;

        foreach ($weights as $farmId => $weight) {
            $exact = $amount * ($weight / $total);
            $share = min(
                $amount - $allocated,
                (int) floor($exact)
            );

            $shares[$farmId] = $share;
            $fractions[$farmId] = $exact - $share;
            $allocated += $share;
        }

        arsort($fractions);

        $remaining = $amount - $allocated;

        foreach (array_keys($fractions) as $farmId) {
            if ($remaining <= 0) {
                break;
            }

            $shares[$farmId]++;
            $remaining--;
        }

        if ($remaining > 0) {
            $last = array_key_last($shares);
            $shares[$last] += $remaining;
        }

        return $shares;
    }

    private function cents($value): int
    {
        return (int) round((float) $value * 100);
    }

    private function validateDate(?string $value): ?string
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        $date = DateTimeImmutable::createFromFormat(
            '!Y-m-d',
            $value
        );

        if (! $date || $date->format('Y-m-d') !== $value) {
            throw new InvalidArgumentException('Ngày không hợp lệ.');
        }

        return $value;
    }

    private function window(
        BaseBuilder $builder,
        ?string $from,
        ?string $to
    ): BaseBuilder {
        if ($from) {
            $builder->where(
                'o.created_at >=',
                $from . ' 00:00:00'
            );
        }

        if ($to) {
            $nextDay = (new DateTimeImmutable($to))
                ->modify('+1 day')
                ->format('Y-m-d');

            $builder->where(
                'o.created_at <',
                $nextDay . ' 00:00:00'
            );
        }

        return $builder;
    }
}