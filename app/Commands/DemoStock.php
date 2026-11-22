<?php

namespace App\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Config\Database;

final class DemoStock extends BaseCommand
{
    protected $group = 'Database';
    protected $name = 'demo:stock';
    protected $description = 'Show SKU prices and stock per farm using database/demo-stock.sql.';

    public function run(array $params)
    {
        $db = Database::connect();
        $server = $db->query('SELECT VERSION() AS version, DATABASE() AS db')->getRowArray();
        CLI::write('MySQL ' . $server['version'] . ' / ' . $server['db']);
        $rows = $db->query(file_get_contents(ROOTPATH . 'database/demo-stock.sql'))->getResultArray();
        CLI::table($rows, ['SKU', 'Product', 'Unit', 'Retail (VND)', 'Wholesale (VND)', 'Farm', 'Stock']);
    }
}
