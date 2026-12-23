<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

foreach ([
    'APP_ENV' => 'testing',
    'DB_CONNECTION' => 'mysql_testing',
    'DB_DATABASE' => 'kodi_testing',
    'DB_TEST_DATABASE' => 'kodi_testing',
    'DB_URL' => '',
] as $key => $value) {
    putenv($key.'='.$value);
    $_ENV[$key] = $value;
    $_SERVER[$key] = $value;
}

require __DIR__.'/vendor/autoload.php';
$app = require __DIR__.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (! $app->environment('testing')) {
    throw new RuntimeException('APP_ENV is not testing.');
}

$connection = DB::connection('mysql_testing');
$pdo = $connection->getPdo();

if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql') {
    throw new RuntimeException('mysql_testing is not MySQL.');
}

$database = $pdo->query('SELECT DATABASE()')->fetchColumn();
if ($database !== 'kodi_testing') {
    throw new RuntimeException('mysql_testing resolved outside kodi_testing.');
}

if ($connection->getDatabaseName() !== 'kodi_testing') {
    throw new RuntimeException('mysql_testing configuration is outside kodi_testing.');
}

$grants = $pdo->query('SHOW GRANTS FOR CURRENT_USER()')->fetchAll(PDO::FETCH_COLUMN);
foreach ($grants as $grant) {
    if (str_contains($grant, ' ON *.* ')
        && ! str_contains($grant, 'USAGE ON *.*')) {
        throw new RuntimeException('Test user has global privileges.');
    }

    if (str_contains($grant, ' ON ')
        && ! str_contains($grant, ' ON *.* ')
        && ! str_contains($grant, '`kodi_testing`.*')) {
        throw new RuntimeException('Test user has grants outside kodi_testing.');
    }
}

$tableCount = (int) $pdo->query(
    "SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = 'kodi_testing'",
)->fetchColumn();

echo 'APP_ENV_TESTING=yes'.PHP_EOL;
echo 'PDO_MYSQL=yes'.PHP_EOL;
echo 'ACTUAL_DATABASE=kodi_testing'.PHP_EOL;
echo 'TEST_DATABASE_TABLE_COUNT='.$tableCount.PHP_EOL;
echo 'TEST_USER_DATABASE_SCOPED=yes'.PHP_EOL;
