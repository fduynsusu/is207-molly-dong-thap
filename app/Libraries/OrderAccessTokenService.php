<?php

namespace App\Libraries;

final class OrderAccessTokenService
{
    private const TOKEN_TTL_SECONDS = 72 * 3600;

    // Sinh mã tra cứu mới
    public function generate(): array
    {
        $secret = bin2hex(random_bytes(16));

        return [
            'secret' => $secret,
            'access_token_hash' => hash('sha256', $secret),
            'access_token_expires_at' => date(
                'Y-m-d H:i:s',
                time() + self::TOKEN_TTL_SECONDS
            ),
        ];
    }

    // Kiểm tra mã tra cứu và thời hạn
    public function verify(
        string $secret,
        string $storedHash,
        string $expiresAt
    ): bool {
        $secret = trim($secret);

        if ($secret === '') {
            return false;
        }

        $expiry = strtotime($expiresAt);

        if ($expiry === false || $expiry <= time()) {
            return false;
        }

        return hash_equals(
            $storedHash,
            hash('sha256', $secret)
        );
    }
}
