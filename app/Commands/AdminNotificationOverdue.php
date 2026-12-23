<?php

namespace App\Commands;

use App\Libraries\AdminNotificationService;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Config\Database;
use DateTimeImmutable;

final class AdminNotificationOverdue extends BaseCommand
{
    protected $group = 'Orders';
    protected $name = 'code20:notify-overdue';
    protected $description = 'Publish overdue deposit notifications to authorized admins.';
    protected $usage = 'code20:notify-overdue';

    public function run(array $params)
    {
        $now = new DateTimeImmutable();
        $orders = Database::connect()->table('orders')
            ->where('deposit_deadline <', $now->format('Y-m-d H:i:s'))
            ->whereIn('payment_status', ['UNPAID', 'PENDING'])
            ->whereNotIn('status', ['CANCELLED', 'DELIVERED'])
            ->get()->getResultArray();

        $service = new AdminNotificationService();
        $sent = 0;
        foreach ($orders as $order) {
            if ($service->publishOrderEvent((int) $order['id'], 'DEPOSIT_OVERDUE', 'Đơn đã quá hạn đặt cọc. Vui lòng kiểm tra và xử lý.')) {
                $sent++;
            }
        }

        CLI::write("CODE-20 published {$sent} overdue notification(s).", 'green');
        return EXIT_SUCCESS;
    }
}
