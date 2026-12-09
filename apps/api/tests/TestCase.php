<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        // PHPUnit forces process values; Laravel also reads the server adapter,
        // which may still contain the original Compose environment.
        foreach (getenv() as $name => $value) {
            $_ENV[$name] = $value;
            $_SERVER[$name] = $value;
        }

        parent::setUp();
    }
}
