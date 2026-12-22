<?php

namespace App\Filters;

use App\Libraries\AuthService;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Services;

/**
 * Ensures the request has an active authenticated session.
 */
class AuthFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        $auth = new AuthService();
        if ($auth->check()) {
            return null;
        }

        if ($this->expectsJson($request)) {
            return Services::response()
                ->setStatusCode(401)
                ->setJSON(['error' => 'Unauthenticated.']);
        }

        return redirect()->to('/login')->with('error', 'Vui lòng đăng nhập để tiếp tục.');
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
