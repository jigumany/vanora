<?php

use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

uses(TestCase::class, DatabaseTransactions::class)->in('Feature');
uses(TestCase::class, DatabaseMigrations::class)->in('Concurrency');

beforeEach(function (): void {
    $this->app['auth']->forgetGuards();
});
