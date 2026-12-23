<?php

namespace App\Controllers;

use App\Libraries\AuthService;
use App\Libraries\SupportChatService;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;
use DomainException;

/** Staff inbox and approved-care management for CODE-24. */
final class AdminSupportController extends BaseController
{
    public function index(): string
    {
        $user = (new AuthService())->currentUser(false);
        $service = new SupportChatService();
        return view('admin/support/index', [
            'title' => 'Hỗ trợ khách hàng', 'adminActive' => 'support',
            'user' => $user, 'threads' => $service->listThreads(),
            'knowledge' => ($user['role'] ?? '') === 'SUPER_ADMIN' ? $service->knowledgeList() : [],
            'aiConfigured' => SupportChatService::defaultAiClient()->isConfigured(),
        ]);
    }

    public function show(int $threadId): string
    {
        $chat = (new SupportChatService())->staffHistory($threadId);
        if ($chat === null) {
            throw PageNotFoundException::forPageNotFound('Không tìm thấy cuộc trò chuyện.');
        }
        return view('admin/support/show', [
            'title' => 'Hội thoại #' . $threadId, 'adminActive' => 'support',
            'chat' => $chat,
        ]);
    }

    public function reply(int $threadId): RedirectResponse
    {
        try {
            (new SupportChatService())->staffReply(
                $threadId, (int) (new AuthService())->currentUser(false)['id'],
                (string) $this->request->getPost('message')
            );
            return redirect()->to('/admin/support/' . $threadId)->with('success', 'Đã gửi phản hồi.');
        } catch (DomainException $error) {
            return redirect()->to('/admin/support/' . $threadId)->with('error', $error->getMessage());
        }
    }

    public function status(int $threadId): RedirectResponse
    {
        try {
            (new SupportChatService())->setStaffStatus($threadId, (string) $this->request->getPost('status'));
            return redirect()->to('/admin/support/' . $threadId)->with('success', 'Đã cập nhật trạng thái.');
        } catch (DomainException $error) {
            return redirect()->to('/admin/support/' . $threadId)->with('error', $error->getMessage());
        }
    }

    public function addKnowledge(): RedirectResponse
    {
        try {
            (new SupportChatService())->addKnowledge(
                (string) $this->request->getPost('title'), (string) $this->request->getPost('content')
            );
            return redirect()->to('/admin/support')->with('success', 'Đã lưu bài nháp. Hãy kiểm tra và duyệt trước khi bot sử dụng.');
        } catch (DomainException $error) {
            return redirect()->to('/admin/support')->with('error', $error->getMessage());
        }
    }

    public function approveKnowledge(int $id): RedirectResponse
    {
        try {
            (new SupportChatService())->approveKnowledge(
                $id, (int) (new AuthService())->currentUser(false)['id'],
                $this->request->getPost('approved') === '1'
            );
            return redirect()->to('/admin/support')->with('success', 'Đã cập nhật trạng thái duyệt.');
        } catch (DomainException $error) {
            return redirect()->to('/admin/support')->with('error', $error->getMessage());
        }
    }
}
