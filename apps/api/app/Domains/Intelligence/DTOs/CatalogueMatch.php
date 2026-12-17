<?php

namespace App\Domains\Intelligence\DTOs;

/** @param array<int, string> $candidatePublicIds */
final readonly class CatalogueMatch
{
    public function __construct(public ?int $inventoryItemId, public array $candidatePublicIds = []) {}
}
