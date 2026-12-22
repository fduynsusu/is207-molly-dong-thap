<?php

namespace App\Controllers;

use App\Libraries\AuthService;
use App\Libraries\B2bEligibilityService;
use App\Libraries\CartService;
use App\Libraries\CheckoutException;
use App\Libraries\CheckoutService;
use App\Libraries\OrderMailService;
use App\Models\UserModel;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * CODE-11 · MH04 Checkout (Figma "MH04 · Checkout", "MH04 · Checkout B2B", "MH04 · Mobile Checkout").
 */
class Checkout extends BaseController
{
    /** Khóa chống gửi lặp của lần render hiện tại (contract mục 4: lưu trong form + session). */
    public const KEY_SESSION = 'checkout_idempotency_key';

    /** order_code => mã bí mật (chỉ hiển thị một lần) của các đơn vừa đặt trong phiên này. */
    public const PLACED_SESSION = 'checkout_placed_orders';

    private const PLACED_KEEP = 5;

    public function index(): ResponseInterface|RedirectResponse
    {
        $buyer = $this->buyer();
        if ($buyer['blocked']) {
            return $this->adminBlocked();
        }

        $cart = new CartService();
        if ($cart->getCart() === []) {
            return redirect()->to('/gio-hang');
        }

        $service    = new CheckoutService();
        $profiles   = $this->eligibleProfiles($buyer);
        $selectedId = (int) ($this->request->getGet('b2b') ?? old('b2b_profile_id') ?? 0);
        $profile    = $profiles[$selectedId] ?? null;
        $b2bError   = ($selectedId > 0 && $profile === null)
            ? 'Hồ sơ B2B đã chọn chưa đủ điều kiện dùng giá sỉ. Đơn đang tính theo giá lẻ.'
            : null;

        $quote      = null;
        $quoteError = null;
        try {
            $quote = $service->quote($cart->getCart(), $profile);
        } catch (CheckoutException $e) {
            $quoteError = $e->getMessage();
        }

        $key = (string) session()->get(self::KEY_SESSION);
        if (! CheckoutService::isValidIdempotencyKey($key)) {
            $key = CheckoutService::newIdempotencyKey();
            session()->set(self::KEY_SESSION, $key);
        }

        return $this->response
            ->setHeader('Cache-Control', 'no-store')
            ->setBody(view('checkout/index', [
                'title'          => 'Hoàn tất yêu cầu đặt hàng',
                'quote'          => $quote,
                'quoteError'     => $quoteError,
                'profiles'       => $profiles,
                'profile'        => $profile,
                'b2bError'       => $b2bError,
                'idempotencyKey' => $key,
                'user'           => $buyer['user'],
                'errors'         => session()->getFlashdata('checkout_errors') ?? [],
                'formError'      => session()->getFlashdata('checkout_error'),
            ]));
    }

    public function place(): ResponseInterface|RedirectResponse
    {
        $buyer = $this->buyer();
        if ($buyer['blocked']) {
            return $this->fail('Tài khoản quản trị không dùng để đặt hàng. Vui lòng đăng xuất hoặc dùng tài khoản khách hàng.', [], 403);
        }

        $post = fn (string $key): string => is_string($value = $this->request->getPost($key)) ? $value : '';

        $profileId = (int) $post('b2b_profile_id');

        try {
            $result = (new CheckoutService())->placeOrder(
                (new CartService())->getCart(),
                [
                    'recipient_name'   => $post('recipient_name'),
                    'recipient_phone'  => $post('recipient_phone'),
                    'buyer_email'      => $post('buyer_email'),
                    'shipping_address' => $post('shipping_address'),
                    'ward'             => $post('ward'),
                    'province'         => $post('province'),
                    'note'             => $post('note'),
                    'payment_method'   => $post('payment_method'),
                ],
                $post('idempotency_key'),
                [
                    'customer_id'          => $buyer['customerId'],
                    'b2b_profile_id'       => $profileId > 0 ? $profileId : null,
                    'verified_guest_email' => $this->verifiedGuestEmail($profileId),
                ]
            );
        } catch (CheckoutException $e) {
            return $this->fail($e->getMessage(), $e->getFieldErrors());
        }

        $orderCode = (string) $result['order']['order_code'];
        // CODE-14: Gửi mã tra cứu cho Guest khi tạo đơn lần đầu
        if (
            !$result['replayed']
            && $result['access_code'] !== null
            && $result['order']['customer_id'] === null
        ) {
            $mail = new OrderMailService();

            $mail->sendConfirmation(
                (string) $result['order']['buyer_email'],
                $orderCode,
                $result['access_code']
            );
        }

        // Chỉ dọn giỏ và cấp khóa mới khi khóa gửi lên là khóa hiện hành của phiên;
        // lần bấm lặp với khóa cũ không được xóa giỏ mới của khách.
        if (hash_equals((string) session()->get(self::KEY_SESSION), $post('idempotency_key'))) {
            (new CartService())->clear();
            session()->remove(self::KEY_SESSION);
        }
        $this->rememberPlaced($orderCode, $result['access_code']);

        $redirect = site_url('dat-hang/thanh-cong/' . $orderCode);

        if ($this->request->isAJAX()) {
            return $this->json(['success' => true, 'order_code' => $orderCode, 'redirect' => $redirect]);
        }

        return redirect()->to($redirect);
    }

