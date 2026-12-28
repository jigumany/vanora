<?php

namespace App\Http\Controllers\Api\V1\Quotations;

use App\Domains\AccessControl\TenantContext;
use App\Domains\Quotations\Actions\ApplyManualPricingAdjustment;
use App\Domains\Quotations\Actions\CalculateQuotationDraft;
use App\Domains\Quotations\Actions\CreateQuotationDraft;
use App\Domains\Quotations\Actions\IssueQuotationRevision;
use App\Domains\Quotations\Actions\RecordManualQuotationPrice;
use App\Domains\Quotations\Actions\ResolveQuotationReview;
use App\Domains\Quotations\Actions\ReviseQuotation;
use App\Domains\Quotations\Actions\WithdrawQuotation;
use App\Http\Controllers\Controller;
use App\Http\Requests\Quotations\CalculateQuotationRequest;
use App\Http\Requests\Quotations\IssueQuotationRequest;
use App\Http\Requests\Quotations\ManualPricingAdjustmentRequest;
use App\Http\Requests\Quotations\ManualQuotationPriceRequest;
use App\Http\Requests\Quotations\ResolveQuotationReviewRequest;
use App\Http\Requests\Quotations\ReviseQuotationRequest;
use App\Http\Requests\Quotations\WithdrawQuotationRequest;
use App\Http\Resources\Quotations\QuotationResource;
use App\Models\Quotation;
use App\Models\QuotationRevision;
use App\Models\QuoteRequest;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class OrganisationQuotationController extends Controller
{
    public function index(Request $request)
    {
        $context = $request->attributes->get(TenantContext::class);
        Gate::authorize('viewAny', [Quotation::class, $context]);
        $query = $this->query($context)->with(['quoteRequest.items', 'revisions.lineItems', 'quoteRequest' => fn ($requests) => $requests
            ->withAggregate(['inventoryAnalyses as analysis_status' => fn ($analyses) => $analyses->orderByDesc('id')], 'status')])
            ->orderByDesc('id');
        $dates = $request->validate(['from' => 'sometimes|date_format:Y-m-d', 'to' => 'sometimes|date_format:Y-m-d']);
        foreach (['from' => '>=', 'to' => '<='] as $key => $operator) {
            if (isset($dates[$key])) {
                $query->whereDate('created_at', $operator, $dates[$key]);
            }
        }
        if ($request->filled('status')) {
            $query->where('status', $request->string('status')->toString());
        }
        if ($request->filled('search')) {
            $term = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $request->string('search')->toString()).'%';
            $query->where(function ($builder) use ($term): void {
                $builder->where('quote_number', 'ilike', $term)->orWhereHas('quoteRequest', fn ($q) => $q->where('contact_name', 'ilike', $term)->orWhere('contact_email', 'ilike', $term)
                    ->orWhere('journey->collection->postcode', 'ilike', $term)
                    ->orWhere('journey->delivery->postcode', 'ilike', $term));
            });
        }

        return QuotationResource::collection($query->paginate(min(max($request->integer('per_page', 20), 1), 100)));
    }

    public function store(Request $request, string $organisation, string $quoteRequest, CreateQuotationDraft $create)
    {
        $context = $request->attributes->get(TenantContext::class);
        Gate::authorize('create', [Quotation::class, $context]);
        $source = QuoteRequest::query()->where('provider_organisation_id', $context->organisation->getKey())->where('public_id', $quoteRequest)->with('items')->firstOrFail();
        $quotation = $create->handle($source, $request->user(), $request->attributes->get('request_id'));

        return (new QuotationResource($quotation))->response()->setStatusCode(201);
    }

    public function show(Request $request, string $organisation, string $quotation)
    {
        $context = $request->attributes->get(TenantContext::class);
        $entry = $this->query($context)->with(['quoteRequest.items', 'revisions.lineItems'])->where('public_id', $quotation)->firstOrFail();
        Gate::authorize('view', [$entry, $context]);

        return new QuotationResource($entry);
    }

    public function calculate(CalculateQuotationRequest $request, string $organisation, string $quotation, CalculateQuotationDraft $calculate)
    {
        $context = $request->attributes->get(TenantContext::class);
        Gate::authorize('calculate', [Quotation::class, $context]);
        $entry = $this->query($context)->where('public_id', $quotation)->firstOrFail();

        return response()->json(['data' => $calculate->handle($entry, $request->validated('vehicle_id'))]);
    }

    public function adjustPricing(ManualPricingAdjustmentRequest $request, string $organisation, string $quotation, ApplyManualPricingAdjustment $adjust): JsonResponse
    {
        $context = $request->attributes->get(TenantContext::class);
        Gate::authorize('override', [Quotation::class, $context]);
        $entry = $this->query($context)->where('public_id', $quotation)->firstOrFail();
        $result = $adjust->handle($entry, $request->user(), $request->validated('amount_minor'), $request->validated('description'), $request->validated('reason'), $request->attributes->get('request_id'));

        return response()->json(['data' => $result])->header('Cache-Control', 'no-store, private');
    }

    public function resolveReview(ResolveQuotationReviewRequest $request, string $organisation, string $quotation, ResolveQuotationReview $resolve): JsonResponse
    {
        $context = $request->attributes->get(TenantContext::class);
        Gate::authorize('override', [Quotation::class, $context]);
        $entry = $this->query($context)->where('public_id', $quotation)->firstOrFail();
        $result = $resolve->handle($entry, $request->user(), $request->validated('reason'), $request->attributes->get('request_id'));

        return response()->json(['data' => $result])->header('Cache-Control', 'no-store, private');
    }

    public function manualPrice(ManualQuotationPriceRequest $request, string $organisation, string $quotation, RecordManualQuotationPrice $record): JsonResponse
    {
        $context = $request->attributes->get(TenantContext::class);
        Gate::authorize('override', [Quotation::class, $context]);
        $entry = $this->query($context)->where('public_id', $quotation)->firstOrFail();
        $result = $record->handle($entry, $request->user(), $request->validated('amount_minor'), $request->validated('tax_minor', 0),
            $request->validated('tax_mode'), $request->validated('description'), $request->validated('reason'), $request->attributes->get('request_id'));

        return response()->json(['data' => $result])->header('Cache-Control', 'no-store, private');
    }

    public function issue(IssueQuotationRequest $request, string $organisation, string $quotation, IssueQuotationRevision $issue)
    {
        $context = $request->attributes->get(TenantContext::class);
        Gate::authorize('issue', [Quotation::class, $context]);
        $entry = $this->query($context)->where('public_id', $quotation)->firstOrFail();
        $revision = QuotationRevision::query()->where('quotation_id', $entry->getKey())->where('revision_number', $entry->latest_revision)->firstOrFail();
        $calculation = $revision->snapshot['calculation'] ?? null;
        if (! is_array($calculation) || ! is_array($calculation['pricing'] ?? null)) {
            throw ValidationException::withMessages(['quotation' => 'Run a fresh server-side quotation calculation before issuing.']);
        }
        $issued = $issue->handle($entry, $request->user(), $request->validated('type'), $revision->snapshot, $calculation['pricing'], new \DateTimeImmutable($request->validated('valid_until')), $request->attributes->get('request_id'));

        return new QuotationResource($entry->refresh()->load(['quoteRequest.items', 'revisions.lineItems']));
    }

    public function revise(ReviseQuotationRequest $request, string $organisation, string $quotation, ReviseQuotation $revise)
    {
        $context = $request->attributes->get(TenantContext::class);
        Gate::authorize('revise', [Quotation::class, $context]);
        $entry = $this->query($context)->where('public_id', $quotation)->firstOrFail();
        $revise->handle($entry, $request->user(), $request->validated('reason'), $request->attributes->get('request_id'));

        return new QuotationResource($entry->refresh()->load(['quoteRequest.items', 'revisions.lineItems']));
    }

    public function withdraw(WithdrawQuotationRequest $request, string $organisation, string $quotation, WithdrawQuotation $withdraw)
    {
        $context = $request->attributes->get(TenantContext::class);
        Gate::authorize('withdraw', [Quotation::class, $context]);
        $entry = $this->query($context)->where('public_id', $quotation)->firstOrFail();
        $withdraw->handle($entry, $request->user(), $request->validated('reason'), $request->attributes->get('request_id'));

        return new QuotationResource($entry->refresh()->load(['quoteRequest.items', 'revisions.lineItems']));
    }

    /** @return Builder<Quotation> */
    private function query(TenantContext $context): Builder
    {
        return Quotation::query()->where('provider_organisation_id', $context->organisation->getKey());
    }
}
