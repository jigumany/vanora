<?php

namespace App\Http\Controllers\Api\V1\Inventory;

use App\Models\Organisation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class QuoteProviderController
{
    public function index(Request $request): JsonResponse
    {
        $search = $request->validate(['search' => ['required', 'string', 'min:2', 'max:100']])['search'];
        $query = Organisation::query()->where('status', 'active');
        if (! in_array(config('app.env'), ['local', 'testing'], true)) {
            $query->where('verification_status', 'approved');
        }
        $query->whereHas('services', fn ($services) => $services
            ->where('is_enabled', true)->where('website_visible', true)->whereHas('transportService', fn ($transport) => $transport->where('is_active', true)));
        if (preg_match('/^[0-9A-HJKMNP-TV-Z]{26}$/i', $search) === 1) {
            $query->where('public_id', strtoupper($search));
        } else {
            $term = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $search).'%';
            $query->where('name', 'ilike', $term);
        }
        $providers = $query->with(['services' => fn ($services) => $services->where('is_enabled', true)
            ->where('website_visible', true)
            ->whereHas('transportService', fn ($transport) => $transport->where('is_active', true))->with('transportService')])
            ->orderBy('name')->limit(20)->get();

        return response()->json(['data' => $providers->map(fn (Organisation $organisation): array => $this->present($organisation))->all()])
            ->header('Cache-Control', 'public, max-age=60');
    }

    public function show(string $provider): JsonResponse
    {
        $query = Organisation::query()->where('public_id', $provider)->where('status', 'active');
        if (! in_array(config('app.env'), ['local', 'testing'], true)) {
            $query->where('verification_status', 'approved');
        }
        $organisation = $query
            ->whereHas('services', fn ($services) => $services->where('is_enabled', true)->where('website_visible', true))
            ->with(['services' => fn ($services) => $services->where('is_enabled', true)->where('website_visible', true)->whereHas('transportService', fn ($transport) => $transport->where('is_active', true))->with('transportService')])
            ->firstOrFail();

        return response()->json(['data' => $this->present($organisation)])->header('Cache-Control', 'public, max-age=60');
    }

    /** @return array<string,mixed> */
    private function present(Organisation $organisation): array
    {
        return ['id' => $organisation->public_id, 'name' => $organisation->name,
            'services' => $organisation->services->map(static fn ($service): array => [
                'id' => $service->transportService->public_id, 'name' => $service->transportService->name,
            ])->unique('id')->values()->all()];
    }
}
