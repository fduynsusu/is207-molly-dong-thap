<?php

namespace Tests\Feature;

use App\Libraries\OrderAccessTokenService;
use App\Libraries\OrderRateLimitService;
use CodeIgniter\Test\CIUnitTestCase;

final class OrderAccessSecurityTest extends CIUnitTestCase
{
    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();

        $this->directory = sys_get_temp_dir()
            . '/code14-test-'
            . bin2hex(random_bytes(8));
    }

    protected function tearDown(): void
    {
        // Chỉ xóa dữ liệu rate limit của test hiện tại
        if (is_dir($this->directory)) {
            foreach (glob($this->directory . '/*.json') as $file) {
                unlink($file);
            }

            rmdir($this->directory);
        }

        parent::tearDown();
    }

    // T01: Token đúng định dạng và được hash
    public function testTokenGeneration(): void
    {
        $service = new OrderAccessTokenService();

        $token = $service->generate();

        $this->assertMatchesRegularExpression(
            '/^[a-f0-9]{32}$/',
            $token['secret']
        );

        $this->assertSame(
            hash('sha256', $token['secret']),
            $token['access_token_hash']
        );

        $this->assertNotSame(
            $token['secret'],
            $token['access_token_hash']
        );
    }

    // T02: Hai lần sinh mã phải khác nhau
    public function testTokensAreDifferent(): void
    {
        $service = new OrderAccessTokenService();

        $first = $service->generate();
        $second = $service->generate();

        $this->assertNotSame(
            $first['secret'],
            $second['secret']
        );

        $this->assertNotSame(
            $first['access_token_hash'],
            $second['access_token_hash']
        );
    }

    // T03: Token có thời hạn 72 giờ
    public function testTokenExpiresAfter72Hours(): void
    {
        $service = new OrderAccessTokenService();

        $before = time();
        $token = $service->generate();
        $after = time();

        $expiry = strtotime(
            $token['access_token_expires_at']
        );

        $this->assertGreaterThanOrEqual(
            $before + 72 * 3600,
            $expiry
        );

        $this->assertLessThanOrEqual(
            $after + 72 * 3600,
            $expiry
        );
    }

    // T04: Token hợp lệ được chấp nhận
    public function testValidTokenIsAccepted(): void
    {
        $service = new OrderAccessTokenService();
        $token = $service->generate();

        $this->assertTrue(
            $service->verify(
                $token['secret'],
                $token['access_token_hash'],
                $token['access_token_expires_at']
            )
        );
    }

    // T05: Token sai bị từ chối
    public function testInvalidTokenIsRejected(): void
    {
        $service = new OrderAccessTokenService();
        $token = $service->generate();

        $this->assertFalse(
            $service->verify(
                'wrong-secret',
                $token['access_token_hash'],
                $token['access_token_expires_at']
            )
        );
    }

    // T06: Token hết hạn bị từ chối
    public function testExpiredTokenIsRejected(): void
    {
        $service = new OrderAccessTokenService();
        $token = $service->generate();

        $this->assertFalse(
            $service->verify(
                $token['secret'],
                $token['access_token_hash'],
                date('Y-m-d H:i:s', time() - 1)
            )
        );
    }

    // T07: Token cũ không khớp với hash mới
    public function testOldTokenIsRejectedAfterReplacement(): void
    {
        $service = new OrderAccessTokenService();

        $old = $service->generate();
        $new = $service->generate();

        $this->assertFalse(
            $service->verify(
                $old['secret'],
                $new['access_token_hash'],
                $new['access_token_expires_at']
            )
        );

        $this->assertTrue(
            $service->verify(
                $new['secret'],
                $new['access_token_hash'],
                $new['access_token_expires_at']
            )
        );
    }

    // T08: Chặn lần tra cứu thứ sáu
    public function testLookupBlockedAfterFiveFailures(): void
    {
        $service = new OrderRateLimitService(
            $this->directory
        );

        $ip = '192.0.2.10';
        $calls = 0;

        for ($i = 0; $i < 5; $i++) {
            $result = $service->attemptLookup(
                $ip,
                function () use (&$calls) {
                    $calls++;
                    return null;
                }
            );

            $this->assertNull($result);
        }

        $result = $service->attemptLookup(
            $ip,
            function () use (&$calls) {
                $calls++;
                return ['id' => 1];
            }
        );

        $this->assertNull($result);
        $this->assertSame(5, $calls);
    }

    // T09: IP khác không bị ảnh hưởng
    public function testLookupLimitsAreIndependentByIp(): void
    {
        $service = new OrderRateLimitService(
            $this->directory
        );

        for ($i = 0; $i < 5; $i++) {
            $service->attemptLookup(
                '192.0.2.10',
                static fn() => null
            );
        }

        $result = $service->attemptLookup(
            '192.0.2.20',
            static fn() => ['id' => 1]
        );

        $this->assertSame(['id' => 1], $result);
    }

    // T10: Tra cứu thành công không tăng bộ đếm
    public function testSuccessfulLookupsDoNotCountAsFailures(): void
    {
        $service = new OrderRateLimitService(
            $this->directory
        );

        for ($i = 0; $i < 6; $i++) {
            $result = $service->attemptLookup(
                '192.0.2.10',
                static fn() => ['id' => 1]
            );

            $this->assertSame(['id' => 1], $result);
        }
    }

    // T11: Hết giới hạn sau 15 phút
    public function testLookupLimitExpires(): void
    {
        $service = new OrderRateLimitService(
            $this->directory
        );

        $ip = '192.0.2.10';

        for ($i = 0; $i < 5; $i++) {
            $service->attemptLookup(
                $ip,
                static fn() => null
            );
        }

        // Giả lập các lần thử xảy ra hơn 15 phút trước
        $path = $this->directory . '/'
            . hash('sha256', 'lookup|' . $ip)
            . '.json';

        file_put_contents(
            $path,
            json_encode([
                'attempts' => array_fill(
                    0,
                    5,
                    time() - 901
                ),
            ])
        );

        $result = $service->attemptLookup(
            $ip,
            static fn() => ['id' => 1]
        );

        $this->assertSame(['id' => 1], $result);
    }

    // T12: Giới hạn gửi lại theo IP
    public function testResendCooldownByIp(): void
    {
        $service = new OrderRateLimitService(
            $this->directory
        );

        $this->assertTrue(
            $service->allowResend(
                '192.0.2.10',
                'AQ-TEST001'
            )
        );

        $this->assertFalse(
            $service->allowResend(
                '192.0.2.10',
                'AQ-TEST002'
            )
        );
    }

    // T13: Giới hạn gửi lại theo mã đơn
    public function testResendCooldownByOrder(): void
    {
        $service = new OrderRateLimitService(
            $this->directory
        );

        $this->assertTrue(
            $service->allowResend(
                '192.0.2.10',
                'AQ-TEST001'
            )
        );

        $this->assertFalse(
            $service->allowResend(
                '192.0.2.20',
                'AQ-TEST001'
            )
        );
    }

    // T14: Tối đa ba yêu cầu gửi lại mỗi giờ
    public function testResendHourlyLimit(): void
    {
        $service = new OrderRateLimitService(
            $this->directory
        );

        $ip = '192.0.2.10';

        $this->assertTrue(
            $service->allowResend($ip, 'AQ-TEST001')
        );

        $path = $this->directory . '/'
            . hash('sha256', 'resend_ip|' . $ip)
            . '.json';

        file_put_contents(
            $path,
            json_encode([
                'attempts' => [
                    time() - 300,
                    time() - 200,
                    time() - 100,
                ],
            ])
        );

        $this->assertFalse(
            $service->allowResend($ip, 'AQ-TEST002')
        );
    }
}
