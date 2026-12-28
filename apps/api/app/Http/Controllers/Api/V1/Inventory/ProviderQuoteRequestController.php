<?php

namespace App\Http\Controllers\Api\V1\Inventory;

use App\Domains\AccessControl\TenantContext;
use App\Http\Resources\Inventory\QuoteRequestResource;
use App\Models\QuoteRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class ProviderQuoteRequestController
{
    public function index(Request $request): mixed
    {
        $filters = $request->validate(['status' => ['sometimes', 'in:draft,submitted,quoted,accepted,rejected,cancelled,expired'],
            'search' => ['sometimes', 'string', 'max:160'], 'per_page' => ['sometimes', 'integer', 'min:1', 'max:100']]);
        $context = $request->attributes->get(TenantContext::class);
        abort_unless($context instanceof TenantContext, 404);
        Gate::authorize('viewAny', [QuoteRequest::class, $context]);
        $query = QuoteRequest::query()->where('provider_organisation_id', $context->organisation->getKey())
            ->with(['items', 'transportService'])->orderByDesc('id');
        $dates = $request->validate(['from' => 'sometimes|date_format:Y-m-d', 'to' => 'sometimes|date_format:Y-m-d']);
        foreach (['from' => '>=', 'to' => '<='] as $key => $operator) {
            if (isset($dates[$key])) {
                $query->whereDate('created_at', $operator, $dates[$key]);
            }
        }
        if ($request->boolean('review')) {
            $query->whereIn('status', ['submitted', 'under_review']);
        }
        if (isset($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        if (isset($filters['search'])) {
            $term = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $filters['search']).'%';
            $query->where(fn ($builder) => $builder->where('contact_name', 'ilike', $term)->orWhere('contact_email', 'ilike', $term)
                ->orWhere('journey->collection->postcode', 'ilike', $term)
                ->orWhere('journey->delivery->postcode', 'ilike', $term));
        }

        return QuoteRequestResource::collection($query->paginate($filters['per_page'] ?? 30));
    }

    public function show(Request $request): QuoteRequestResource
    {
        $context = $request->attributes->get(TenantContext::class);
        abort_unless($context instanceof TenantContext, 404);
        $quote = $request->route('quote');
        abort_unless(is_string($quote), 404);
        $entry = QuoteRequest::query()->where('provider_organisation_id', $context->organisation->getKey())
            ->where('public_id', $quote)->with(['items', 'transportService'])->firstOrFail();
        Gate::authorize('view', [$entry, $context]);

        return new QuoteRequestResource($entry);
    }
}
