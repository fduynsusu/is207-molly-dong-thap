<?php

namespace App\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Config\Database;
use RuntimeException;

/** Import the team's reviewed source files as drafts without changing approved content. */
final class ImportSupportKnowledge extends BaseCommand
{
    protected $group = 'Support';
    protected $name = 'code24:import-knowledge';
    protected $description = 'Import AquaFish support Markdown into draft knowledge records.';
    protected $usage = 'code24:import-knowledge';

    public function run(array $params): int
    {
        $directory = ROOTPATH . 'docs/support-knowledge/';
        $files = [
            '01_Business_Profile.md',
            '02_Product_Knowledge.md',
            '03_Fish_Care_Guide.md',
            '04_Sales_Policies.md',
            '05_Payment_and_Shipping.md',
            '06_Order_and_Refund.md',
            '07_Customer_Support_FAQ.md',
        ];
        $sources = [];
        foreach ($files as $filename) {
            $content = file_get_contents($directory . $filename);
            if ($content === false || trim($content) === '') {
                throw new RuntimeException('Cannot read support source: ' . $filename);
            }
            $sources[$filename] = trim($content);
        }

        $db = Database::connect();
        $table = $db->table('support_knowledge');
        $created = 0;
        $updated = 0;
        $kept = 0;
        $needsReview = [];
        $now = date('Y-m-d H:i:s');
        $db->transBegin();
        try {
            foreach ($sources as $filename => $content) {
                $title = 'Nguồn CODE-24 · ' . $filename;
                $existing = $table->where('title', $title)->get()->getRowArray();
                if ($existing === null) {
                    $table->insert([
                        'title' => $title,
                        'content' => $content,
                        'is_approved' => 0,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                    $created++;
                } elseif ($existing['content'] === $content) {
                    $kept++;
                } elseif ((int) $existing['is_approved'] === 1) {
                    $needsReview[] = $filename;
                } else {
                    $table->where('id', $existing['id'])->update([
                        'content' => $content,
                        'updated_at' => $now,
                    ]);
                    $updated++;
                }
            }
            if ($db->transStatus() === false) {
                throw new RuntimeException('Import transaction failed.');
            }
            $db->transCommit();
        } catch (\Throwable $error) {
            $db->transRollback();
            throw $error;
        }

        CLI::write("CODE-24 knowledge: {$created} new drafts, {$updated} updated drafts, {$kept} unchanged.", 'green');
        foreach ($needsReview as $filename) {
            CLI::write('Approved record differs from source; kept existing content for review: ' . $filename, 'yellow');
        }
        return EXIT_SUCCESS;
    }
}
