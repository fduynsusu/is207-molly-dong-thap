<?php

namespace App\Controllers;

use App\Libraries\AuthService;
use App\Models\UserModel;
use CodeIgniter\HTTP\RedirectResponse;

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

        return view('auth/login', [
            'errors' => session('errors') ?? [],
        ]);
    }

    public function login(): RedirectResponse
    {
        $auth = new AuthService();
        if ($auth->check()) {
            return $this->redirectAfterAuth($auth->currentUser());
        }

        $rules = [
            'email'    => 'required|valid_email|max_length[254]',
            'password' => 'required',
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
        if (in_array($role, [UserModel::ROLE_FARM_ADMIN, UserModel::ROLE_SUPER_ADMIN], true)) {
            return redirect()->to('/admin');
        }

        return redirect()->to('/account/profile');
    }
}
