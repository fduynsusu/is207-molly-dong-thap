<?php

namespace App\Filters;

use App\Libraries\AuthService;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Services;

/**
 * Enforces farm_id isolation: FARM_ADMIN can only access their assigned farm_id.
 * SUPER_ADMIN can access any farm_id.
 */
class FarmScopeFilter implements FilterInterface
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

        if (! $auth->isSuperAdmin() && ! $auth->isFarmAdmin()) {
            return $this->forbidden($request, 'Bạn không có quyền quản trị trại.');
        }

        foreach ($this->extractFarmIds($request) as $targetFarmId) {
            if (! $auth->canAccessFarm($targetFarmId)) {
                return $this->forbidden($request, 'Bạn không được phép truy cập dữ liệu ngoài phạm vi trại được phân công.');
            }
        }

        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
    }

    /**
     * Collect any farm_id specified in route URI (`/farms/{id}`) or request parameters.
     *
     * @return list<int>
     */
    private function extractFarmIds(RequestInterface $request): array
    {
        $farmIds  = [];
        $segments = $request->getUri()->getSegments();
        $count    = count($segments);

        for ($i = 0; $i < $count - 1; $i++) {
            if ($segments[$i] === 'farms' && ctype_digit((string) $segments[$i + 1])) {
                $farmIds[] = (int) $segments[$i + 1];
            }
        }

        if ($request instanceof IncomingRequest) {
            $paramFarmId = $request->getGetPost('farm_id');
            if ($paramFarmId !== null && $paramFarmId !== '') {
                $farmIds[] = is_numeric($paramFarmId) ? (int) $paramFarmId : -1;
            }
        }

        return array_values(array_unique($farmIds));
    }

    private function forbidden(RequestInterface $request, string $message): ResponseInterface
    {
        if ($this->expectsJson($request)) {
            return Services::response()
                ->setStatusCode(403)
                ->setJSON(['error' => $message]);
        }

        return Services::response()
            ->setStatusCode(403)
            ->setBody(view('errors/html/error_403', ['message' => $message]));
    }

    private function expectsJson(RequestInterface $request): bool
    {
        if ($request instanceof IncomingRequest && $request->isAJAX()) {
            return true;
        }

        return str_contains($request->getHeaderLine('Accept'), 'application/json');
    }
}
