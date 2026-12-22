<?php

namespace Tests\Feature;

use App\Libraries\AuthService;
use CodeIgniter\Test\FeatureTestTrait;
use Tests\Support\ContractTestCase;

final class AdminStatisticsHttpTest extends ContractTestCase
{
    use FeatureTestTrait;

    public function testSuperAdminCanOpenStatistics(): void
    {
        $admin = $this->createUser('SUPER_ADMIN');

        $this->createOrder([
            'goods_total' => '100000.00',
        ]);

        $page = $this->withSession($this->login($admin))
            ->get('/admin/statistics');

        $page->assertOK();
        $page->assertSee('Tổng quan toàn hệ thống AquaFish');
        $page->assertSee('100.000 đ');
    }

    public function testFarmAdminOnlySeesOwnShare(): void
    {
        $admin = $this->createUser('FARM_ADMIN', 1);

        $orderId = $this->createOrder([
            'subtotal' => '100000.00',
            'goods_total' => '100000.00',
            'deposit_amount' => '30000.00',
            'allocation_type' => 'MULTI',
            'hub_farm_id' => 1,
        ]);

        $item = $this->addItem(
            $orderId, 'MOLLY-DEN-CAP', 10, '10000.00'
        );

        $this->allocate($orderId, [
            [$item, 1, 3],
            [$item, 2, 7],
        ]);

        $page = $this->withSession($this->login($admin))
            ->get('/admin/statistics');

        $page->assertOK();
        $page->assertSee('30.000 đ');
        $page->assertDontSee('70.000 đ');
        $page->assertDontSee('100.000 đ');
        $page->assertDontSee('Tổng quan toàn hệ thống AquaFish');
    }

    public function testCustomerIsForbidden(): void
    {
        $customer = $this->createUser('CUSTOMER');

        $this->withSession($this->login($customer))
            ->get('/admin/statistics')
            ->assertStatus(403);
    }

    private function login(int $id): array
    {
        return [
            AuthService::SESSION_KEY => $this->db
                ->table('users')
                ->where('id', $id)
                ->get()
                ->getRowArray(),
        ];
    }
}