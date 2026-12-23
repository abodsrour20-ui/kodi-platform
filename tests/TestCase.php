<?php

namespace Tests;

use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    protected function setUpTraits()
    {
        $traits = class_uses_recursive(static::class);

        if (in_array(RefreshDatabase::class, $traits, true)
            || in_array(DatabaseMigrations::class, $traits, true)
            || in_array(DatabaseTransactions::class, $traits, true)) {
            $this->assertSafeMysqlTestingEnvironment();
        }

        parent::setUpTraits();
    }

    protected function assertSafeMysqlTestingEnvironment(): void
    {
        if (! app()->environment('testing')) {
            throw new RuntimeException('Database tests require APP_ENV=testing.');
        }

        $connection = DB::connection('mysql_testing');
        $pdo = $connection->getPdo();

        if ($pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) !== 'mysql') {
            throw new RuntimeException('Database tests require the mysql_testing MySQL connection.');
        }

        $currentDatabase = $pdo->query('SELECT DATABASE()')->fetchColumn();
        if ($currentDatabase !== 'kodi_testing') {
            throw new RuntimeException('Database tests are blocked: the actual MySQL database is not kodi_testing.');
        }

        $configuredDatabase = (string) $connection->getDatabaseName();
        if ($configuredDatabase !== 'kodi_testing') {
            throw new RuntimeException('Database tests are blocked: mysql_testing is not configured for kodi_testing.');
        }

        $grants = $pdo->query('SHOW GRANTS FOR CURRENT_USER()')->fetchAll(\PDO::FETCH_COLUMN);
        foreach ($grants as $grant) {
            if (str_contains($grant, ' ON *.* ')
                && ! str_contains($grant, 'USAGE ON *.*')) {
                throw new RuntimeException('Database tests are blocked: the test user has global grants.');
            }

            if (str_contains($grant, ' ON ')
                && ! str_contains($grant, ' ON *.* ')
                && ! str_contains($grant, '`kodi_testing`.*')) {
                throw new RuntimeException('Database tests are blocked: the test user has grants outside kodi_testing.');
            }
        }
    }
}
