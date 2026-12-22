<?php

namespace App\Controllers;

use App\Libraries\AuthService;
use App\Libraries\AdminStatisticsService;
use CodeIgniter\Exceptions\PageNotFoundException;
use InvalidArgumentException;
use Throwable;

class AdminStatisticsController extends BaseController
{
    public function index(): string
    {
        $user = (new AuthService())->currentUser();

        if (
            ! $user
            || ! in_array(
                $user['role'],
                ['SUPER_ADMIN', 'FARM_ADMIN'],
                true
            )
        ) {
            throw PageNotFoundException::forPageNotFound();
        }

        $from = $this->request->getGet('from');
        $to = $this->request->getGet('to');

        $from = is_string($from) ? $from : null;
        $to = is_string($to) ? $to : null;

        $stats = null;
        $error = null;

        try {
            $stats = (new AdminStatisticsService())->summary(
                (int) $user['id'],
                $from,
                $to
            );
        } catch (InvalidArgumentException $e) {
            $error = $e->getMessage();
        } catch (Throwable $e) {
            log_message(
                'error',
                'CODE-21 statistics: ' . $e->getMessage()
            );

            $error = 'Không thể tổng hợp số liệu. Vui lòng kiểm tra dữ liệu.';
        }

        return view('admin/statistics/index', [
            'title'       => 'Thống kê quản trị',
            'adminActive' => 'stats',
            'adminCrumb'  => 'Quản trị / Thống kê',
            'adminBack'   => [site_url('admin'), 'Quản trị'],
            'stats'       => $stats,
            'error'       => $error,
            'from'        => $from,
            'to'          => $to,
        ]);
    }
}