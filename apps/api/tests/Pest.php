<?php

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

uses(TestCase::class, DatabaseTransactions::class)->in('Feature');
uses(TestCase::class)->in('Concurrency');

beforeEach(function (): void {
    if (! str_contains(base_path(), DIRECTORY_SEPARATOR.'apps'.DIRECTORY_SEPARATOR.'api')
        || DB::connection()->getDatabaseName() !== 'vanora_test' || ! app()->environment('testing')) {
        throw new RuntimeException('Concurrency tests require the isolated vanora_test database and testing environment.');
    }
})->in('Concurrency');

beforeEach(function (): void {
    $this->app['auth']->forgetGuards();
});
