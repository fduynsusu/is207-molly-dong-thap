<?php

namespace App\Controllers;

use App\Libraries\AuthService;
use App\Libraries\B2bService;
use App\Models\B2bProfileModel;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Database;
use InvalidArgumentException;

/**
 * Super Admin controller for reviewing B2B wholesale profiles across all 4 statuses
 * and viewing private B2B documents.
 */
class AdminB2bController extends BaseController
{
    public function index(): string
    {
        $statusFilter = trim((string) ($this->request->getGet('status') ?? ''));
        $db           = Database::connect();

        $builder = $db->table('b2b_profiles bp')
            ->select('bp.*, u.full_name AS customer_name, r.full_name AS reviewer_name')
            ->join('users u', 'u.id = bp.user_id', 'left')
            ->join('users r', 'r.id = bp.reviewed_by', 'left')
            ->orderBy('bp.id', 'DESC');

        if ($statusFilter !== '' && in_array($statusFilter, B2bProfileModel::VALID_STATUSES, true)) {
            $builder->where('bp.status', $statusFilter);
        }

        return view('admin/b2b/index', [
            'user'         => (new AuthService())->currentUser(),
            'profiles'     => $builder->get()->getResultArray(),
            'statusFilter' => $statusFilter,
            'statuses'     => B2bProfileModel::VALID_STATUSES,
        ]);
    }

    public function review(int $id): RedirectResponse
    {
        $user   = (new AuthService())->currentUser();
        $status = trim((string) $this->request->getPost('status'));
        $note   = (string) ($this->request->getPost('review_note') ?? '');

        try {
            (new B2bService())->reviewProfile($id, (int) ($user['id'] ?? 0), $status, $note);

            return redirect()->to('/admin/b2b')->with('success', "Đã cập nhật hồ sơ B2B #{$id} sang trạng thái {$status}.");
        } catch (InvalidArgumentException $exception) {
            return redirect()->back()->with('error', $exception->getMessage());
        }
    }

    public function document(int $id): ResponseInterface
    {
        $profile = Database::connect()->table('b2b_profiles')->where('id', $id)->get()->getRowArray();
        if (! is_array($profile)) {
            return $this->response->setStatusCode(404)->setBody('Không tìm thấy hồ sơ B2B.');
        }

        $relativePath = (string) $profile['document_url'];
        if (! str_starts_with($relativePath, 'private/b2b/')) {
            return $this->response->setStatusCode(404)->setBody('Tài liệu không tồn tại.');
        }

        $filename = basename($relativePath);
        $fullPath = WRITEPATH . 'uploads/b2b/' . $filename;
        if (! is_file($fullPath)) {
            return $this->response->setStatusCode(404)->setBody('Tài liệu không tồn tại.');
        }

        return $this->response->download($fullPath, null)->setFileName($filename);
    }
}
