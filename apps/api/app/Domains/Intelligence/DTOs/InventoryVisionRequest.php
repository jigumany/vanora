<?php

namespace App\Domains\Intelligence\DTOs;

/** @param array<int, array{id:string,mime_type:string,bytes:string}> $images */
final readonly class InventoryVisionRequest
{
    public function __construct(
        public string $analysisId,
        public array $images,
        public string $model,
        public string $promptVersion,
    ) {}
}
