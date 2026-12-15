<?php

namespace App\Http\Controllers\Api\V1\Pricing;

use App\Domains\AccessControl\OperationalPermissions;
use App\Domains\AccessControl\TenantContext;
use App\Domains\Audit\RecordAuditEvent;
use App\Domains\Pricing\CalculatePrice;
use App\Http\Controllers\Controller;
use App\Http\Requests\Pricing\RateCardPreviewRequest;
use App\Http\Requests\Pricing\RateCardRequest;
use App\Models\OrganisationService;
use App\Models\RateCard;
use App\Models\RateCardVersion;
use App\Models\VehicleType;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RateCardController extends Controller
{
    public function preview(RateCardPreviewRequest $request, OperationalPermissions $permissions, CalculatePrice $calculator, string $organisation, string $rateCard, string $version): JsonResponse
    {
        $context = $this->context($request);
        $this->authorize($permissions, $context, 'organisation.pricing.manage');
        $entry = RateCard::query()->where('organisation_id', $context->organisation->id)->where('public_id', $rateCard)
            ->where('is_active', true)->firstOrFail()->versions()->where('public_id', $version)->whereIn('status', ['draft', 'published'])->firstOrFail();
        $result = $calculator->handle([
            'strategy' => $entry->strategy, 'currency' => $entry->currency, 'components' => $entry->components,
            'tax' => ['mode' => $entry->tax_mode, 'rate_basis_points' => $entry->tax_rate_basis_points],
            'minimum_charge_minor' => $entry->minimum_charge_minor,
        ], $request->validated() + ['rate_card_version_id' => $entry->getKey()]);

        return response()->json(['data' => $result->toArray()])->header('Cache-Control', 'no-store, private');
    }

    public function index(Request $request, OperationalPermissions $permissions): JsonResponse
    {
        $context = $this->context($request);
        $this->authorize($permissions, $context, 'organisation.pricing.view');

        return response()->json(['data' => RateCard::query()->where('organisation_id', $context->organisation->id)
            ->with(['versions' => fn ($query) => $query->orderByDesc('version')->limit(50), 'organisationService', 'vehicleType'])
            ->orderBy('name')->paginate(50)->through(fn (RateCard $card): array => $this->present($card, true))]);
    }

    public function options(Request $request, OperationalPermissions $permissions): JsonResponse
    {
        $context = $this->context($request);
        $this->authorize($permissions, $context, 'organisation.pricing.manage');
        $services = OrganisationService::query()->where('organisation_id', $context->organisation->getKey())
            ->where('is_enabled', true)->with('transportService')->orderBy('id')->get()
            ->map(static fn (OrganisationService $service): array => ['id' => $service->public_id, 'name' => $service->transportService->name]);
        $vehicleTypes = VehicleType::query()->where('is_active', true)->orderBy('display_order')->orderBy('name')->get()
            ->map(static fn (VehicleType $type): array => ['id' => $type->public_id, 'name' => $type->name]);

        return response()->json(['data' => ['services' => $services, 'vehicle_types' => $vehicleTypes]])
            ->header('Cache-Control', 'private, no-store');
    }

    public function store(RateCardRequest $request, OperationalPermissions $permissions, RecordAuditEvent $audit): JsonResponse
    {
        $context = $this->context($request);
        $this->authorize($permissions, $context, 'organisation.pricing.manage');
        $data = $request->validated();

        return DB::transaction(function () use ($context, $data, $request, $audit) {
            $service = $this->resolveService($context->organisation->id, $data['organisation_service_id'] ?? null);
            $vehicle = $this->resolveVehicle($data['vehicle_type_id'] ?? null);
            $this->assertApplicability($service, $vehicle);
            $card = new RateCard;
            $card->forceFill(['organisation_id' => $context->organisation->id, 'organisation_service_id' => $service?->id, 'vehicle_type_id' => $vehicle?->id, 'name' => $data['name'], 'is_active' => $data['is_active'] ?? true, 'created_by' => $context->user->id])->save();
            $version = new RateCardVersion;
            $version->forceFill(['rate_card_id' => $card->id, 'version' => 1, 'status' => 'draft', 'strategy' => $data['strategy'], 'currency' => strtoupper($data['currency']), 'tax_mode' => $data['tax_mode'], 'tax_rate_basis_points' => $data['tax_rate_basis_points'], 'components' => $data['components'], 'minimum_charge_minor' => $data['minimum_charge_minor'] ?? 0, 'effective_from' => $data['effective_from'], 'effective_until' => $data['effective_until'] ?? null, 'created_by' => $context->user->id])->save();
            $audit->handle($context->organisation->id, $context->user->id, 'rate_card.created', 'rate_card', $card->public_id, null, ['name' => $card->name, 'version' => $version->version], $request->attributes->get('request_id'));

            return response()->json(['data' => $this->present($card->load('organisationService', 'vehicleType'), true)], 201);
        });
    }

    public function update(RateCardRequest $request, OperationalPermissions $permissions, RecordAuditEvent $audit, string $organisation, string $rateCard): JsonResponse
    {
        $context = $this->context($request);
        $this->authorize($permissions, $context, 'organisation.pricing.manage');
        $data = $request->validated();

        return DB::transaction(function () use ($context, $data, $request, $audit, $rateCard) {
            $card = RateCard::query()->where('organisation_id', $context->organisation->id)->where('public_id', $rateCard)->lockForUpdate()->firstOrFail();
            $service = $this->resolveService($context->organisation->id, $data['organisation_service_id'] ?? null);
            $vehicle = $this->resolveVehicle($data['vehicle_type_id'] ?? null);
            $this->assertApplicability($service, $vehicle);
            $number = ((int) $card->versions()->max('version')) + 1;
            $published = $card->versions()->where('status', 'published')->exists();
            if ($published && ($card->organisation_service_id !== $service?->id || $card->vehicle_type_id !== $vehicle?->id)) {
                throw ValidationException::withMessages(['applicability' => 'Published rate card applicability cannot be changed. Create a separate rate card.']);
            }
            $before = ['name' => $card->name, 'is_active' => $card->is_active];
            $card->forceFill(['name' => $data['name'], 'is_active' => $data['is_active'] ?? $card->is_active])->save();
            $draft = $card->versions()->where('status', 'draft')->orderByDesc('version')->lockForUpdate()->first();
            $versionData = ['strategy' => $data['strategy'], 'currency' => $data['currency'], 'tax_mode' => $data['tax_mode'], 'tax_rate_basis_points' => $data['tax_rate_basis_points'], 'components' => $data['components'], 'minimum_charge_minor' => $data['minimum_charge_minor'] ?? 0, 'effective_from' => $data['effective_from'], 'effective_until' => $data['effective_until'] ?? null];
            $versionData['currency'] = strtoupper($versionData['currency']);
            if ($draft) {
                $draft->forceFill($versionData)->save();
                $version = $draft;
            } else {
                $version = new RateCardVersion;
                $version->forceFill(['rate_card_id' => $card->id, 'version' => $number, 'status' => 'draft', 'created_by' => $context->user->id, ...$versionData])->save();
            }
            if (! $published && ($card->organisation_service_id !== $service?->id || $card->vehicle_type_id !== $vehicle?->id)) {
                $card->forceFill(['organisation_service_id' => $service?->id, 'vehicle_type_id' => $vehicle?->id])->save();
            }
            $audit->handle($context->organisation->id, $context->user->id, 'rate_card.version_created', 'rate_card', $card->public_id, $before, ['version' => $version->version], $request->attributes->get('request_id'));

            return response()->json(['data' => $this->present($card->load('organisationService', 'vehicleType'), true)]);
        });
    }

    public function publish(Request $request, OperationalPermissions $permissions, RecordAuditEvent $audit, string $organisation, string $rateCard, string $version): JsonResponse
    {
        $context = $this->context($request);
        $this->authorize($permissions, $context, 'organisation.pricing.publish');

        return DB::transaction(function () use ($context, $request, $audit, $rateCard, $version) {
            DB::table('organisations')->where('id', $context->organisation->id)->lockForUpdate()->first();
            $card = RateCard::query()->where('organisation_id', $context->organisation->id)->where('public_id', $rateCard)->lockForUpdate()->firstOrFail();
            $entry = $card->versions()->where('public_id', $version)->lockForUpdate()->firstOrFail();
            if ($entry->status !== 'draft') {
                throw ValidationException::withMessages(['version' => 'Only draft versions can be published.']);
            }
            if (! $card->is_active) {
                throw ValidationException::withMessages(['rate_card' => 'Inactive rate cards cannot be published.']);
            }
            $overlap = RateCardVersion::query()->join('rate_cards as existing_card', 'existing_card.id', '=', 'rate_card_versions.rate_card_id')
                ->where('existing_card.organisation_id', $context->organisation->id)->where('rate_card_versions.status', 'published')
                ->whereRaw('existing_card.organisation_service_id IS NOT DISTINCT FROM ?', [$card->organisation_service_id])
                ->whereRaw('existing_card.vehicle_type_id IS NOT DISTINCT FROM ?', [$card->vehicle_type_id])
                ->where(fn ($query) => $query->whereNull('rate_card_versions.effective_until')->orWhere('rate_card_versions.effective_until', '>', $entry->effective_from))
                ->where(fn ($query) => $entry->effective_until === null ? $query : $query->where('rate_card_versions.effective_from', '<', $entry->effective_until))->exists();
            if ($overlap) {
                throw ValidationException::withMessages(['effective_from' => 'Another published rate card overlaps this applicability and effective period.']);
            }
            $entry->forceFill(['status' => 'published', 'published_at' => now()])->save();
            $audit->handle($context->organisation->id, $context->user->id, 'rate_card.version_published', 'rate_card_version', $entry->public_id, ['status' => 'draft'], ['status' => 'published', 'version' => $entry->version], $request->attributes->get('request_id'));

            return response()->json(['data' => $this->present($card->load('organisationService', 'vehicleType'), true)]);
        });
    }

    public function retire(Request $request, OperationalPermissions $permissions, RecordAuditEvent $audit, string $organisation, string $rateCard, string $version): JsonResponse
    {
        $context = $this->context($request);
        $this->authorize($permissions, $context, 'organisation.pricing.publish');

        return DB::transaction(function () use ($context, $request, $audit, $rateCard, $version) {
            $card = RateCard::query()->where('organisation_id', $context->organisation->id)->where('public_id', $rateCard)->firstOrFail();
            $entry = $card->versions()->where('public_id', $version)->lockForUpdate()->firstOrFail();
            if ($entry->status !== 'published') {
                throw ValidationException::withMessages(['version' => 'Only published versions can be retired.']);
            }
            DB::table('rate_card_versions')->where('id', $entry->id)->update(['status' => 'retired', 'retired_at' => now(), 'updated_at' => now()]);
            $audit->handle($context->organisation->id, $context->user->id, 'rate_card.version_retired', 'rate_card_version', $entry->public_id, ['status' => 'published'], ['status' => 'retired'], $request->attributes->get('request_id'));

            return response()->json(['data' => $this->present($card->load('organisationService', 'vehicleType'), true)]);
        });
    }

    private function context(Request $request): TenantContext
    { /** @var TenantContext */ return $request->attributes->get(TenantContext::class);
    }

    private function authorize(OperationalPermissions $permissions, TenantContext $context, string $permission): void
    {
        abort_unless($permissions->organisation($context->user, $context, $permission), 403);
    }

    private function resolveService(int $org, ?string $publicId): ?OrganisationService
    {
        if ($publicId === null) {
            return null;
        }

        return OrganisationService::query()->where('organisation_id', $org)->where('public_id', $publicId)->where('is_enabled', true)->firstOrFail();
    }

    private function resolveVehicle(?string $publicId): ?VehicleType
    {
        if ($publicId === null) {
            return null;
        }

        return VehicleType::query()->where('public_id', $publicId)->where('is_active', true)->firstOrFail();
    }

    private function assertApplicability(?OrganisationService $service, ?VehicleType $vehicle): void
    {
        if ($service === null || $vehicle === null) {
            return;
        }$enabled = $service->vehicleTypes()->pluck('vehicle_types.id');
        if ($enabled->isNotEmpty() && ! $enabled->contains($vehicle->getKey())) {
            throw ValidationException::withMessages(['vehicle_type_id' => 'The selected vehicle type is not enabled for this service.']);
        }
    }

    /** @return array<string,mixed> */
    private function present(RateCard $card, bool $provider): array
    {
        $card->loadMissing(['organisationService', 'vehicleType']);
        if (! $card->relationLoaded('versions')) {
            $card->setRelation('versions', $card->versions()->orderByDesc('version')->limit(50)->get());
        }

        return ['id' => $card->public_id, 'name' => $card->name, 'is_active' => $card->is_active,
            'organisation_service_id' => $card->organisationService?->public_id, 'vehicle_type_id' => $card->vehicleType?->public_id,
            'versions' => $card->versions->sortBy('version')->values()->map(fn (RateCardVersion $version): array => [
                'id' => $version->public_id, 'version' => $version->version, 'status' => $version->status,
                'strategy' => $version->strategy, 'currency' => $version->currency,
                'tax' => ['mode' => $version->tax_mode, 'rate_basis_points' => $version->tax_rate_basis_points],
                'components' => $provider ? $version->components : null,
                'minimum_charge_minor' => $provider ? $version->minimum_charge_minor : null,
                'effective_from' => $version->effective_from, 'effective_until' => $version->effective_until,
                'published_at' => $version->published_at,
            ])->all()];
    }
}
