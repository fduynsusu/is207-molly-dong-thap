<?php

namespace App\Controllers;

use App\Libraries\AuthService;
use App\Libraries\CheckoutService;
use App\Libraries\PaymentException;
use App\Libraries\PaymentService;
use App\Libraries\ShippingFeeService;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * CODE-13 · Admin tổng: chốt phí giao (P1), xác minh khoản thu (P3), ghi thu phần còn lại (P4),
 * cảnh báo nguồn chậm 12h (S4). Route được bảo vệ bằng filter role:SUPER_ADMIN.
 */
class AdminPaymentController extends BaseController
{
    private const BALANCE_KEY_SESSION = 'admin_balance_form_keys';

    public function index(): string
    {
        $db       = db_connect();
        $payments = new PaymentService($db);

        $pendingPayments = $db->table('payments p')
            ->select('p.*, o.order_code, o.deposit_deadline')
            ->join('orders o', 'o.id = p.order_id')
            ->where('p.status', PaymentService::PAYMENT_PENDING)
            ->orderBy('p.created_at')->get()->getResultArray();

        $feeToConfirm = $db->table('orders')
            ->select('id, order_code, status, allocation_type, shipping_fee, shipping_latitude, deposit_deadline, created_at')
            ->whereIn('status', ['PENDING_SOURCE', 'SOURCE_CONFIRMED'])
            ->where('shipping_fee_status', ShippingFeeService::STATUS_ESTIMATED)
            ->orderBy('created_at')->get()->getResultArray();

        $awaitingDeposit = $db->table('orders')
            ->select('id, order_code, deposit_amount, payment_status, deposit_deadline, shipping_fee_status')
            ->where('status', 'SOURCE_CONFIRMED')
            ->orderBy('deposit_deadline')->get()->getResultArray();

        return view('admin/payments/index', [
            'title'           => 'Phí giao, cọc và khoản thu',
            'adminActive'     => 'payments',
            'adminCrumb'      => 'Vận hành tổng   /   Khoản thu',
            'adminBack'       => [site_url('admin'), 'Tổng quan quản trị'],
            'pendingPayments' => $pendingPayments,
            'feeToConfirm'    => $feeToConfirm,
            'awaitingDeposit' => $awaitingDeposit,
            'slowSource'      => $payments->slowSourceOrders(),
            'now'             => date('Y-m-d H:i:s'),
        ]);
    }

    public function show(int $orderId): string
    {
        $db    = db_connect();
        $order = $db->table('orders')->where('id', $orderId)->get()->getRowArray();
        if (! is_array($order)) {
            throw PageNotFoundException::forPageNotFound();
        }

        $paymentService = new PaymentService($db);
        $feeService     = new ShippingFeeService($db);
        $list           = $paymentService->paymentsFor($orderId);

        $admins = [];
        foreach ($db->table('users')->select('id, full_name')->whereIn('id', array_filter(array_column($list, 'verified_by')) ?: [0])->get()->getResultArray() as $u) {
            $admins[(int) $u['id']] = $u['full_name'];
        }
        foreach ($list as &$p) {
            $p['duplicate_reference'] = $paymentService->referenceUsedElsewhere($p['reference_code'], (int) $p['id']);
            $p['verifier']            = $admins[(int) $p['verified_by']] ?? null;
        }
        unset($p);

        return view('admin/payments/show', [
            'title'      => 'Khoản thu đơn ' . $order['order_code'],
            'adminActive' => 'payments',
            'adminCrumb'  => 'Vận hành tổng   /   Khoản thu   /   ' . $order['order_code'],
            'adminBack'   => [site_url('admin/payments'), 'Danh sách khoản thu'],
            'order'      => $order,
            'items'      => (new CheckoutService($db))->findOrderByCode((string) $order['order_code'])['items'] ?? [],
            'origin'     => $feeService->originFarm($order),
            'payments'   => $list,
            'summary'    => $paymentService->summary($order, $list),
            'gate'       => $paymentService->depositGate($order),
            'overdue'    => $paymentService->overdueBranch($order),
            'quote'      => $feeService->quote($order),
            'balanceKey' => $this->balanceKey($orderId),
            'errors'     => session()->getFlashdata('errors') ?? [],
        ]);
    }

    /** Admin tổng nhập/chỉnh tọa độ giao (khách không chia sẻ vị trí ở checkout). */
    public function coordinates(int $orderId): RedirectResponse
    {
        return $this->attempt($orderId, function () use ($orderId): string {
            (new ShippingFeeService())->updateCoordinates(
                $orderId,
                (string) $this->request->getPost('latitude'),
                (string) $this->request->getPost('longitude'),
            );

            return 'Đã cập nhật tọa độ giao hàng.';
        });
    }

    /** P1 · Chốt phí giao. */
    public function confirmFee(int $orderId): RedirectResponse
    {
        return $this->attempt($orderId, static function () use ($orderId): string {
            $result = (new ShippingFeeService())->confirm($orderId);

            return $result['replayed']
                ? 'Phí giao đã được chốt trước đó: ' . ShippingFeeService::money($result['fee']) . '.'
                : 'Đã chốt phí giao ' . ShippingFeeService::money($result['fee']) . '.';
        });
    }

