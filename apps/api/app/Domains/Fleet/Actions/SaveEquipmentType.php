<?php

namespace App\Domains\Fleet\Actions;

use App\Domains\Audit\RecordAuditEvent;
use App\Models\EquipmentType;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class SaveEquipmentType
{
    public function __construct(private readonly RecordAuditEvent $audit) {}

    /** @param array<string, mixed> $data */
    public function handle(User $actor, array $data, ?string $publicId, ?string $correlationId): EquipmentType
    {
        return DB::transaction(function () use ($actor, $data, $publicId, $correlationId): EquipmentType {
            $entry = $publicId === null ? new EquipmentType : EquipmentType::query()->where('public_id', $publicId)->lockForUpdate()->firstOrFail();
            Gate::forUser($actor)->authorize($entry->exists ? 'update' : 'create', $entry->exists ? $entry : EquipmentType::class);
            $before = $entry->exists ? $entry->attributesToArray() : null;
            if ($entry->exists) {
                unset($data['code']);
            }
            $entry->fill($data)->save();
            $entry->refresh();
            $this->audit->handle(null, $actor->getKey(), 'equipment-type.configured', EquipmentType::class, $entry->public_id, $before, $entry->attributesToArray(), $correlationId);

            return $entry;
        });
    }
}
