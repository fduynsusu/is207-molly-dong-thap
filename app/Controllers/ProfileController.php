<?php

namespace App\Controllers;

use App\Libraries\AuthService;
use App\Models\UserModel;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Allows authenticated users to view and update only their own profile.
 */
class ProfileController extends BaseController
{
    public function index(): string
    {
        $auth = new AuthService();

        return view('account/profile', [
            'user'   => $auth->currentUser(),
            'errors' => session('errors') ?? [],
        ]);
    }

    public function update(): RedirectResponse|ResponseInterface
    {
        $auth = new AuthService();
        $user = $auth->currentUser();
        if ($user === null) {
            return redirect()->to('/login')->with('error', 'Vui lòng đăng nhập để tiếp tục.');
        }

        $userId = (int) $user['id'];

        // Reject explicit attempts to target another user_id/id.
        $postedUserId = $this->request->getPost('user_id') ?? $this->request->getPost('id');
        if ($postedUserId !== null && $postedUserId !== '' && (int) $postedUserId !== $userId) {
            return $this->response->setStatusCode(403)->setBody(view('errors/html/error_403', [
                'message' => 'Bạn chỉ được phép sửa hồ sơ của chính mình.',
            ]));
        }

        $rules = [
            'full_name' => 'required|max_length[150]',
            'phone'     => 'permit_empty|max_length[20]',
        ];

        $newPassword = (string) ($this->request->getPost('new_password') ?? '');
        if ($newPassword !== '') {
            $rules['current_password']     = 'required';
            $rules['new_password']         = 'required|min_length[8]|max_length[72]';
            $rules['new_password_confirm'] = 'required|matches[new_password]';
        }

        if (! $this->validate($rules)) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        if ($newPassword !== '') {
            $dbUser = (new UserModel())->findActiveById($userId);
            $currentPassword = (string) ($this->request->getPost('current_password') ?? '');
            if ($dbUser === null || ! password_verify($currentPassword, (string) $dbUser['password_hash'])) {
                return redirect()->back()
                    ->withInput()
                    ->with('errors', ['current_password' => 'Mật khẩu hiện tại không đúng.']);
            }
        }

        $auth->updateOwnProfile($userId, [
            'full_name'    => (string) $this->request->getPost('full_name'),
            'phone'        => $this->request->getPost('phone') !== null ? (string) $this->request->getPost('phone') : null,
            'new_password' => $newPassword !== '' ? $newPassword : null,
        ]);

        return redirect()->to('/account/profile')->with('success', 'Cập nhật hồ sơ thành công.');
    }
}
