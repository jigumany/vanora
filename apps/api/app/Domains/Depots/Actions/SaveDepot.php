<?php

namespace App\Domains\Depots\Actions;

use App\Domains\AccessControl\TenantContext;
use App\Domains\Audit\RecordAuditEvent;
use App\Enums\DepotStatus;
use App\Models\Depot;
use App\Models\Organisation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class SaveDepot
{
    public function __construct(private readonly RecordAuditEvent $audit) {}

    /** @param array<string, mixed> $data */
    public function handle(TenantContext $context, array $data, ?string $publicId, ?string $correlationId): Depot
    {
        return DB::transaction(function () use ($context, $data, $publicId, $correlationId): Depot {
            Organisation::query()->whereKey($context->organisation->getKey())->lockForUpdate()->firstOrFail();
            $depot = $publicId === null ? new Depot : Depot::query()->where('organisation_id', $context->organisation->getKey())
                ->where('public_id', $publicId)->lockForUpdate()->firstOrFail();
            Gate::forUser($context->user)->authorize($depot->exists ? 'update' : 'create', [$depot->exists ? $depot : Depot::class, $context]);
            $before = $depot->exists ? $this->snapshot($depot) : null;
            $depot->fill($data)->forceFill(['organisation_id' => $context->organisation->getKey()]);
            if ($depot->getAttribute('reference') !== null && Depot::query()->where('organisation_id', $context->organisation->getKey())
                ->where('reference', $depot->getAttribute('reference'))->when($depot->exists, fn ($query) => $query->whereKeyNot($depot->getKey()))->exists()) {
                throw ValidationException::withMessages(['reference' => 'This depot reference is already in use.']);
            }
            $status = $depot->status ?? DepotStatus::Active;
            $primary = $data['is_primary'] ?? ($depot->is_primary ?? false);
            if ($status === DepotStatus::Inactive) {
                if (($data['is_primary'] ?? false) === true) {
                    throw ValidationException::withMessages(['is_primary' => 'An inactive depot cannot be primary.']);
                }
                $primary = false;
            }
            if ($primary) {
                $previous = Depot::query()->where('organisation_id', $context->organisation->getKey())->where('is_primary', true)
                    ->when($depot->exists, fn ($query) => $query->whereKeyNot($depot->getKey()))->lockForUpdate()->get();
                foreach ($previous as $old) {
                    $oldBefore = $this->snapshot($old);
                    $old->forceFill(['is_primary' => false])->save();
                    $this->audit->handle($context->organisation->getKey(), $context->user->getKey(), 'depot.primary.changed', Depot::class, $old->public_id, $oldBefore, $this->snapshot($old), $correlationId);
                }
            }
            $depot->forceFill(['status' => $status, 'is_primary' => $primary])->save();
            if (array_key_exists('longitude', $data) || array_key_exists('latitude', $data)) {
                $longitude = $data['longitude'] ?? null;
                $latitude = $data['latitude'] ?? null;
                if ($longitude === null && $latitude === null) {
                    DB::update('UPDATE depots SET location = NULL WHERE id = ?', [$depot->getKey()]);
                } else {
                    if (! is_numeric($longitude) || ! is_numeric($latitude) || $longitude < -180 || $longitude > 180 || $latitude < -90 || $latitude > 90) {
                        throw ValidationException::withMessages(['longitude' => 'Provide both valid longitude and latitude.']);
                    }
                    DB::update('UPDATE depots SET location = ST_SetSRID(ST_MakePoint(?, ?), 4326) WHERE id = ?', [$longitude, $latitude, $depot->getKey()]);
                }
            }
            $depot = Depot::query()->select('depots.*')->selectRaw('ST_X(location) AS longitude, ST_Y(location) AS latitude')->whereKey($depot->getKey())->firstOrFail();
            $this->audit->handle($context->organisation->getKey(), $context->user->getKey(), $publicId === null ? 'depot.created' : 'depot.updated', Depot::class, $depot->public_id, $before, $this->snapshot($depot), $correlationId);

            return $depot;
        });
    }

    /** @return array<string, mixed> */
    private function snapshot(Depot $depot): array
    {
        $values = $depot->attributesToArray();
        unset($values['location']);

        return $values;
    }
}