    /** Quá hạn · nhánh khách trễ: Admin tổng đối soát xong, tiếp tục đơn khi cọc đã xác minh đủ. */
    public function continueOverdue(int $orderId): RedirectResponse
    {
        $adminId = $this->adminId();

        return $this->attempt($orderId, static function () use ($orderId, $adminId): string {
            $result = (new PaymentService())->continueAfterOverdue($orderId, $adminId);

            return $result['replayed'] ? 'Đơn đã ở bước chuẩn bị.' : 'Đã đối soát và tiếp tục đơn: chuyển sang Đang chuẩn bị.';
        });
    }

    /** P3 · Xác minh hoặc từ chối một khoản thu đang chờ. */
    public function verify(int $paymentId): RedirectResponse
    {
        $payment = db_connect()->table('payments')->select('order_id')->where('id', $paymentId)->get()->getRowArray();
        if (! is_array($payment)) {
            throw PageNotFoundException::forPageNotFound();
        }

        return $this->attempt((int) $payment['order_id'], function () use ($paymentId): string {
            $decision = (string) $this->request->getPost('decision');
            $result   = (new PaymentService())->verify(
                $paymentId,
                $this->adminId(),
                $decision,
                (string) $this->request->getPost('received_at'),
            );

            if ($result['replayed']) {
                return 'Khoản thu này đã được xử lý trước đó (' . $result['payment']['status'] . '), không ghi lần hai.';
            }

            return $decision === PaymentService::PAYMENT_VERIFIED
                ? 'Đã xác minh khoản thu ' . ShippingFeeService::money((float) $result['payment']['amount']) . '.'
                : 'Đã từ chối khoản thu. Số tiền đã xác minh không đổi.';
        });
    }

    /** P4 · Ghi thu phần còn lại (COD khi giao hoặc chuyển khoản). */
    public function balance(int $orderId): RedirectResponse
    {
        $key = (string) $this->request->getPost('idempotency_key');

        return $this->attempt($orderId, function () use ($orderId, $key): string {
            $result = (new PaymentService())->recordBalance($orderId, $this->adminId(), [
                'amount'         => (string) $this->request->getPost('amount'),
                'method'         => (string) $this->request->getPost('method'),
                'received_at'    => (string) $this->request->getPost('received_at'),
                'reference_code' => (string) $this->request->getPost('reference_code'),
            ], $key);
            $this->forgetBalanceKey($orderId, $key); // Khoản thu sau là khoản khác: cấp khóa mới.

            return $result['replayed']
                ? 'Khoản thu này đã được ghi trước đó, không ghi lần hai.'
                : 'Đã ghi thu ' . ShippingFeeService::money((float) $result['payment']['amount']) . '.';
        });
    }

    /** Xem ảnh/PDF chứng từ khách gửi (lưu trong writable, không public). */
    public function proof(int $paymentId): ResponseInterface
    {
        $payment = db_connect()->table('payments')->select('proof_url')->where('id', $paymentId)->get()->getRowArray();
        $path    = (string) ($payment['proof_url'] ?? '');
        $base    = realpath(WRITEPATH . OrderController::PROOF_DIR);
        $full    = $path === '' ? false : realpath(WRITEPATH . $path);

        if ($base === false || $full === false || ! str_starts_with($full, $base . DIRECTORY_SEPARATOR) || ! is_file($full)) {
            throw PageNotFoundException::forPageNotFound();
        }

        return $this->response
            ->setHeader('Content-Type', (string) mime_content_type($full))
            ->setHeader('Content-Disposition', 'inline; filename="' . basename($full) . '"')
            ->setHeader('X-Content-Type-Options', 'nosniff')
            ->setHeader('Cache-Control', 'private, no-store')
            ->setBody((string) file_get_contents($full));
    }

    /**
     * @param callable(): string $action trả thông điệp thành công
     */
    private function attempt(int $orderId, callable $action): RedirectResponse
    {
        $back = redirect()->to(site_url('admin/payments/' . $orderId));

        try {
            return $back->with('success', $action());
        } catch (PaymentException $e) {
            return $back->withInput()->with('error', $e->getMessage())->with('errors', $e->getFieldErrors());
        }
    }

    private function adminId(): int
    {
        return (int) ((new AuthService())->currentUser()['id'] ?? 0);
    }

    private function balanceKey(int $orderId): string
    {
        $keys = session()->get(self::BALANCE_KEY_SESSION);
        $keys = is_array($keys) ? $keys : [];

        if (! CheckoutService::isValidIdempotencyKey($keys[$orderId] ?? '')) {
            $keys[$orderId] = CheckoutService::newIdempotencyKey();
            session()->set(self::BALANCE_KEY_SESSION, array_slice($keys, -20, null, true));
        }

        return $keys[$orderId];
    }

    private function forgetBalanceKey(int $orderId, string $usedKey): void
    {
        $keys = session()->get(self::BALANCE_KEY_SESSION);
        if (is_array($keys) && ($keys[$orderId] ?? null) === $usedKey) {
            unset($keys[$orderId]);
            session()->set(self::BALANCE_KEY_SESSION, $keys);
        }
    }
}
