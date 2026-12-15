<?php

namespace App\Domains\Fleet\Actions;

use App\Domains\Audit\RecordAuditEvent;
use App\Models\User;
use App\Models\VehicleType;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class SaveVehicleType
{
    public function __construct(private readonly RecordAuditEvent $audit) {}

    /** @param array<string, mixed> $data */
    public function handle(User $actor, array $data, ?string $publicId, ?string $correlationId): VehicleType
    {
        return DB::transaction(function () use ($actor, $data, $publicId, $correlationId): VehicleType {
            $entry = $publicId === null ? new VehicleType : VehicleType::query()->where('public_id', $publicId)->lockForUpdate()->firstOrFail();
            Gate::forUser($actor)->authorize($entry->exists ? 'update' : 'create', $entry->exists ? $entry : VehicleType::class);
            $before = $entry->exists ? $entry->attributesToArray() : null;
            if ($entry->exists) {
                unset($data['code']);
            }
            $entry->fill($data)->save();
            $entry->refresh();
            $this->audit->handle(null, $actor->getKey(), 'vehicle-type.configured', VehicleType::class, $entry->public_id, $before, $entry->attributesToArray(), $correlationId);

            return $entry;
        });
    }
}
