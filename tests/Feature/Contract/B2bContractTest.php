<?php

namespace Tests\Feature\Contract;

use Tests\Support\ContractTestCase;

/** CODE-04 · Nhóm B2B (docs/code-04-contract.md §5.4 B1–B4). */
final class B2bContractTest extends ContractTestCase
{
    public function testGuestProfileHasNoUserAndStartsPending(): void
    {
        $profileId = $this->createProfile(null);

        $profile = $this->db->table('b2b_profiles')->where('id', $profileId)->get()->getRow();
        $this->assertNull($profile->user_id);
        $this->assertSame('PENDING', $profile->status);
        $this->assertNull($profile->reviewed_by);
    }

    public function testReviewRecordsReviewerAndTime(): void
    {
        $superAdmin = $this->createUser('SUPER_ADMIN');
        $profileId = $this->createProfile(null);

        foreach (['NEED_MORE_INFO', 'PENDING', 'APPROVED'] as $status) {
            $this->db->table('b2b_profiles')->where('id', $profileId)
                ->update(['status' => $status, 'reviewed_by' => $superAdmin, 'reviewed_at' => self::NOW]);
        }

        $profile = $this->db->table('b2b_profiles')->where('id', $profileId)->get()->getRow();
        $this->assertSame('APPROVED', $profile->status);
        $this->assertSame((string) $superAdmin, (string) $profile->reviewed_by);
    }

    public function testOnlyOneWholesalePricePerSku(): void
    {
        $this->assertSame(1062, $this->insertErrorCode('b2b_prices', ['sku_id' => 1, 'unit_price' => '1000.00']));
    }

    /** B4 reference rule: APPROVED and owned by the session customer (or Guest verified by profile email). */
    public function testWholesaleEligibilityRequiresApprovedProfileOfTheBuyer(): void
    {
        $owner = $this->createUser('CUSTOMER');
        $other = $this->createUser('CUSTOMER');
        $approvedOwn = $this->createProfile($owner, 'APPROVED');
        $pendingOwn = $this->createProfile($owner, 'PENDING');
        $approvedGuest = $this->createProfile(null, 'APPROVED', 'shop@example.test');

        $this->assertTrue($this->customerMayUse($approvedOwn, $owner));
        $this->assertFalse($this->customerMayUse($approvedOwn, $other));
        $this->assertFalse($this->customerMayUse($pendingOwn, $owner));
        $this->assertTrue($this->guestMayUse($approvedGuest, 'shop@example.test'));
        $this->assertFalse($this->guestMayUse($approvedGuest, 'someone@example.test'));
        $this->assertFalse($this->guestMayUse($approvedOwn, 'shop@example.test'));
    }

    public function testB2bOrderStoresWholesalePriceWithoutB2cDiscount(): void
    {
        $owner = $this->createUser('CUSTOMER');
        $profileId = $this->createProfile($owner, 'APPROVED');
        $wholesale = $this->db->table('b2b_prices')->where('sku_id', 2)->get()->getRow()->unit_price;

        // 30 × 36.000 = 1.080.000đ ≥ 1.000.000đ would earn 10% under B2C, but B2B gets 0%.
        $orderId = $this->createOrder([
            'customer_id' => $owner, 'b2b_profile_id' => $profileId, 'order_type' => 'B2B',
            'subtotal' => '1080000.00', 'discount_rate' => 0, 'discount_amount' => 0,
            'goods_total' => '1080000.00', 'deposit_amount' => (string) round(1080000 * 0.30, -3),
        ]);
        $this->addItem($orderId, 'MOLLY-DEN-CAP', 30, $wholesale);

        $order = $this->db->table('orders')->where('id', $orderId)->get()->getRowArray();
        $this->assertSame('B2B', $order['order_type']);
        $this->assertSame('0.0000', $order['discount_rate']);
        $this->assertSame('324000.00', $order['deposit_amount']);
        $this->assertSame('36000.00', $this->db->table('order_items')->where('order_id', $orderId)->get()->getRow()->unit_price);
    }

    private function createProfile(?int $userId, string $status = 'PENDING', string $email = 'b2b@example.test'): int
    {
        $this->db->table('b2b_profiles')->insert([
            'user_id' => $userId, 'business_name' => 'Cửa hàng cá demo', 'tax_code' => '0000000000',
            'business_type' => 'HOUSEHOLD', 'business_address' => 'Đồng Tháp', 'contact_name' => 'Người liên hệ',
            'email' => $email, 'phone' => '0900000001', 'document_url' => 'private/b2b/demo.pdf', 'status' => $status,
        ]);

        return (int) $this->db->insertID();
    }

    private function customerMayUse(int $profileId, int $sessionUserId): bool
    {
        return $this->db->table('b2b_profiles')
            ->where(['id' => $profileId, 'status' => 'APPROVED', 'user_id' => $sessionUserId])->countAllResults() === 1;
    }

    /** $verifiedEmail = email proven by the OTP flow (decision L5). */
    private function guestMayUse(int $profileId, string $verifiedEmail): bool
    {
        return $this->db->table('b2b_profiles')
            ->where(['id' => $profileId, 'status' => 'APPROVED', 'email' => $verifiedEmail])
            ->where('user_id', null)->countAllResults() === 1;
    }
}
