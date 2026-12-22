<?php

namespace App\Controllers;

use App\Libraries\AuthService;
use App\Libraries\CancellationService;
use App\Libraries\RefundService;
use App\Libraries\StockRestorationService;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;
use InvalidArgumentException;
use Throwable;

class AdminCancellationController extends BaseController
{
    private const CANCELLABLE = [
        'PENDING_SOURCE',
        'NEEDS_COORDINATION',
        'SOURCE_CONFIRMED',
        'PREPARING',
        'HANDED_OVER',
    ];

    public function index(): string
    {
        $user = $this->actor();
        $db = db_connect();

        $builder = $db->table('orders o')
            ->distinct()
            ->select(
                'o.id, o.order_code, o.status,
                 o.allocation_type, o.handed_over_at, o.created_at'
            )
            ->whereIn('o.status', [
                ...self::CANCELLABLE,
                'CANCELLED',
            ]);

        if ($user['role'] === 'FARM_ADMIN') {
            $builder
                ->join('order_items oi', 'oi.order_id = o.id')
                ->join(
                    'order_allocations oa',
                    'oa.order_item_id = oi.id AND oa.is_current = 1'
                )
                ->where('oa.farm_id', $user['farm_id'])
                ->groupStart()
                    ->where('o.allocation_type', 'SINGLE')
                    ->orWhere('o.status', 'CANCELLED')
                ->groupEnd();
        }

        return view('admin/cancellations/index', [
            'title'       => 'Hủy đơn và hoàn trả',
            'adminActive' => 'cancellations',
            'adminCrumb'  => 'Vận hành / Hủy đơn và hoàn trả',
            'adminBack'   => [site_url('admin'), 'Quản trị'],
            'orders'      => $builder
                ->orderBy('o.id', 'DESC')
                ->get()
                ->getResultArray(),
        ]);
    }

    public function show(int $orderId): string
    {
        [$order, $user, $canManage] = $this->scope($orderId);

        $db = db_connect();
        $super = $user['role'] === 'SUPER_ADMIN';

        $cancellation = $db->table('cancellations')
            ->where('order_id', $orderId)
            ->get()
            ->getRowArray();

        $refund = null;
        $money = null;

        // Không trả dữ liệu thanh toán toàn đơn cho Admin
        // trại nếu đây là đơn gom thuộc nhiều trại.
        if ($canManage) {
            $money = $db->query(
                "SELECT
                    COALESCE(SUM(CASE
                        WHEN status = 'VERIFIED'
                        AND payment_kind = 'DEPOSIT'
                        THEN amount ELSE 0
                    END), 0) AS verified_deposit,

                    COALESCE(SUM(CASE
                        WHEN status = 'VERIFIED'
                        AND payment_kind = 'BALANCE'
                        THEN amount ELSE 0
                    END), 0) AS verified_balance,

                    COALESCE(SUM(CASE
                        WHEN status = 'PENDING'
                        THEN 1 ELSE 0
                    END), 0) AS pending_count
                 FROM payments WHERE order_id = ?",
                [$orderId]
            )->getRowArray();

            if ($cancellation) {
                $refund = $db->table('refunds')
                    ->where('cancellation_id', $cancellation['id'])
                    ->get()
                    ->getRowArray();
            }
        }

        $builder = $db->table('order_allocations oa')
            ->select(
                'oa.id, oa.farm_id, oa.quantity,
                 oi.sku_code_snapshot, oi.product_name_snapshot,
                 oi.sale_unit_snapshot, f.name AS farm_name'
            )
            ->join('order_items oi', 'oi.id = oa.order_item_id')
            ->join('farms f', 'f.id = oa.farm_id')
            ->where('oi.order_id', $orderId)
            ->where('oa.is_current', 1);

        if (! $super) {
            $builder->where('oa.farm_id', $user['farm_id']);
        }

        $allocations = $builder->get()->getResultArray();

        foreach ($allocations as &$allocation) {
            $movement = $db->query(
                "SELECT
                    COALESCE(SUM(CASE
                        WHEN movement_type = 'DEDUCT'
                        THEN -quantity_delta ELSE 0
                    END), 0) AS deducted,

                    COALESCE(SUM(CASE
                        WHEN movement_type = 'RESTORE'
                        THEN quantity_delta ELSE 0
                    END), 0) AS restored
                 FROM stock_movements
                 WHERE order_allocation_id = ?",
                [$allocation['id']]
            )->getRowArray();

            $allocation['deducted'] = (int) $movement['deducted'];
            $allocation['restored'] = (int) $movement['restored'];
            $allocation['remaining'] = max(
                0,
                $allocation['deducted'] - $allocation['restored']
            );

            $allocation['completed'] = false;

            if ($cancellation) {
                $key = 'RESTORE:'
                    . $allocation['id']
                    . ':'
                    . $cancellation['id'];

                $allocation['completed'] = $db
                    ->table('stock_movements')
                    ->where('idempotency_key', $key)
                    ->countAllResults() > 0;
            }
        }

        unset($allocation);

        $farmBuilder = $db->table('farms')
            ->select('id, name');

        if (! $super) {
            $farmBuilder->where('id', $user['farm_id']);
        }

        return view('admin/cancellations/show', [
            'title'          => 'Xử lý đơn ' . $order['order_code'],
            'adminActive'    => 'cancellations',
            'adminCrumb'     => 'Vận hành / Hủy đơn / ' . $order['order_code'],
            'adminBack'      => [
                site_url('admin/cancellations'),
                'Danh sách đơn',
            ],
            'order'          => $order,
            'super'          => $super,
            'canManage'      => $canManage,
            'canCancel'      => $canManage
                && in_array($order['status'], self::CANCELLABLE, true),
            'cancellation'   => $canManage ? $cancellation : null,
            'refund'         => $refund,
            'money'          => $money,
            'allocations'    => $allocations,
            'farms'          => $farmBuilder->get()->getResultArray(),
        ]);
    }

