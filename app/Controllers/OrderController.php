<?php

namespace App\Controllers;

use App\Libraries\CheckoutService;
use App\Libraries\OrderAccess;
use App\Libraries\OrderDetailService;
use App\Libraries\PaymentException;
use App\Libraries\PaymentService;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * CODE-13 · Chi tiết đơn phía người mua và báo đã chuyển cọc (thao tác P2).
 * Figma: MH05 · Đơn đã xác minh, MH05-D · Đã xác minh cọc, MH09-C · Quá hạn cọc, MH09-E · Đang đối chiếu.
 */
class OrderController extends BaseController
{
    /** Khóa chống gửi lặp của form báo chuyển cọc: order_code => UUID. */
    public const DEPOSIT_KEY_SESSION = 'deposit_form_keys';

    public const PROOF_DIR = 'uploads/payment-proofs';

    private const PROOF_MAX_KB = 5120;
    private const PROOF_MIMES  = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'application/pdf' => 'pdf'];

    public function show(string $orderCode): ResponseInterface
    {
        return $this->render($orderCode, null);
    }

    /**
     * Dùng chung với trang kết quả đặt hàng (CODE-11): cùng một giao diện chi tiết đơn.
     */
    public function render(string $orderCode, ?string $accessCode, bool $justPlaced = false): ResponseInterface
    {
        $data = (new OrderDetailService())->build($orderCode);
        if ($data === null || ! OrderAccess::canView($data['order'])) {
            throw PageNotFoundException::forPageNotFound();
        }

        return $this->response
            ->setHeader('Cache-Control', 'no-store')
            ->setBody(view('orders/show', $data + [
                'title'       => 'Chi tiết đơn hàng ' . $orderCode,
                'accessCode'  => $accessCode,
                'justPlaced'  => $justPlaced,
                'depositKey'  => $data['gate']['open'] ? $this->depositKey($orderCode) : null,
                'formErrors'  => session()->getFlashdata('deposit_errors') ?? [],
                'formMessage' => session()->getFlashdata('deposit_error'),
                'flashOk'     => session()->getFlashdata('deposit_ok'),
            ]));
    }

    /** P2 · Khách báo đã chuyển cọc. Chưa đủ ba điều kiện thì từ chối. */
    public function declareDeposit(string $orderCode): RedirectResponse
    {
        $saved = (new CheckoutService())->findOrderByCode($orderCode);
        if ($saved === null || ! OrderAccess::canView($saved['order'])) {
            throw PageNotFoundException::forPageNotFound();
        }

        $back = redirect()->to(site_url('don-hang/' . rawurlencode($orderCode)));
        $key  = (string) $this->request->getPost('idempotency_key');

        try {
            $existing = db_connect()->table('payments')->where('idempotency_key', $key)->countAllResults() > 0;
            $proof    = $existing ? null : $this->storeProof();
            $result   = (new PaymentService())->declareDeposit($saved['order'], [
                'amount'         => (string) $this->request->getPost('amount'),
                'paid_at'        => (string) $this->request->getPost('paid_at'),
                'reference_code' => (string) $this->request->getPost('reference_code'),
            ], $key, $proof);
        } catch (PaymentException $e) {
            if (isset($proof)) {
                @unlink(WRITEPATH . $proof);
            }

            return $back->withInput()
                ->with('deposit_error', $e->getMessage())
                ->with('deposit_errors', $e->getFieldErrors());
        }

        $this->forgetDepositKey($orderCode, $key);

        return $back->with('deposit_ok', $result['replayed']
            ? 'Thông báo chuyển cọc này đã được ghi nhận trước đó.'
            : 'Đã ghi nhận thông báo chuyển cọc. AquaFish sẽ đối chiếu và xác minh khoản thu.');
    }

    /** Lưu ảnh/PDF chứng từ vào writable (không public). Trả đường dẫn tương đối hoặc null. */
    private function storeProof(): ?string
    {
        $file = $this->request->getFile('proof');
        if ($file === null || $file->getError() === UPLOAD_ERR_NO_FILE) {
            return null;
        }
        if (! $file->isValid() || $file->hasMoved()) {
            throw new PaymentException('Không tải được ảnh chứng từ.', ['proof' => 'Tải lại ảnh chứng từ (JPG, PNG, WEBP hoặc PDF).']);
        }

        $mime = strtolower((string) $file->getMimeType());
        if (! isset(self::PROOF_MIMES[$mime])) {
            throw new PaymentException('Chứng từ không đúng định dạng.', ['proof' => 'Chỉ nhận JPG, PNG, WEBP hoặc PDF.']);
        }
        if ($file->getSizeByUnit('kb') > self::PROOF_MAX_KB) {
            throw new PaymentException('Chứng từ quá lớn.', ['proof' => 'Dung lượng tối đa 5 MB.']);
        }

        $name = bin2hex(random_bytes(16)) . '.' . self::PROOF_MIMES[$mime];
        $file->move(WRITEPATH . self::PROOF_DIR, $name);

        return self::PROOF_DIR . '/' . $name;
    }

    private function depositKey(string $orderCode): string
    {
        $keys = session()->get(self::DEPOSIT_KEY_SESSION);
        $keys = is_array($keys) ? $keys : [];

        if (! CheckoutService::isValidIdempotencyKey($keys[$orderCode] ?? '')) {
            $keys[$orderCode] = CheckoutService::newIdempotencyKey();
            session()->set(self::DEPOSIT_KEY_SESSION, array_slice($keys, -10, null, true));
        }

        return $keys[$orderCode];
    }

    /** Gửi thành công: lần khai báo sau dùng khóa mới (khoản bổ sung là một khoản thu khác). */
    private function forgetDepositKey(string $orderCode, string $usedKey): void
    {
        $keys = session()->get(self::DEPOSIT_KEY_SESSION);
        if (is_array($keys) && ($keys[$orderCode] ?? null) === $usedKey) {
            unset($keys[$orderCode]);
            session()->set(self::DEPOSIT_KEY_SESSION, $keys);
        }
    }
}
