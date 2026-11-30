<?php

namespace App\Database\Seeds;

use App\Models\UserModel;
use CodeIgniter\Database\Seeder;
use RuntimeException;

/**
 * Seeds fake/demo accounts for testing Customer, Farm Admin, and Super Admin RBAC.
 */
final class AuthDemoSeeder extends Seeder
{
    public const DEFAULT_DEMO_PASSWORD = 'Password123!';

    public function run(): void
    {
        if (ENVIRONMENT === 'production') {
            throw new RuntimeException('AuthDemoSeeder is disabled in production.');
        }

        $farm1 = $this->db->table('farms')->where('id', 1)->get()->getRowArray();
        $farm2 = $this->db->table('farms')->where('id', 2)->get()->getRowArray();
        if (! is_array($farm1) || ! is_array($farm2)) {
            throw new RuntimeException('AuthDemoSeeder requires farms #1 and #2 (run DemoSeeder first).');
        }

        $accounts = [
            [
                'full_name' => 'Admin Tổng Demo',
                'email'     => 'superadmin@aquafish.local',
                'role'      => UserModel::ROLE_SUPER_ADMIN,
                'farm_id'   => null,
                'phone'     => '0901000001',
                'is_active' => 1,
            ],
            [
                'full_name' => 'Admin Trại Cao Lãnh Demo',
                'email'     => 'farm1@aquafish.local',
                'role'      => UserModel::ROLE_FARM_ADMIN,
                'farm_id'   => 1,
                'phone'     => '0901000002',
                'is_active' => 1,
            ],
            [
                'full_name' => 'Admin Trại Sa Đéc Demo',
                'email'     => 'farm2@aquafish.local',
                'role'      => UserModel::ROLE_FARM_ADMIN,
                'farm_id'   => 2,
                'phone'     => '0901000003',
                'is_active' => 1,
            ],
            [
                'full_name' => 'Khách Hàng Demo 1',
                'email'     => 'customer1@aquafish.local',
                'role'      => UserModel::ROLE_CUSTOMER,
                'farm_id'   => null,
                'phone'     => '0902000001',
                'is_active' => 1,
            ],
            [
                'full_name' => 'Khách Hàng Demo 2',
                'email'     => 'customer2@aquafish.local',
                'role'      => UserModel::ROLE_CUSTOMER,
                'farm_id'   => null,
                'phone'     => '0902000002',
                'is_active' => 1,
            ],
        ];

        foreach ($accounts as $account) {
            $exists = $this->db->table('users')->where('email', $account['email'])->countAllResults();
            if ($exists > 0) {
                continue;
            }

            $account['password_hash'] = password_hash(self::DEFAULT_DEMO_PASSWORD, PASSWORD_DEFAULT);
            if ($this->db->table('users')->insert($account) === false) {
                throw new RuntimeException('Failed to seed demo user: ' . $account['email']);
            }
        }
    }
}