    public function cancel(int $orderId): RedirectResponse
    {
        [$order, $user, $canManage] = $this->scope($orderId);

        if (! $canManage) {
            throw PageNotFoundException::forPageNotFound();
        }

        return $this->attempt(
            $orderId,
            function () use ($orderId, $user): string {
                $result = (new CancellationService())->cancel(
                    $orderId,
                    (int) $user['id'],
                    $this->postString('cancelled_by'),
                    $this->postString('reason'),
                    $this->postString('policy_accepted') === '1'
                );

                return $result['replayed']
                    ? 'Đơn đã được hủy trước đó.'
                    : 'Đã hủy đơn theo ' . $result['rule'] . '.';
            }
        );
    }

    public function refund(
        int $orderId,
        int $refundId
    ): RedirectResponse {
        [$order, $user] = $this->scope($orderId);

        if ($user['role'] !== 'SUPER_ADMIN') {
            throw PageNotFoundException::forPageNotFound();
        }

        $target = db_connect()->table('refunds r')
            ->select('r.id')
            ->join('cancellations c', 'c.id = r.cancellation_id')
            ->where('r.id', $refundId)
            ->where('c.order_id', $orderId)
            ->get()
            ->getRowArray();

        if (! $target) {
            throw PageNotFoundException::forPageNotFound();
        }

        return $this->attempt(
            $orderId,
            function () use ($refundId, $user): string {
                $result = (new RefundService())->recordResult(
                    $refundId,
                    (int) $user['id'],
                    $this->postString('decision'),
                    $this->postString('reference_code')
                );

                if ($result['replayed']) {
                    return 'Khoản hoàn đã được ghi nhận trước đó.';
                }

                return $result['refund']['status'] === 'COMPLETED'
                    ? 'Đã xác nhận hoàn tiền thành công.'
                    : 'Đã ghi nhận hoàn tiền thất bại.';
            }
        );
    }

