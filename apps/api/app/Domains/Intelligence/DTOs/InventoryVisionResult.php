<?php

namespace App\Domains\Intelligence\DTOs;

/** @param array<string, mixed> $payload */
final readonly class InventoryVisionResult
{
    public function __construct(
        public array $payload,
        public ?string $providerRequestReference = null,
        public ?int $inputTokens = null,
        public ?int $outputTokens = null,
    ) {}
}
