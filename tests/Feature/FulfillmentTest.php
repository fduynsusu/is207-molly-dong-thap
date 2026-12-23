<?php

namespace Tests\Feature;

use App\Libraries\AuthService;
use App\Libraries\FulfillmentService;
use App\Libraries\SourceAllocationService;
use App\Libraries\SourceConfirmationService;
use CodeIgniter\Test\FeatureTestTrait;
use Config\Database;
use Config\Security;
use Config\Services;
use InvalidArgumentException;
use Tests\Support\ContractTestCase;

final class FulfillmentTest extends ContractTestCase
{
    use FeatureTestTrait;

    public function testBlocksPrepareAndHandoverWithoutSourceOrFullDeposit(): void
    {
        Database::seeder('tests')->call('AuthDemoSeeder');
        $farmAdmin1  = $this->user('farm1@aquafish.local');
        $fulfillment = new FulfillmentService($this->db);

        // 1. Order not yet source-confirmed (stock_deducted_at is NULL).
        $orderId = $this->createOrder(['deposit_amount' => '90000.00', 'goods_total' => '300000.00']);
        $this->addItem($orderId, 'MOLLY-DEN-CAP', 5);
        (new SourceAllocationService($this->db))->proposeInitialAllocation($orderId);

        try {
            $fulfillment->markPreparing($orderId, (int) $farmAdmin1['id'], 'FARM_ADMIN', 1);
            $this->fail('Expected block when source is not confirmed.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('chưa được xác nhận nguồn', $e->getMessage());
        }

        // Confirm source (deduct stock).
        (new SourceConfirmationService($this->db))->confirmAndDeduct($orderId, (int) $farmAdmin1['id'], 'FARM_ADMIN', 1);

        // 2. Deposit unpaid -> still blocked.
        try {
            $fulfillment->markPreparing($orderId, (int) $farmAdmin1['id'], 'FARM_ADMIN', 1);
            $this->fail('Expected block when deposit is unpaid.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('chưa đủ cọc yêu cầu', $e->getMessage());
        }

        // Partial deposit (50,000 < 90,000) -> still blocked.
        $this->addVerifiedPayment($orderId, 'DEPOSIT', '50000.00', 'dep-partial-1');
        try {
            $fulfillment->markPreparing($orderId, (int) $farmAdmin1['id'], 'FARM_ADMIN', 1);
            $this->fail('Expected block when deposit is partial.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('chưa đủ cọc yêu cầu', $e->getMessage());
        }
    }

    public function testSingleOrderLifecycleRecordsHandedOverAtAndKeepsCodRemaining(): void
    {
        Database::seeder('tests')->call('AuthDemoSeeder');
        $farmAdmin1  = $this->user('farm1@aquafish.local');
        $farmAdmin2  = $this->user('farm2@aquafish.local');
        $superAdmin  = $this->user('superadmin@aquafish.local');
        $fulfillment = new FulfillmentService($this->db);

        $orderId = $this->createOrder([
            'goods_total'         => '300000.00',
            'shipping_fee'        => '30000.00',
            'shipping_fee_status' => 'CONFIRMED',
            'deposit_amount'      => '90000.00',
            'payment_status'      => 'DEPOSIT_PAID',
        ]);
        $this->addItem($orderId, 'MOLLY-DEN-CAP', 5);
        (new SourceAllocationService($this->db))->proposeInitialAllocation($orderId);
        (new SourceConfirmationService($this->db))->confirmAndDeduct($orderId, (int) $farmAdmin1['id'], 'FARM_ADMIN', 1);
        $this->addVerifiedPayment($orderId, 'DEPOSIT', '90000.00', 'dep-full-1');

        // Cross-farm admin 2 blocked from viewing/operating farm 1 order.
        $this->withSession([AuthService::SESSION_KEY => $farmAdmin2])
            ->get('/admin/fulfillment/' . $orderId)
            ->assertStatus(403);

        $csrf = $this->csrfPayload();
        $this->withSession([AuthService::SESSION_KEY => $farmAdmin2])
            ->post('/admin/fulfillment/' . $orderId . '/prepare', [$csrf['tokenName'] => $csrf['tokenValue']])
            ->assertStatus(403);

        // Handover before PREPARING is blocked.
        try {
            $fulfillment->handOver($orderId, (int) $farmAdmin1['id'], 'FARM_ADMIN', 1, '2026-12-22 10:00:00');
            $this->fail('Expected block when handing over before PREPARING.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('PREPARING', $e->getMessage());
        }

        // Farm 1 prepares -> hands over -> replay keeps original timestamp.
        $prep = $fulfillment->markPreparing($orderId, (int) $farmAdmin1['id'], 'FARM_ADMIN', 1);
        $this->assertSame('PREPARING', $prep['status']);

        $hand1 = $fulfillment->handOver($orderId, (int) $farmAdmin1['id'], 'FARM_ADMIN', 1, '2026-12-22 10:00:00');
        $this->assertFalse($hand1['replayed']);
        $this->assertSame('HANDED_OVER', $hand1['status']);
        $this->assertSame('2026-12-22 10:00:00', $hand1['handed_over_at']);

        $hand2 = $fulfillment->handOver($orderId, (int) $farmAdmin1['id'], 'FARM_ADMIN', 1, '2026-12-22 11:30:00');
        $this->assertTrue($hand2['replayed']);
        $this->assertSame('2026-12-22 10:00:00', $hand2['handed_over_at']);

        // Only SUPER_ADMIN may mark DELIVERED.
        try {
            $fulfillment->markDelivered($orderId, 'FARM_ADMIN');
            $this->fail('Expected FARM_ADMIN to be blocked from marking DELIVERED.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('Chỉ Admin tổng', $e->getMessage());
        }

        // DELIVERED still shows COD remaining = 330,000 - 90,000 = 240,000.
        $del = $fulfillment->markDelivered($orderId, 'SUPER_ADMIN');
        $this->assertSame('DELIVERED', $del['status']);
        $this->assertSame(240000, $del['cod_remaining']);

        $order = $this->db->table('orders')->where('id', $orderId)->get()->getRowArray();
        $this->assertSame('DELIVERED', $order['status']);
        $this->assertSame('DEPOSIT_PAID', $order['payment_status']);
        $this->assertSame('2026-12-22 10:00:00', $order['handed_over_at']);
    }

    public function testMultiFarmConsolidationRequiresAllFarmsPreparedBeforeHandover(): void
    {
        Database::seeder('tests')->call('AuthDemoSeeder');
        $farmAdmin1  = $this->user('farm1@aquafish.local');
        $farmAdmin2  = $this->user('farm2@aquafish.local');
        $superAdmin  = $this->user('superadmin@aquafish.local');
        $fulfillment = new FulfillmentService($this->db);

        $orderId = $this->createOrder([
            'allocation_type'     => 'MULTI',
            'hub_farm_id'         => 1,
            'goods_total'         => '500000.00',
            'shipping_fee'        => '40000.00',
            'shipping_fee_status' => 'CONFIRMED',
            'deposit_amount'      => '150000.00',
            'payment_status'      => 'DEPOSIT_PAID',
        ]);
        $itemId = $this->addItem($orderId, 'MOLLY-DEN-CON', 150);
        $this->allocate($orderId, [[$itemId, 1, 100], [$itemId, 2, 50]], (int) $superAdmin['id'], 'Gom 2 trại');
        (new SourceConfirmationService($this->db))->confirmAndDeduct($orderId, (int) $superAdmin['id'], 'SUPER_ADMIN');
        $this->addVerifiedPayment($orderId, 'DEPOSIT', '150000.00', 'dep-multi-1');

        $allocs = $fulfillment->currentAllocations($orderId);
        $alloc1 = (int) array_values(array_filter($allocs, static fn ($a) => (int) $a['farm_id'] === 1))[0]['id'];
        $alloc2 = (int) array_values(array_filter($allocs, static fn ($a) => (int) $a['farm_id'] === 2))[0]['id'];

        // Farm 1 prepares its own part; Farm 2 is still CONFIRMED.
        $fulfillment->markPreparing($orderId, (int) $farmAdmin1['id'], 'FARM_ADMIN', 1, $alloc1);

        // Farm 1 cannot prepare Farm 2's allocation.
        try {
            $fulfillment->markPreparing($orderId, (int) $farmAdmin1['id'], 'FARM_ADMIN', 1, $alloc2);
            $this->fail('Expected cross-farm allocation prepare to be blocked.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('chéo trại', $e->getMessage());
        }

        // SUPER_ADMIN cannot hand over while Farm 2 is not prepared.
        try {
            $fulfillment->handOver($orderId, (int) $superAdmin['id'], 'SUPER_ADMIN', null, '2026-12-22 14:00:00');
            $this->fail('Expected handover block until all multi-farm parts are prepared.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('chưa chuẩn bị xong', $e->getMessage());
        }

        // Farm Admin cannot hand over a MULTI order.
        $fulfillment->markPreparing($orderId, (int) $farmAdmin2['id'], 'FARM_ADMIN', 2, $alloc2);
        try {
            $fulfillment->handOver($orderId, (int) $farmAdmin1['id'], 'FARM_ADMIN', 1, '2026-12-22 14:00:00');
            $this->fail('Expected FARM_ADMIN to be blocked from handing over MULTI order.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('chỉ do Admin tổng', $e->getMessage());
        }

        // Once consolidated, SUPER_ADMIN hands over successfully.
        $hand = $fulfillment->handOver($orderId, (int) $superAdmin['id'], 'SUPER_ADMIN', null, '2026-12-22 15:00:00');
        $this->assertSame('HANDED_OVER', $hand['status']);
        $this->assertSame('2026-12-22 15:00:00', $hand['handed_over_at']);
    }

    /**
     * @return array<string, mixed>
     */
    private function user(string $email): array
    {
        $row = $this->db->table('users')->where('email', $email)->get()->getRowArray();
        $this->assertIsArray($row);

        return $row;
    }

    private function addVerifiedPayment(int $orderId, string $kind, string $amount, string $key): void
    {
        $this->db->table('payments')->insert([
            'order_id'        => $orderId,
            'payment_kind'    => $kind,
            'method'          => 'TRANSFER',
            'amount'          => $amount,
            'status'          => 'VERIFIED',
            'paid_at'         => self::NOW,
            'verified_at'     => self::NOW,
            'created_at'      => self::NOW,
            'idempotency_key' => $key,
        ]);
    }

    /**
     * @return array{tokenName:string, tokenValue:string}
     */
    private function csrfPayload(): array
    {
        $security = config(Security::class);
        Services::resetSingle('security');
        $sec = Services::security();

        $_COOKIE[$security->cookieName] = $sec->getHash();

        return [
            'tokenName'  => $sec->getTokenName(),
            'tokenValue' => $sec->getHash(),
        ];
    }
}