    public function restore(
        int $orderId,
        int $allocationId
    ): RedirectResponse {
        [$order, $user] = $this->scope($orderId);

        $target = db_connect()->table('order_allocations oa')
            ->select('oa.id')
            ->join('order_items oi', 'oi.id = oa.order_item_id')
            ->where('oa.id', $allocationId)
            ->where('oi.order_id', $orderId)
            ->get()
            ->getRowArray();

        if (! $target) {
            throw PageNotFoundException::forPageNotFound();
        }

        return $this->attempt(
            $orderId,
            function () use ($allocationId, $user): string {
                $quantity = filter_var(
                    $this->postString('quantity'),
                    FILTER_VALIDATE_INT
                );

                $farmId = filter_var(
                    $this->postString('receiving_farm_id'),
                    FILTER_VALIDATE_INT
                );

                if (
                    $quantity === false
                    || $quantity <= 0
                    || $farmId === false
                    || $farmId <= 0
                ) {
                    throw new InvalidArgumentException(
                        'Số lượng hoặc trại thực nhận không hợp lệ.'
                    );
                }

                $result = (new StockRestorationService())->restore(
                    $allocationId,
                    (int) $user['id'],
                    $farmId,
                    $quantity,
                    $this->postString('inspection_note'),
                    $this->postString('inspected') === '1'
                );

                return $result['replayed']
                    ? 'Phân bổ đã được hoàn tồn trước đó.'
                    : 'Đã hoàn tồn ' . $quantity . ' đơn vị bán.';
            }
        );
    }

    private function actor(): array
    {
        $user = (new AuthService())->currentUser();

        if (
            ! $user
            || ! in_array(
                $user['role'],
                ['SUPER_ADMIN', 'FARM_ADMIN'],
                true
            )
            || (
                $user['role'] === 'FARM_ADMIN'
                && empty($user['farm_id'])
            )
        ) {
            throw PageNotFoundException::forPageNotFound();
        }

        return $user;
    }

    private function scope(int $orderId): array
    {
        $user = $this->actor();
        $db = db_connect();

        $order = $db->table('orders')
            ->select(
                'id, order_code, status, allocation_type,
                 handed_over_at, stock_deducted_at, created_at'
            )
            ->where('id', $orderId)
            ->get()
            ->getRowArray();

        if (! $order) {
            throw PageNotFoundException::forPageNotFound();
        }

        if ($user['role'] === 'SUPER_ADMIN') {
            return [$order, $user, true];
        }

        $farms = $db->table('order_allocations oa')
            ->distinct()
            ->select('oa.farm_id')
            ->join('order_items oi', 'oi.id = oa.order_item_id')
            ->where('oi.order_id', $orderId)
            ->where('oa.is_current', 1)
            ->get()
            ->getResultArray();

        $farmIds = array_map(
            'intval',
            array_column($farms, 'farm_id')
        );

        $farmId = (int) $user['farm_id'];

        if (! in_array($farmId, $farmIds, true)) {
            throw PageNotFoundException::forPageNotFound();
        }

        $canManage = $order['allocation_type'] === 'SINGLE'
            && count($farmIds) === 1;

        if (! $canManage && $order['status'] !== 'CANCELLED') {
            throw PageNotFoundException::forPageNotFound();
        }

        return [$order, $user, $canManage];
    }

    private function postString(string $key): string
    {
        $value = $this->request->getPost($key);

        return is_string($value) ? $value : '';
    }

    private function attempt(
        int $orderId,
        callable $action
    ): RedirectResponse {
        $back = redirect()->to(
            site_url('admin/cancellations/' . $orderId)
        );

        try {
            return $back->with('success', $action());
        } catch (InvalidArgumentException $e) {
            return $back->withInput()->with(
                'error',
                $e->getMessage()
            );
        } catch (Throwable $e) {
            log_message(
                'error',
                'CODE-18: ' . $e->getMessage()
            );

            return $back->with(
                'error',
                'Không thể xử lý yêu cầu. Vui lòng thử lại.'
            );
        }
    }
}