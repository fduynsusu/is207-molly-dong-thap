<?php

namespace App\Commands;

use App\Libraries\TransactionEmailService;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use DateTimeImmutable;
use Throwable;

final class TransactionEmailDispatch extends BaseCommand
{
    protected $group = 'Orders';
    protected $name = 'code19:dispatch';
    protected $description = 'Discover committed order events and retry due transaction emails.';
    protected $usage = 'code19:dispatch order <id> | since "<YYYY-MM-DD HH:MM:SS>"';

    public function run(array $params): int
    {
        $mode = $params[0] ?? '';
        $value = $params[1] ?? '';
        try {
            $service = new TransactionEmailService();
            if ($mode === 'order' && ctype_digit($value) && (int) $value > 0) {
                $result = $service->processOrder((int) $value);
            } elseif ($mode === 'since' && $this->validDate($value)) {
                $result = $service->processSince($value);
            } else {
                CLI::error($this->usage);

                return EXIT_ERROR;
            }
            CLI::write(json_encode($result, JSON_THROW_ON_ERROR));

            return $result['failed'] === 0 ? EXIT_SUCCESS : EXIT_ERROR;
        } catch (Throwable $exception) {
            log_message('error', 'CODE-19 dispatcher failed: {type}', ['type' => $exception::class]);
            CLI::error('CODE-19 dispatch failed. Check the database migration and application log.');

            return EXIT_ERROR;
        }
    }

    private function validDate(string $value): bool
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $value);

        return $date !== false && $date->format('Y-m-d H:i:s') === $value;
    }
}
