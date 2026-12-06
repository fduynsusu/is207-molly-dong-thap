<?php

namespace App\Controllers;

use App\Libraries\AuthService;
use App\Models\UserModel;
use CodeIgniter\HTTP\RedirectResponse;
use Config\Database;
use Throwable;

/**
 * Handles Customer registration, login, and logout.
 */
class AuthController extends BaseController
{
    public function registerForm(): string|RedirectResponse
    {
        $auth = new AuthService();
        if ($auth->check()) {
            return $this->redirectAfterAuth($auth->currentUser());
        }

        return view('auth/register', [
            'errors' => session('errors') ?? [],
        ]);
    }

    public function register(): RedirectResponse
    {
        $auth = new AuthService();
        if ($auth->check()) {
            return $this->redirectAfterAuth($auth->currentUser());
        }

        $rules = [
            'full_name'        => 'required|max_length[150]',
            'email'            => 'required|valid_email|max_length[254]|is_unique[users.email]',
            'password'         => 'required|min_length[8]|max_length[72]',
            'password_confirm' => 'required|matches[password]',
            'phone'            => 'permit_empty|max_length[20]',
        ];

        if (! $this->validate($rules)) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        $user = $auth->registerCustomer([
            'full_name' => (string) $this->request->getPost('full_name'),
            'email'     => (string) $this->request->getPost('email'),
            'password'  => (string) $this->request->getPost('password'),
            'phone'     => $this->request->getPost('phone') !== null ? (string) $this->request->getPost('phone') : null,
        ]);

        return $this->redirectAfterAuth($user)->with('success', 'Đăng ký tài khoản thành công.');
    }

    public function loginForm(): string|RedirectResponse
    {
        $auth = new AuthService();
        if ($auth->check()) {
            return $this->redirectAfterAuth($auth->currentUser());
        }

        $requestedType = (string) ($this->request->getGet('type') ?? '');
        $activePortal  = (string) (old('login_type') ?? ($requestedType === 'seller' ? 'seller' : 'buyer'));
        if (! in_array($activePortal, ['buyer', 'seller'], true)) {
            $activePortal = 'buyer';
        }

        return view('auth/login', [
            'errors'       => session('errors') ?? [],
            'farms'        => $this->loadActiveFarms(),
            'activePortal' => $activePortal,
        ]);
    }

    public function login(): RedirectResponse
    {
        $auth = new AuthService();
        if ($auth->check()) {
            return $this->redirectAfterAuth($auth->currentUser());
        }

        $rules = [
            'email'      => 'required|valid_email|max_length[254]',
            'password'   => 'required',
            'login_type' => 'permit_empty|in_list[buyer,seller]',
            'farm_id'    => 'permit_empty|is_natural_no_zero',
        ];

        if (! $this->validate($rules)) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        $user = $auth->attemptLogin(
            (string) $this->request->getPost('email'),
            (string) $this->request->getPost('password')
        );

        if ($user === null) {
            return redirect()->back()
                ->withInput()
                ->with('error', 'Email hoặc mật khẩu không đúng, hoặc tài khoản đã bị khóa.');
        }

        $loginType      = (string) ($this->request->getPost('login_type') ?? '');
        $selectedFarmId = $this->request->getPost('farm_id');
        $role           = (string) ($user['role'] ?? '');

        if ($loginType === 'buyer' && $role !== UserModel::ROLE_CUSTOMER) {
            $auth->logout();

            return redirect()->back()
                ->withInput()
                ->with('error', 'Tài khoản quản trị vui lòng đăng nhập tại mục Người bán / Quản trị chi nhánh.');
        }

        if ($loginType === 'seller') {
            if ($role === UserModel::ROLE_CUSTOMER) {
                $auth->logout();

                return redirect()->back()
                    ->withInput()
                    ->with('error', 'Tài khoản Khách hàng vui lòng đăng nhập tại mục Người mua.');
            }

            if (
                $role === UserModel::ROLE_FARM_ADMIN
                && $selectedFarmId !== null
                && $selectedFarmId !== ''
                && (int) $selectedFarmId !== (int) ($user['farm_id'] ?? 0)
            ) {
                $auth->logout();

                return redirect()->back()
                    ->withInput()
                    ->with('error', 'Tài khoản này không thuộc chi nhánh bạn đã chọn.');
            }
        }

        return $this->redirectAfterAuth($user)->with('success', 'Đăng nhập thành công.');
    }

    public function logout(): RedirectResponse
    {
        (new AuthService())->logout();

        return redirect()->to('/login')->with('success', 'Bạn đã đăng xuất.');
    }

    /**
     * @param array<string, mixed>|null $user
     */
    private function redirectAfterAuth(?array $user): RedirectResponse
    {
        $role = (string) ($user['role'] ?? UserModel::ROLE_CUSTOMER);
        if ($role === UserModel::ROLE_FARM_ADMIN && ! empty($user['farm_id'])) {
            return redirect()->to('/admin/farms/' . (int) $user['farm_id']);
        }

        if ($role === UserModel::ROLE_SUPER_ADMIN) {
            return redirect()->to('/admin');
        }

        return redirect()->to('/account/profile');
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function loadActiveFarms(): array
    {
        try {
            $db = Database::connect();
            if (! $db->tableExists('farms')) {
                return [];
            }

            return $db->table('farms')
                ->select('id, name')
                ->where('is_active', 1)
                ->orderBy('id', 'ASC')
                ->get()
                ->getResultArray();
        } catch (Throwable) {
            return [];
        }
    }
}
