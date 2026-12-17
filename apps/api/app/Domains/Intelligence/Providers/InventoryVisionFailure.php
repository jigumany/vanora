<?php

namespace App\Domains\Intelligence\Providers;

use RuntimeException;

final class InventoryVisionFailure extends RuntimeException
{
    public function __construct(public readonly string $classification, public readonly bool $retryable)
    {
        parent::__construct('Inventory recognition is temporarily unavailable.');
    }
}
