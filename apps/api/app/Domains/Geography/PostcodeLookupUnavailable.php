<?php

namespace App\Domains\Geography;

use RuntimeException;

final class PostcodeLookupUnavailable extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Postcode lookup is temporarily unavailable.');
    }
}
