<?php

namespace Tests\Feature;

use App\Database\Seeds\AuthDemoSeeder;
use App\Libraries\AuthService;
use App\Models\UserModel;
use CodeIgniter\Security\Exceptions\SecurityException;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;
use Config\Database;
use Config\Security;
use Config\Services;

final class AuthAndRbacTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    private \CodeIgniter\Database\BaseConnection $db;
    private \CodeIgniter\Database\MigrationRunner $runner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->db = Database::connect('tests');
        $this->runner = service('migrations', null, $this->db, false);
        $this->runner->setNamespace('App')->setGroup('tests');
        $this->runner->latest();

        Database::seeder('tests')->call('DemoSeeder');
        Database::seeder('tests')->call('AuthDemoSeeder');
    }

    protected function tearDown(): void
    {
        Services::resetSingle('security');
        $this->runner->regress(0);
        Database::forge('tests')->dropTable('migrations', true);

        parent::tearDown();
    }

    public function testRegisterHashesPasswordAndForcesCustomerRole(): void
    {
        $csrf = $this->csrfPayload();

        $result = $this->withHeaders(['Cookie' => $csrf['cookie']])
            ->post('/register', [
                $csrf['tokenName'] => $csrf['tokenValue'],
                'full_name'        => 'Nguyen Van Test',
                'email'            => 'newcustomer@aquafish.local',
                'phone'            => '0909123456',
                'password'         => 'StrongPass123!',
                'password_confirm' => 'StrongPass123!',
                // Attempted privilege escalation must be ignored:
                'role'             => UserModel::ROLE_SUPER_ADMIN,
                'farm_id'          => 1,
            ]);

        $result->assertRedirectTo('/account/profile');

        $created = $this->db->table('users')
            ->where('email', 'newcustomer@aquafish.local')
            ->get()
            ->getRowArray();

        $this->assertIsArray($created);
        $this->assertSame(UserModel::ROLE_CUSTOMER, $created['role']);
        $this->assertNull($created['farm_id']);
        $this->assertSame(1, (int) $created['is_active']);
        $this->assertNotSame('StrongPass123!', $created['password_hash']);
        $this->assertTrue(password_verify('StrongPass123!', $created['password_hash']));
    }

    public function testWriteRequestsWithoutCsrfTokenAreRejected(): void
    {
        $this->expectException(SecurityException::class);

        $this->post('/register', [
            'full_name'        => 'No CSRF User',
            'email'            => 'nocsrf@aquafish.local',
            'password'         => 'StrongPass123!',
            'password_confirm' => 'StrongPass123!',
        ]);
    }

    public function testLoginLogoutAndProfileUpdateForOwnAccountOnly(): void
    {
        $customer1 = $this->findUserByEmail('customer1@aquafish.local');
        $customer2 = $this->findUserByEmail('customer2@aquafish.local');

        // Guest is redirected to login when accessing profile.
        $guestResult = $this->get('/account/profile');
        $guestResult->assertRedirectTo('/login');

        // Login as customer1.
        $csrf = $this->csrfPayload();
        $loginResult = $this->withHeaders(['Cookie' => $csrf['cookie']])
            ->post('/login', [
                $csrf['tokenName'] => $csrf['tokenValue'],
                'email'            => 'customer1@aquafish.local',
                'password'         => AuthDemoSeeder::DEFAULT_DEMO_PASSWORD,
            ]);
        $loginResult->assertRedirectTo('/account/profile');

        // Customer1 updates own profile; role/farm_id escalation fields are ignored.
        $csrfUpdate = $this->csrfPayload();
        $updateResult = $this->withSession([AuthService::SESSION_KEY => $customer1])
            ->withHeaders(['Cookie' => $csrfUpdate['cookie']])
            ->post('/account/profile', [
                $csrfUpdate['tokenName'] => $csrfUpdate['tokenValue'],
                'full_name'              => 'Khach Hang Da Sua',
                'phone'                  => '0911222333',
                'role'                   => UserModel::ROLE_SUPER_ADMIN,
                'farm_id'                => 1,
            ]);
        $updateResult->assertRedirectTo('/account/profile');

        $reloaded1 = $this->findUserByEmail('customer1@aquafish.local');
        $this->assertSame('Khach Hang Da Sua', $reloaded1['full_name']);
        $this->assertSame('0911222333', $reloaded1['phone']);
        $this->assertSame(UserModel::ROLE_CUSTOMER, $reloaded1['role']);
        $this->assertNull($reloaded1['farm_id']);

        // Customer1 cannot target customer2's id.
        $csrfTamper = $this->csrfPayload();
        $tamperResult = $this->withSession([AuthService::SESSION_KEY => $customer1])
            ->withHeaders(['Cookie' => $csrfTamper['cookie']])
            ->post('/account/profile', [
                $csrfTamper['tokenName'] => $csrfTamper['tokenValue'],
                'user_id'                => $customer2['id'],
                'full_name'              => 'Hacked Name',
            ]);
        $tamperResult->assertStatus(403);

        $reloaded2 = $this->findUserByEmail('customer2@aquafish.local');
        $this->assertSame($customer2['full_name'], $reloaded2['full_name']);

        // Logout clears session.
        $csrfLogout = $this->csrfPayload();
        $logoutResult = $this->withSession([AuthService::SESSION_KEY => $reloaded1])
            ->withHeaders(['Cookie' => $csrfLogout['cookie']])
            ->post('/logout', [
                $csrfLogout['tokenName'] => $csrfLogout['tokenValue'],
            ]);
        $logoutResult->assertRedirectTo('/login');
    }

    public function testRoleAndFarmScopeIsolation(): void
    {
        $customer   = $this->findUserByEmail('customer1@aquafish.local');
        $farmAdmin1 = $this->findUserByEmail('farm1@aquafish.local');
        $superAdmin = $this->findUserByEmail('superadmin@aquafish.local');

        // Customer cannot access admin routes.
        $this->withSession([AuthService::SESSION_KEY => $customer])
            ->get('/admin')
            ->assertStatus(403);
        $this->withSession([AuthService::SESSION_KEY => $customer])
            ->get('/admin/farms/1')
            ->assertStatus(403);

        // Farm Admin 1 can access farm 1, but is blocked from farm 2 and farm_id=2 param.
        $this->withSession([AuthService::SESSION_KEY => $farmAdmin1])
            ->get('/admin/farms/1')
            ->assertStatus(200);
        $this->withSession([AuthService::SESSION_KEY => $farmAdmin1])
            ->get('/admin/farms/2')
            ->assertStatus(403);
        $this->withSession([AuthService::SESSION_KEY => $farmAdmin1])
            ->get('/admin/farms/1?farm_id=2')
            ->assertStatus(403);

        // Super Admin can access both farm 1 and farm 2.
        $this->withSession([AuthService::SESSION_KEY => $superAdmin])
            ->get('/admin/farms/1')
            ->assertStatus(200);
        $this->withSession([AuthService::SESSION_KEY => $superAdmin])
            ->get('/admin/farms/2')
            ->assertStatus(200);
    }

    /**
     * @return array<string, mixed>
     */
    private function findUserByEmail(string $email): array
    {
        $row = $this->db->table('users')->where('email', $email)->get()->getRowArray();
        $this->assertIsArray($row);

        return (new AuthService())->sanitizeUser($row);
    }

    /**
     * @return array{tokenName:string, tokenValue:string, cookie:string}
     */
    private function csrfPayload(): array
    {
        $security   = config(Security::class);
        $tokenName  = $security->tokenName;
        $cookieName = $security->cookieName;
        $tokenValue = bin2hex(random_bytes(16));

        return [
            'tokenName'  => $tokenName,
            'tokenValue' => $tokenValue,
            'cookie'     => $cookieName . '=' . $tokenValue,
        ];
    }
}
