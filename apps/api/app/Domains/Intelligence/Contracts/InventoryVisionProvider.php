<?php

namespace App\Domains\Intelligence\Contracts;

use App\Domains\Intelligence\DTOs\InventoryVisionRequest;
use App\Domains\Intelligence\DTOs\InventoryVisionResult;

interface InventoryVisionProvider
{
    public function analyse(InventoryVisionRequest $request): InventoryVisionResult;
}
