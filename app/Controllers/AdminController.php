<?php

namespace App\Controllers;

use App\Libraries\AuthService;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Database;

/**
 * Minimal admin entry point demonstrating server-side role & farm_id scope enforcement.
 */
class AdminController extends BaseController
{
    public function index(): string
    {
        $auth  = new AuthService();
        $user  = $auth->currentUser();
        $db    = Database::connect();
        $farms = $auth->isSuperAdmin()
            ? $db->table('farms')->orderBy('id', 'ASC')->get()->getResultArray()
            : $db->table('farms')->where('id', (int) ($user['farm_id'] ?? 0))->get()->getResultArray();

        return view('admin/dashboard', [
            'user'  => $user,
            'farms' => $farms,
        ]);
    }

    public function farm(int $farmId): ResponseInterface|string
    {
        $auth = new AuthService();
        if (! $auth->canAccessFarm($farmId)) {
            return $this->response->setStatusCode(403)->setBody(view('errors/html/error_403', [
                'message' => 'Bạn không được phép truy cập dữ liệu ngoài phạm vi trại được phân công.',
            ]));
        }

        $db   = Database::connect();
        $farm = $db->table('farms')->where('id', $farmId)->get()->getRowArray();
        if (! is_array($farm)) {
            return $this->response->setStatusCode(404)->setJSON(['error' => 'Farm not found.']);
        }

        if ($this->request->isAJAX() || str_contains($this->request->getHeaderLine('Accept'), 'application/json')) {
            return $this->response->setJSON([
                'farm' => $farm,
                'user' => $auth->currentUser(),
            ]);
        }

        return view('admin/dashboard', [
            'user'         => $auth->currentUser(),
            'farms'        => [$farm],
            'selectedFarm' => $farm,
        ]);
    }
}
