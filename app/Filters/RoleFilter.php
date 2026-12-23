<?php

namespace App\Filters;

use App\Libraries\AuthService;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Services;

/**
 * Enforces server-side role-based access control.
 * Usage in routes: ['filter' => 'role:SUPER_ADMIN'] or ['filter' => 'role:FARM_ADMIN,SUPER_ADMIN']
 */
class RoleFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        $auth = new AuthService();
        if (! $auth->check()) {
            if ($this->expectsJson($request)) {
                return Services::response()
                    ->setStatusCode(401)
                    ->setJSON(['error' => 'Unauthenticated.']);
            }

            return redirect()->to('/login')->with('error', 'Vui lòng đăng nhập để tiếp tục.');
        }

        $allowedRoles = is_array($arguments) ? array_values(array_filter($arguments, static fn ($r): bool => $r !== '')) : [];
        if ($allowedRoles === [] || $auth->hasRole($allowedRoles)) {
            return null;
        }

        if ($this->expectsJson($request)) {
            return Services::response()
                ->setStatusCode(403)
                ->setJSON(['error' => 'Forbidden: insufficient role permissions.']);
        }

        return Services::response()
            ->setStatusCode(403)
            ->setBody(view('errors/html/error_403', [
                'message' => 'Bạn không có quyền truy cập chức năng này.',
            ]));
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
    }

    private function expectsJson(RequestInterface $request): bool
    {
        if ($request instanceof IncomingRequest && $request->isAJAX()) {
            return true;
        }

        return str_contains($request->getHeaderLine('Accept'), 'application/json');
    }
}
