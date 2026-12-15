<?php

namespace App\Domains\Routing;

final readonly class RouteResult
{
    /** @param array<string, mixed> $assumptions */
    public function __construct(
        public string $provider,
        public string $source,
        public string $status,
        public int $distanceMetres,
        public int $durationSeconds,
        public array $assumptions = [],
        public ?string $providerReference = null,
        public ?\DateTimeImmutable $expiresAt = null,
    ) {
        if ($distanceMetres <= 0 || $durationSeconds <= 0) {
            throw new \InvalidArgumentException('Route distance and duration must be positive.');
        }
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return ['provider' => $this->provider, 'source' => $this->source, 'status' => $this->status,
            'distance_metres' => $this->distanceMetres, 'duration_seconds' => $this->durationSeconds,
            'assumptions' => $this->assumptions, 'provider_reference' => $this->providerReference,
            'expires_at' => $this->expiresAt?->format(DATE_ATOM)];
    }
}
