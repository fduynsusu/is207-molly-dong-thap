<?php

namespace Tests\Feature;

use App\Libraries\AuthService;
use App\Libraries\CancellationService;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\Test\FeatureTestTrait;
use Config\Security;
use Config\Services;
use Tests\Support\ContractTestCase;

final class AdminCancellationHttpTest extends ContractTestCase
{
    use FeatureTestTrait;

    public function testSuperAdminCanOpenCancellationPages(): void
    {
        $admin = $this->createUser('SUPER_ADMIN');
        $orderId = $this->createOrder();

        $this->withSession($this->login($admin))
            ->get('/admin/cancellations')
            ->assertOK();

        $this->withSession($this->login($admin))
            ->get('/admin/cancellations/' . $orderId)
            ->assertOK();
    }

    public function testCustomerCannotAccessCancellationAdmin(): void
    {
        $customer = $this->createUser('CUSTOMER');

        $this->withSession($this->login($customer))
            ->get('/admin/cancellations')
            ->assertStatus(403);
    }

    public function testAdminCannotAccessAnotherFarmOrder(): void
    {
        $admin = $this->createUser('FARM_ADMIN', 2);

        $orderId = $this->createOrder([
            'allocation_type' => 'SINGLE',
        ]);

        $item = $this->addItem($orderId, 'MOLLY-DEN-CAP', 5);

        $this->allocate($orderId, [[$item, 1, 5]]);

        try {
            $result = $this->withSession($this->login($admin))
                ->get('/admin/cancellations/' . $orderId);

            $result->assertStatus(404);

        } catch (PageNotFoundException) {
            $this->addToAssertionCount(1);
        }
    }

    public function testCancellationThroughPostCreatesRefund(): void
    {
        $admin = $this->createUser('SUPER_ADMIN');
        $orderId = $this->createOrder();

        $this->deposit($orderId, $admin);

        $this->withSession($this->login($admin))
            ->post(
                '/admin/cancellations/' . $orderId . '/cancel',
                $this->csrf([
                    'cancelled_by' => 'SELLER',
                    'reason' => 'Thieu hang',
                ])
            )
            ->assertRedirectTo(
                site_url('admin/cancellations/' . $orderId)
            );

        $this->assertSame(
            'CANCELLED',
            $this->order($orderId)['status']
        );

        $this->assertSame(1, $this->rows('refunds'));
    }

    public function testSuperAdminCanCompleteRefundThroughPost(): void
    {
        $admin = $this->createUser('SUPER_ADMIN');
        $orderId = $this->createOrder();

        $this->deposit($orderId, $admin);

        $cancel = (new CancellationService($this->db))
            ->cancel($orderId, $admin, 'SELLER', 'Thieu hang');

        $refundId = (int) $cancel['refund']['id'];

        $this->withSession($this->login($admin))
            ->post(
                '/admin/cancellations/' . $orderId . '/refund/' . $refundId,
                $this->csrf([
                    'decision' => 'COMPLETED',
                    'reference_code' => 'HTTP-REF-001',
                ])
            )
            ->assertRedirectTo(
                site_url('admin/cancellations/' . $orderId)
            );

        $this->assertSame(
            'REFUNDED',
            $this->order($orderId)['payment_status']
        );
    }

    public function testFarmAdminCannotCompleteRefund(): void
    {
        $admin = $this->createUser('SUPER_ADMIN');
        $farmAdmin = $this->createUser('FARM_ADMIN', 1);
        $orderId = $this->createOrder();

        $this->deposit($orderId, $admin);

        $cancel = (new CancellationService($this->db))
            ->cancel($orderId, $admin, 'SELLER', 'Thieu hang');

        $refundId = (int) $cancel['refund']['id'];

        $this->withSession($this->login($farmAdmin))
            ->post(
                '/admin/cancellations/' . $orderId . '/refund/' . $refundId,
                $this->csrf([
                    'decision' => 'COMPLETED',
                    'reference_code' => 'UNAUTHORIZED',
                ])
            )
            ->assertStatus(403);

        $refund = $this->db->table('refunds')
            ->where('id', $refundId)
            ->get()
            ->getRowArray();

        $this->assertSame('PENDING', $refund['status']);
    }

    public function testCancelledMultiOrderDoesNotExposeMoneyToFarmAdmin(): void
    {
        $admin = $this->createUser('SUPER_ADMIN');
        $farmAdmin = $this->createUser('FARM_ADMIN', 1);

        $orderId = $this->createOrder([
            'allocation_type' => 'MULTI',
            'hub_farm_id' => 1,
        ]);

        $item = $this->addItem($orderId, 'MOLLY-DEN-CAP', 5);

        $this->allocate($orderId, [
            [$item, 1, 2],
            [$item, 2, 3],
        ]);

        $this->deposit($orderId, $admin);

        (new CancellationService($this->db))
            ->cancel($orderId, $admin, 'SELLER', 'Thieu hang');

        $page = $this->withSession($this->login($farmAdmin))
            ->get('/admin/cancellations/' . $orderId);

        $page->assertOK();
        $page->assertDontSee('Xử lý tiền cọc');
        $page->assertDontSee('90.000 đ');
    }

    private function login(int $id): array
    {
        $user = $this->db->table('users')
            ->where('id', $id)
            ->get()
            ->getRowArray();

        return [AuthService::SESSION_KEY => $user];
    }

    private function csrf(array $form): array
    {
        $config = config(Security::class);

        Services::resetSingle('security');

        $security = Services::security();

        $_COOKIE[$config->cookieName] = $security->getHash();

        return $form + [
            $security->getTokenName() => $security->getHash(),
        ];
    }

    private function deposit(int $orderId, int $admin): void
    {
        $this->db->table('payments')->insert([
            'order_id' => $orderId,
            'payment_kind' => 'DEPOSIT',
            'method' => 'TRANSFER',
            'amount' => '90000.00',
            'status' => 'VERIFIED',
            'verified_by' => $admin,
            'verified_at' => self::NOW,
            'paid_at' => self::NOW,
            'created_at' => self::NOW,
            'idempotency_key' => 'payment-' . bin2hex(random_bytes(8)),
        ]);
    }

    private function order(int $id): array
    {
        return $this->db->table('orders')
            ->where('id', $id)
            ->get()
            ->getRowArray();
    }
}