<?php

namespace Tests\Feature;

use App\Libraries\AuthService;
use App\Libraries\B2bEligibilityService;
use App\Libraries\B2bService;
use App\Models\B2bProfileModel;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;
use Config\Database;
use Config\Security;
use Config\Services;

final class B2bWorkflowTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    private \CodeIgniter\Database\BaseConnection $testDb;
    private \CodeIgniter\Database\MigrationRunner $runner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->testDb = Database::connect('tests');
        $this->runner = service('migrations', null, $this->testDb, false);
        $this->runner->setNamespace('App')->setGroup('tests');
        $this->runner->latest();

        Database::seeder('tests')->call('DemoSeeder');
        Database::seeder('tests')->call('AuthDemoSeeder');
    }

    protected function tearDown(): void
    {
        unset($_COOKIE[config(Security::class)->cookieName]);
        Services::resetSingle('security');
        $this->runner->regress(0);
        Database::forge('tests')->dropTable('migrations', true);

        parent::tearDown();
    }

    public function testGuestCanSubmitB2bProfileVerifyOtpAndUseWholesale(): void
    {
        $b2bService = new B2bService($this->testDb);
        $profileId  = $b2bService->submitProfile(null, [
            'business_name'    => 'Trại Cá Cảnh Miền Tây',
            'tax_code'         => '1401234567',
            'business_type'    => 'HOUSEHOLD',
            'business_address' => 'Cao Lãnh, Đồng Tháp',
            'contact_name'     => 'Nguyễn Văn A',
            'email'            => 'guestb2b@example.test',
            'phone'            => '0909111222',
        ], 'private/b2b/sample_doc.pdf');

        // Without approval, eligibility is denied.
        $resPending = $this->withHeaders(['Accept' => 'application/json'])
            ->post('/b2b/check-eligibility', [
                $this->csrfPayload()['tokenName'] => $this->csrfPayload()['tokenValue'],
                'b2b_profile_id'                  => (string) $profileId,
            ]);
        $resPending->assertStatus(403);

        // Super Admin approves profile.
        $superAdmin = $this->findUserByEmail('superadmin@aquafish.local');
        $csrfReview = $this->csrfPayload();
        $reviewRes  = $this->withSession([AuthService::SESSION_KEY => $superAdmin])
            ->post("/admin/b2b/{$profileId}/review", [
                $csrfReview['tokenName'] => $csrfReview['tokenValue'],
                'status'                 => B2bProfileModel::STATUS_APPROVED,
                'review_note'            => 'Hồ sơ hợp lệ',
            ]);
        $reviewRes->assertRedirectTo('/admin/b2b');

        // Approved Guest profile still requires email OTP verification in session.
        $csrfNoOtp = $this->csrfPayload();
        $noOtpRes  = $this->withHeaders(['Accept' => 'application/json'])
            ->post('/b2b/check-eligibility', [
                $csrfNoOtp['tokenName'] => $csrfNoOtp['tokenValue'],
                'b2b_profile_id'        => (string) $profileId,
            ]);
        $noOtpRes->assertStatus(403);

        // Send and verify OTP for Guest.
        $otp = $b2bService->sendGuestOtp($profileId, 'guestb2b@example.test');
        $this->assertNotNull($otp);

        // Wrong OTP must fail.
        $this->assertFalse($b2bService->verifyGuestOtp($profileId, 'guestb2b@example.test', '000000'));

        // Correct OTP via HTTP endpoint marks session verified.
        $csrfOtp = $this->csrfPayload();
        $otpRes  = $this->post('/b2b/verify-otp', [
            $csrfOtp['tokenName'] => $csrfOtp['tokenValue'],
            'profile_id'          => (string) $profileId,
            'email'               => 'guestb2b@example.test',
            'otp'                 => (string) $otp,
        ]);
        $otpRes->assertRedirectTo('/b2b/verify?profile_id=' . $profileId);

        // Now with verified Guest session, wholesale eligibility is 200.
        $csrfOk = $this->csrfPayload();
        $okRes  = $this->withSession([
            B2bEligibilityService::GUEST_VERIFIED_SESSION_KEY => [$profileId => 'guestb2b@example.test'],
        ])->withHeaders(['Accept' => 'application/json'])->post('/b2b/check-eligibility', [
            $csrfOk['tokenName'] => $csrfOk['tokenValue'],
            'b2b_profile_id'     => (string) $profileId,
        ]);
        $okRes->assertStatus(200);
        $json = json_decode($okRes->getJSON(), true);
        $this->assertTrue($json['eligible']);
    }

    public function testCustomerProfileOwnershipAndFourStatusTransitions(): void
    {
        $customer1  = $this->findUserByEmail('customer1@aquafish.local');
        $customer2  = $this->findUserByEmail('customer2@aquafish.local');
        $superAdmin = $this->findUserByEmail('superadmin@aquafish.local');
        $farmAdmin1 = $this->findUserByEmail('farm1@aquafish.local');

        $b2bService = new B2bService($this->testDb);
        $profileId  = $b2bService->submitProfile((int) $customer1['id'], [
            'business_name'    => 'Shop Cá Kiểng Customer 1',
            'tax_code'         => '0312345678',
            'business_type'    => 'PET_SHOP',
            'business_address' => 'Sa Đéc, Đồng Tháp',
            'contact_name'     => 'Trần Thị B',
            'email'            => 'customer1@aquafish.local',
            'phone'            => '0908333444',
        ], 'private/b2b/c1_doc.pdf');

        // Farm Admin cannot access Super Admin B2B review panel.
        $this->withSession([AuthService::SESSION_KEY => $farmAdmin1])
            ->get('/admin/b2b')
            ->assertStatus(403);

        // Unauthenticated Guest or Customer 2 cannot download Customer 1's private document.
        $this->get("/b2b/profiles/{$profileId}/document")->assertStatus(403);
        $this->withSession([AuthService::SESSION_KEY => $customer2])
            ->get("/b2b/profiles/{$profileId}/document")
            ->assertStatus(403);

        // Super Admin marks NEED_MORE_INFO -> Customer 1 resubmits -> PENDING -> Super Admin APPROVES.
        $b2bService->reviewProfile($profileId, (int) $superAdmin['id'], B2bProfileModel::STATUS_NEED_MORE_INFO, 'Bổ sung bản scan rõ hơn');

        $csrfResub = $this->csrfPayload();
        $this->withSession([AuthService::SESSION_KEY => $customer1])
            ->post("/b2b/profiles/{$profileId}/resubmit", [
                $csrfResub['tokenName'] => $csrfResub['tokenValue'],
                'business_name'         => 'Shop Cá Kiểng Customer 1 (Updated)',
                'tax_code'              => '0312345678',
                'business_type'         => 'PET_SHOP',
                'business_address'      => 'Sa Đéc, Đồng Tháp',
                'contact_name'          => 'Trần Thị B',
                'email'                 => 'customer1@aquafish.local',
                'phone'                 => '0908333444',
            ])->assertRedirectTo('/b2b/my-profiles');

        $reloaded = $this->testDb->table('b2b_profiles')->where('id', $profileId)->get()->getRowArray();
        $this->assertSame(B2bProfileModel::STATUS_PENDING, $reloaded['status']);

        $b2bService->reviewProfile($profileId, (int) $superAdmin['id'], B2bProfileModel::STATUS_APPROVED, 'Đã duyệt');

        // Customer 1 is eligible; Customer 2 is rejected.
        $csrf1 = $this->csrfPayload();
        $this->withSession([AuthService::SESSION_KEY => $customer1])
            ->withHeaders(['Accept' => 'application/json'])
            ->post('/b2b/check-eligibility', [
                $csrf1['tokenName'] => $csrf1['tokenValue'],
                'b2b_profile_id'    => (string) $profileId,
            ])->assertStatus(200);

        $csrf2 = $this->csrfPayload();
        $this->withSession([AuthService::SESSION_KEY => $customer2])
            ->withHeaders(['Accept' => 'application/json'])
            ->post('/b2b/check-eligibility', [
                $csrf2['tokenName'] => $csrf2['tokenValue'],
                'b2b_profile_id'    => (string) $profileId,
            ])->assertStatus(403);

        // Super Admin can also reject a profile.
        $b2bService->reviewProfile($profileId, (int) $superAdmin['id'], B2bProfileModel::STATUS_REJECTED, 'Hết hiệu lực ĐKKD');
        $csrf3 = $this->csrfPayload();
        $this->withSession([AuthService::SESSION_KEY => $customer1])
            ->withHeaders(['Accept' => 'application/json'])
            ->post('/b2b/check-eligibility', [
                $csrf3['tokenName'] => $csrf3['tokenValue'],
                'b2b_profile_id'    => (string) $profileId,
            ])->assertStatus(403);
    }

    /**
     * @return array<string, mixed>
     */
    private function findUserByEmail(string $email): array
    {
        $user = $this->testDb->table('users')->where('email', $email)->get()->getRowArray();
        $this->assertIsArray($user);

        return $user;
    }

    /**
     * @return array{tokenName:string, tokenValue:string}
     */
    private function csrfPayload(): array
    {
        $security = config(Security::class);
        Services::resetSingle('security');
        $securityService = Services::security();

        $_COOKIE[$security->cookieName] = $securityService->getHash();

        return [
            'tokenName'  => $securityService->getTokenName(),
            'tokenValue' => $securityService->getHash(),
        ];
    }
}
