<?php

namespace App\Controllers;

use App\Libraries\AuthService;
use App\Libraries\SupportChatService;
use CodeIgniter\HTTP\ResponseInterface;
use DomainException;

/** Public chat endpoints; a session token isolates each visitor's conversation. */
final class SupportChatController extends BaseController
{
    public function history(): ResponseInterface
    {
        if (! $this->visitorAllowed()) {
            return $this->response->setStatusCode(403)->setJSON(['message' => 'Khu vực quản trị sử dụng hộp thư hỗ trợ riêng.']);
        }
        return $this->response->setJSON((new SupportChatService())->visitorHistory());
    }

    public function send(): ResponseInterface
    {
        if (! $this->visitorAllowed()) {
            return $this->response->setStatusCode(403)->setJSON(['message' => 'Tài khoản này không thể gửi từ chat khách hàng.']);
        }
        try {
            $data = (new SupportChatService())->sendVisitorMessage(
                (string) $this->request->getPost('message'), $this->customerId()
            );
            return $this->response->setJSON($data + ['csrf_hash' => csrf_hash()]);
        } catch (DomainException $error) {
            return $this->response->setStatusCode(422)->setJSON(['message' => $error->getMessage(), 'csrf_hash' => csrf_hash()]);
        }
    }

    public function handoff(): ResponseInterface
    {
        if (! $this->visitorAllowed()) {
            return $this->response->setStatusCode(403)->setJSON(['message' => 'Tài khoản này không thể gửi từ chat khách hàng.']);
        }
        return $this->response->setJSON((new SupportChatService())->requestHuman($this->customerId()) + ['csrf_hash' => csrf_hash()]);
    }

    private function visitorAllowed(): bool
    {
        $user = session()->get(AuthService::SESSION_KEY);
        return ! is_array($user) || ($user['role'] ?? '') === 'CUSTOMER';
    }

    private function customerId(): ?int
    {
        $user = session()->get(AuthService::SESSION_KEY);
        return is_array($user) && ($user['role'] ?? '') === 'CUSTOMER' ? (int) $user['id'] : null;
    }
}
