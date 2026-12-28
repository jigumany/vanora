<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$expected = $argv[1] ?? '';
$allowed = ['vanora_test', 'vanora_e2e'];
$connection = DB::connection();
$actual = $connection->getDatabaseName();
$host = (string) config('database.connections.pgsql.host');

if (! in_array($expected, $allowed, true)
    || $actual !== $expected
    || $host !== 'postgres'
    || app()->environment('production')) {
    fwrite(STDERR, "Refusing acceptance database operation: connection identity did not match the isolated target.\n");
    exit(2);
}

fwrite(STDOUT, "Verified isolated database: {$actual} on {$host}.\n");
