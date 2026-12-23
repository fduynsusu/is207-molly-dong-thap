<?php

namespace App\Libraries;

use App\Models\B2bProfileModel;
use CodeIgniter\Database\BaseConnection;
use Config\Database;

/**
 * Shared wholesale eligibility & pricing contract for Cart (CODE-08) and Checkout (CODE-11).
 */
class B2bEligibilityService
{
    public const GUEST_VERIFIED_SESSION_KEY = 'verified_b2b_guest_profiles';

    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? Database::connect();
    }

    /**
     * Verify whether a buyer may apply B2B wholesale pricing using $profileId.
     *
     * @return array{eligible:bool, reason:string, profile:?array<string,mixed>}
     */
    public function checkEligibility(
        int $profileId,
        ?int $sessionCustomerId = null,
        ?string $verifiedGuestEmail = null
    ): array {
        if ($profileId <= 0) {
            return ['eligible' => false, 'reason' => 'Mã hồ sơ B2B không hợp lệ.', 'profile' => null];
        }

        $profile = $this->db->table('b2b_profiles')->where('id', $profileId)->get()->getRowArray();
        if (! is_array($profile)) {
            return ['eligible' => false, 'reason' => 'Không tìm thấy hồ sơ B2B.', 'profile' => null];
        }

        if ($profile['status'] !== B2bProfileModel::STATUS_APPROVED) {
            return [
                'eligible' => false,
                'reason'   => 'Hồ sơ B2B chưa được duyệt (trạng thái hiện tại: ' . $profile['status'] . ').',
                'profile'  => $profile,
            ];
        }

        // Customer-owned profile: must match the authenticated Customer's user_id.
        if ($profile['user_id'] !== null) {
            if ($sessionCustomerId === null || (int) $profile['user_id'] !== $sessionCustomerId) {
                return [
                    'eligible' => false,
                    'reason'   => 'Hồ sơ B2B thuộc tài khoản khác hoặc bạn chưa đăng nhập đúng tài khoản.',
                    'profile'  => $profile,
                ];
            }

            return ['eligible' => true, 'reason' => 'Hợp lệ (Customer).', 'profile' => $profile];
        }

        // Guest profile (user_id IS NULL): requires email OTP verification in session.
        if ($sessionCustomerId !== null) {
            return [
                'eligible' => false,
                'reason'   => 'Tài khoản Customer chỉ được dùng hồ sơ B2B gắn với tài khoản của mình.',
                'profile'  => $profile,
            ];
        }

        $cleanVerified = $verifiedGuestEmail !== null ? mb_strtolower(trim($verifiedGuestEmail)) : '';
        $profileEmail  = mb_strtolower(trim((string) $profile['email']));
        if ($cleanVerified === '' || $cleanVerified !== $profileEmail) {
            return [
                'eligible' => false,
                'reason'   => 'Hồ sơ B2B Guest chưa được xác minh qua email đăng ký.',
                'profile'  => $profile,
            ];
        }

        return ['eligible' => true, 'reason' => 'Hợp lệ (Guest đã xác minh email).', 'profile' => $profile];
    }

    /**
     * Convenience helper reading current session (Customer or verified Guest).
     *
     * @return array{eligible:bool, reason:string, profile:?array<string,mixed>}
     */
    public function checkSessionEligibility(int $profileId): array
    {
        $auth         = new AuthService();
        $user         = $auth->currentUser();
        $customerId   = ($user !== null && ($user['role'] ?? '') === 'CUSTOMER') ? (int) $user['id'] : null;
        $verifiedMap  = session()->get(self::GUEST_VERIFIED_SESSION_KEY);
        $guestEmail   = is_array($verifiedMap) && isset($verifiedMap[$profileId])
            ? (string) $verifiedMap[$profileId]
            : null;

        return $this->checkEligibility($profileId, $customerId, $guestEmail);
    }

    public function getWholesaleUnitPrice(int $skuId): ?string
    {
        $row = $this->db->table('b2b_prices')->where('sku_id', $skuId)->get()->getRowArray();

        return is_array($row) ? (string) $row['unit_price'] : null;
    }
}
