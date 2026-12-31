<?php

namespace App\Domains\Geography;

interface PostcodeGeocoder
{
    /** @return array{longitude:float,latitude:float} */
    public function locate(string $postcode, bool $permanent = false): array;
}
