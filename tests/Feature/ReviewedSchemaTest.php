<?php

namespace Tests\Feature;

use CodeIgniter\Test\CIUnitTestCase;
use Config\Database;
use RuntimeException;

final class ReviewedSchemaTest extends CIUnitTestCase
{
    public function testCleanMysqlMigrationSeedConstraintsAndRollback(): void
    {
        $db = Database::connect('tests');
        $this->assertSame('testing', ENVIRONMENT);
        $this->assertSame('MySQLi', $db->DBDriver);
        $this->assertSame('db-test', $db->hostname);
        $this->assertStringEndsWith('_test', $db->database);
        $this->assertSame('', $db->DBPrefix);
        $existing = $db->query('SHOW TABLES')->getResultArray();
        $this->assertSame([], $existing, 'Use an empty db-test; this test never clears existing data.');

        $runner = service('migrations', null, $db, false);
        $runner->setNamespace('App')->setGroup('tests');
        try {
            $this->assertTrue($runner->latest());
            $this->assertCount(22, $db->query('SHOW TABLES')->getResultArray());
            $this->assertTrue($db->tableExists('transaction_email_outbox', false));
            $this->assertTrue($db->tableExists('support_threads', false));
            $this->assertTrue($db->tableExists('support_messages', false));
            $this->assertTrue($db->tableExists('support_knowledge', false));
            $foreignKeys = $db->query("SELECT COUNT(*) AS n FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE()")->getRowArray();
            $this->assertSame(34, (int) $foreignKeys['n']);

            // Rolling back must work with foreign-key checks still enabled.
            $this->assertTrue($runner->regress(0));
            $this->assertFalse($db->tableExists('farms'));
            $this->assertTrue($runner->latest());
            Database::seeder('tests')->call('DemoSeeder');

            $rows = $db->query(file_get_contents(ROOTPATH . 'database/demo-stock.sql'))->getResultArray();
            $this->assertCount(6, $rows);
            $this->assertSame(['MOLLY-DEN-CON', 'MOLLY-DEN-CON', 'MOLLY-DEN-CAP', 'MOLLY-DEN-CAP', 'GUPPY-FR-CAP', 'GUPPY-FR-CAP'], array_column($rows, 'sku_code'));
            $this->assertSame([120, 80, 35, 20, 0, 25], array_map('intval', array_column($rows, 'stock_quantity')));

            try {
                Database::seeder('tests')->call('DemoSeeder');
                $this->fail('A second seed must refuse to overwrite catalog/stock.');
            } catch (RuntimeException $exception) {
                $this->assertStringContainsString('empty catalog', $exception->getMessage());
            }
            $this->assertSame($rows, $db->query(file_get_contents(ROOTPATH . 'database/demo-stock.sql'))->getResultArray());

            $constraintDb = Database::connect(array_replace(config(Database::class)->tests, ['DBDebug' => false]), false);
            try {
                $this->assertFalse($constraintDb->query('INSERT INTO farm_stocks (farm_id, sku_id, stock_quantity) VALUES (999, 1, 1)'));
                $this->assertSame(1452, $constraintDb->error()['code']);
                $this->assertFalse($constraintDb->query('INSERT INTO farm_stocks (farm_id, sku_id, stock_quantity) VALUES (1, 1, 1)'));
                $this->assertSame(1062, $constraintDb->error()['code']);
            } finally {
                $constraintDb->close();
            }
        } finally {
            $runner->regress(0);
            Database::forge('tests')->dropTable('migrations', true);
        }
    }
}