    public function success(string $orderCode): ResponseInterface
    {
        $placed = session()->get(self::PLACED_SESSION);
        $placed = is_array($placed) ? $placed : [];

        // Chỉ phiên vừa đặt mới xem được trang này; Guest tra cứu lại qua CODE-14.
        if (! array_key_exists($orderCode, $placed)) {
            throw PageNotFoundException::forPageNotFound();
        }

        $saved = (new CheckoutService())->findOrderByCode($orderCode);
        if ($saved === null) {
            throw PageNotFoundException::forPageNotFound();
        }

        $accessCode = $placed[$orderCode];
        if ($accessCode !== null) {
            $placed[$orderCode] = null; // Mã bí mật chỉ hiển thị một lần.
            session()->set(self::PLACED_SESSION, $placed);
        }

        return $this->response
            ->setHeader('Cache-Control', 'no-store')
            ->setBody(view('checkout/success', [
                'title'      => 'Đã gửi yêu cầu đặt hàng',
                'order'      => $saved['order'],
                'items'      => $saved['items'],
                'accessCode' => $accessCode,
            ]));
    }

    /**
     * @return array{user: ?array<string, mixed>, customerId: ?int, blocked: bool}
     */
    private function buyer(): array
    {
        $user = (new AuthService())->currentUser();
        $role = (string) ($user['role'] ?? '');

        return [
            'user'       => $user,
            'customerId' => $role === UserModel::ROLE_CUSTOMER ? (int) $user['id'] : null,
            'blocked'    => $user !== null && $role !== UserModel::ROLE_CUSTOMER,
        ];
    }

    /**
     * Hồ sơ B2B người mua đang được dùng giá sỉ (kiểm tra qua hợp đồng CODE-10).
     *
     * @param array{customerId: ?int} $buyer
     *
     * @return array<int, array<string, mixed>> profile_id => hồ sơ
     */
    private function eligibleProfiles(array $buyer): array
    {
        $eligibility = new B2bEligibilityService();

        if ($buyer['customerId'] !== null) {
            $ids = array_column(
                db_connect()->table('b2b_profiles')->select('id')
                    ->where('user_id', $buyer['customerId'])->orderBy('id')->get()->getResultArray(),
                'id'
            );
        } else {
            $verified = session()->get(B2bEligibilityService::GUEST_VERIFIED_SESSION_KEY);
            $ids      = is_array($verified) ? array_keys($verified) : [];
        }

        $profiles = [];
        foreach ($ids as $id) {
            $id     = (int) $id;
            $result = $eligibility->checkEligibility($id, $buyer['customerId'], $this->verifiedGuestEmail($id));
            if ($result['eligible']) {
                $profiles[$id] = $result['profile'];
            }
        }

        return $profiles;
    }

    private function verifiedGuestEmail(int $profileId): ?string
    {
        $verified = session()->get(B2bEligibilityService::GUEST_VERIFIED_SESSION_KEY);

        return is_array($verified) && isset($verified[$profileId]) ? (string) $verified[$profileId] : null;
    }

    private function rememberPlaced(string $orderCode, ?string $accessCode): void
    {
        $placed = session()->get(self::PLACED_SESSION);
        $placed = is_array($placed) ? $placed : [];

        // Gửi lặp không có mã mới: giữ mã của lần đầu nếu trang thành công chưa hiển thị.
        if (! array_key_exists($orderCode, $placed) || $accessCode !== null) {
            $placed[$orderCode] = $accessCode;
        }

        session()->set(self::PLACED_SESSION, array_slice($placed, -self::PLACED_KEEP, null, true));
    }

    /**
     * @param array<string, string> $errors
     */
    private function fail(string $message, array $errors = [], int $status = 422): ResponseInterface|RedirectResponse
    {
        if ($this->request->isAJAX()) {
            return $this->json(['success' => false, 'message' => $message, 'errors' => $errors], $status);
        }

        return redirect()->back()->withInput()
            ->with('checkout_error', $message)
            ->with('checkout_errors', $errors);
    }

    private function adminBlocked(): ResponseInterface
    {
        return $this->response->setStatusCode(403)->setBody(view('errors/html/error_403', [
            'message' => 'Tài khoản quản trị không dùng để đặt hàng. Vui lòng đăng xuất hoặc dùng tài khoản khách hàng.',
        ]));
    }

    /**
     * @param array<string, mixed> $data
     */
    private function json(array $data, int $status = 200): ResponseInterface
    {
        return $this->response
            ->setStatusCode($status)
            ->setHeader('Cache-Control', 'no-store')
            ->setJSON($data + ['csrf_name' => csrf_token(), 'csrf_hash' => csrf_hash()]);
    }
}
