<?php

namespace App\Domains\Services\Actions;

use App\Domains\Audit\RecordAuditEvent;
use App\Models\TransportService;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class SaveTransportService
{
    public function __construct(private readonly RecordAuditEvent $audit) {}

    /** @param array<string, mixed> $data */
    public function handle(User $actor, array $data, ?string $publicId, ?string $correlationId): TransportService
    {
        return DB::transaction(function () use ($actor, $data, $publicId, $correlationId): TransportService {
            $entry = $publicId === null ? new TransportService : TransportService::query()->where('public_id', $publicId)->lockForUpdate()->firstOrFail();
            Gate::forUser($actor)->authorize($entry->exists ? 'update' : 'create', $entry->exists ? $entry : TransportService::class);
            $before = $entry->exists ? $entry->attributesToArray() : null;
            if ($entry->exists) {
                unset($data['code']);
            }
            $entry->fill($data)->save();
            $entry->refresh();
            $this->audit->handle(null, $actor->getKey(), 'transport-service.configured', TransportService::class, $entry->public_id, $before, $entry->attributesToArray(), $correlationId);

            return $entry;
        });
    }
}
