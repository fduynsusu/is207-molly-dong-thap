<?php

namespace App\Libraries;

use RuntimeException;

final class OrderRateLimitService
{
    private const LOOKUP_MAX = 5;
    private const LOOKUP_WINDOW = 900;

    private const RESEND_MAX = 3;
    private const RESEND_WINDOW = 3600;
    private const RESEND_COOLDOWN = 60;

    private string $directory;

    public function __construct(?string $directory = null)
    {
        $this->directory = $directory
            ?? WRITEPATH . 'cache/order-rate-limits/';
    }

    // Kiểm tra và ghi nhận một lần tra cứu.
    // Nếu xác minh thành công thì không tăng số lần sai.
    public function attemptLookup(
        string $ip,
        callable $verify
    ): ?array {
        return $this->withLock(
            'lookup',
            $ip,
            function (array &$state) use ($verify) {
                $now = time();

                $attempts = $this->recentAttempts(
                    $state,
                    $now,
                    self::LOOKUP_WINDOW
                );

                $state = ['attempts' => $attempts];

                if (count($attempts) >= self::LOOKUP_MAX) {
                    return null;
                }

                $order = $verify();

                if ($order === null) {
                    $state['attempts'][] = $now;
                }

                return $order;
            }
        );
    }

    // Giới hạn yêu cầu gửi lại theo IP và mã đơn.
    public function allowResend(
        string $ip,
        string $orderCode
    ): bool {
        $orderCode = strtoupper(trim($orderCode));

        return $this->withLock(
            'resend_ip',
            $ip,
            function (array &$ipState) use ($orderCode) {
                $now = time();

                if (!$this->canResend($ipState, $now)) {
                    return false;
                }

                return $this->withLock(
                    'resend_order',
                    $orderCode,
                    function (array &$orderState) use (
                        &$ipState,
                        $now
                    ) {
                        if (!$this->canResend($orderState, $now)) {
                            return false;
                        }

                        $ipState['attempts'][] = $now;
                        $orderState['attempts'][] = $now;

                        return true;
                    }
                );
            }
        );
    }

    // Kiểm tra số lần gửi và thời gian chờ.
    private function canResend(
        array &$state,
        int $now
    ): bool {
        $attempts = $this->recentAttempts(
            $state,
            $now,
            self::RESEND_WINDOW
        );

        $state = ['attempts' => $attempts];

        if (count($attempts) >= self::RESEND_MAX) {
            return false;
        }

        if ($attempts !== []) {
            $lastAttempt = max($attempts);

            if ($now - $lastAttempt < self::RESEND_COOLDOWN) {
                return false;
            }
        }

        return true;
    }

    // Chỉ giữ những lần thử còn trong cửa sổ giới hạn.
    private function recentAttempts(
        array $state,
        int $now,
        int $window
    ): array {
        $attempts = $state['attempts'] ?? [];

        return array_values(array_filter(
            $attempts,
            static function ($timestamp) use ($now, $window) {
                return is_int($timestamp)
                    && $timestamp > $now - $window;
            }
        ));
    }

    // Khóa file trong suốt quá trình đọc và cập nhật.
    private function withLock(
        string $type,
        string $identifier,
        callable $callback
    ): mixed {
        if (!is_dir($this->directory)) {
            if (
                !@mkdir($this->directory, 0750, true)
                && !is_dir($this->directory)
            ) {
                throw new RuntimeException(
                    'Cannot create rate limit directory.'
                );
            }
        }

        $key = hash('sha256', $type . '|' . $identifier);
        $path = $this->directory . '/' . $key . '.json';

        $file = @fopen($path, 'c+');

        if ($file === false) {
            throw new RuntimeException(
                'Cannot open rate limit file.'
            );
        }

        try {
            if (!flock($file, LOCK_EX)) {
                throw new RuntimeException(
                    'Cannot lock rate limit file.'
                );
            }

            rewind($file);
            $content = stream_get_contents($file);

            if ($content === false) {
                throw new RuntimeException(
                    'Cannot read rate limit data.'
                );
            }

            $state = $content === ''
                ? []
                : json_decode($content, true);

            if (!is_array($state)) {
                throw new RuntimeException(
                    'Invalid rate limit data.'
                );
            }

            $result = $callback($state);

            $json = json_encode(
                $state,
                JSON_THROW_ON_ERROR
            );

            rewind($file);

            if (
                !ftruncate($file, 0)
                || fwrite($file, $json) !== strlen($json)
                || !fflush($file)
            ) {
                throw new RuntimeException(
                    'Cannot save rate limit data.'
                );
            }

            return $result;
        } finally {
            flock($file, LOCK_UN);
            fclose($file);
        }
    }
}
