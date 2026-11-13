<?php

namespace Tests\Feature;

use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;
use Config\Database as DatabaseConfig;

final class HealthTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    public function testReadyWithEmptyMysqlDatabase(): void
    {
        $config = config(DatabaseConfig::class);
        $this->assertSame('tests', $config->defaultGroup);
        $this->assertSame('MySQLi', $config->tests['DBDriver']);
        $this->assertStringEndsWith('_test', $config->tests['database']);

        $result = $this->get('/health');
        $result->assertStatus(200);
        $this->assertSame(['status' => 'ok'], json_decode($result->getJSON(), true));
    }

    public function testUnavailableDoesNotExposeConnectionDetails(): void
    {
        $config = config(DatabaseConfig::class);
        $original = $config->tests;
        $config->tests['port'] = 1;
        $config->tests['DBDebug'] = false;

        try {
            $result = $this->get('/health');
            $result->assertStatus(503);
            $this->assertSame(['status' => 'unavailable'], json_decode($result->getJSON(), true));
        } finally {
            $config->tests = $original;
        }
    }
}
