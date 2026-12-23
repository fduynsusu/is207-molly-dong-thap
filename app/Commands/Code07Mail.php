<?php

namespace App\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Config\Email;

final class Code07Mail extends BaseCommand
{
    protected $group = 'Diagnostics';
    protected $name = 'code07:mail';
    protected $description = 'Send one SMTP test message to an explicit test recipient.';
    protected $usage = 'code07:mail <recipient>';

    public function run(array $params): int
    {
        $recipient = $params[0] ?? '';
        if (filter_var($recipient, FILTER_VALIDATE_EMAIL) === false) {
            CLI::error('Usage: php spark code07:mail <recipient>');

            return EXIT_ERROR;
        }

        // Dùng cùng cấu hình Email của CodeIgniter để kiểm tra đường gửi thực tế.
        $config = config(Email::class);
        if ($config->protocol !== 'smtp' || $config->SMTPHost === '' || $config->fromEmail === '') {
            CLI::error('Configure the SMTP protocol, host and sender before sending a test message.');

            return EXIT_ERROR;
        }

        // Mã riêng cho mỗi lần gửi để đối chiếu tiêu đề và nội dung trong inbox.
        $subject = 'CODE-07 ' . bin2hex(random_bytes(8));
        $email = service('email');
        $email->setFrom($config->fromEmail, $config->fromName)
            ->setTo($recipient)
            ->setSubject($subject)
            ->setMessage('AquaFish SMTP test. Reference: ' . $subject);

        if (! $email->send()) {
            CLI::error('SMTP send failed. Verify host, port, TLS and credentials.');

            return EXIT_ERROR;
        }

        CLI::write('SMTP accepted: ' . $subject);

        return EXIT_SUCCESS;
    }
}
