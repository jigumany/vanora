<?php

namespace App\Http\Controllers\Api\V1\Quotations;

use App\Domains\Quotations\Actions\AcceptQuotationRevision;
use App\Domains\Quotations\Actions\RejectQuotation;
use App\Http\Controllers\Controller;
use App\Http\Requests\Quotations\QuotationDecisionRequest;
use App\Http\Resources\Quotations\CustomerQuotationResource;
use App\Models\Quotation;
use App\Models\QuoteRequest;
use Illuminate\Http\Request;

class CustomerQuotationController extends Controller
{
    public function indexForAllCustomerRequests(Request $request)
    {
        $user = $request->user();
        $rows = Quotation::query()->whereHas('quoteRequest', fn ($query) => $query->where('customer_user_id', $user->getKey()))
            ->with(['quoteRequest', 'provider', 'revisions.lineItems'])->orderByDesc('created_at')->paginate(20);

        return CustomerQuotationResource::collection($rows)->response()->header('Cache-Control', 'private, no-store');
    }

    public function indexForCustomer(Request $request, string $requestId)
    {
        $user = $request->user();
        $quoteRequest = QuoteRequest::query()->where('public_id', $requestId)->where('customer_user_id', $user->getKey())->firstOrFail();

        return CustomerQuotationResource::collection(Quotation::query()->where('quote_request_id', $quoteRequest->getKey())->where('provider_organisation_id', $quoteRequest->provider_organisation_id)->with('revisions.lineItems')->orderByDesc('id')->paginate(20));
    }

    public function indexGuest(Request $request, string $requestId)
    {
        $quoteRequest = $request->attributes->get(QuoteRequest::class);
        abort_unless($quoteRequest instanceof QuoteRequest && $quoteRequest->public_id === $requestId, 404);

        return CustomerQuotationResource::collection(Quotation::query()->where('quote_request_id', $quoteRequest->getKey())->where('provider_organisation_id', $quoteRequest->provider_organisation_id)->with('revisions.lineItems')->orderByDesc('id')->paginate(20))
            ->response()->header('Referrer-Policy', 'no-referrer')->header('Cache-Control', 'no-store, private');
    }

    public function show(Request $request, string $quotation)
    {
        $user = $request->user();
        $entry = Quotation::query()->where('public_id', $quotation)->whereHas('quoteRequest', fn ($query) => $query->where('customer_user_id', $user->getKey()))
            ->with('revisions.lineItems')->firstOrFail();

        return new CustomerQuotationResource($entry);
    }

    public function showGuest(Request $request, string $requestId, string $quotation)
    {
        $quoteRequest = $request->attributes->get(QuoteRequest::class);
        abort_unless($quoteRequest instanceof QuoteRequest && $quoteRequest->public_id === $requestId, 404);
        $entry = Quotation::query()->where('public_id', $quotation)->where('quote_request_id', $quoteRequest->getKey())
            ->where('provider_organisation_id', $quoteRequest->provider_organisation_id)->with('revisions.lineItems')->firstOrFail();

        return (new CustomerQuotationResource($entry))->response()->header('Referrer-Policy', 'no-referrer')->header('Cache-Control', 'no-store, private');
    }

    public function accept(QuotationDecisionRequest $request, string $quotation, AcceptQuotationRevision $accept)
    {
        $entry = Quotation::query()->where('public_id', $quotation)->whereHas('quoteRequest', fn ($query) => $query->where('customer_user_id', $request->user()->getKey()))->firstOrFail();
        $acceptance = $accept->handle($entry, $request->validated('revision'), $request->user(), false, $request->attributes->get('request_id'));

        return response()->json(['data' => ['quotation_id' => $entry->public_id, 'revision' => $request->validated('revision'), 'status' => 'accepted', 'amount_minor' => $acceptance->accepted_amount_minor, 'currency' => $acceptance->currency, 'accepted_at' => $acceptance->accepted_at, 'terms_version' => $acceptance->terms_version, 'booking_created' => false, 'payment_received' => false]]);
    }

    public function acceptGuest(QuotationDecisionRequest $request, string $requestId, string $quotation, AcceptQuotationRevision $accept)
    {
        $quoteRequest = $request->attributes->get(QuoteRequest::class);
        abort_unless($quoteRequest instanceof QuoteRequest && $quoteRequest->public_id === $requestId, 404);
        $entry = Quotation::query()->where('public_id', $quotation)->where('quote_request_id', $quoteRequest->getKey())->where('provider_organisation_id', $quoteRequest->provider_organisation_id)->firstOrFail();
        $acceptance = $accept->handle($entry, $request->validated('revision'), null, true, $request->attributes->get('request_id'));

        return response()->json(['data' => ['quotation_id' => $entry->public_id, 'revision' => $request->validated('revision'), 'status' => 'accepted', 'amount_minor' => $acceptance->accepted_amount_minor, 'currency' => $acceptance->currency, 'accepted_at' => $acceptance->accepted_at, 'terms_version' => $acceptance->terms_version, 'booking_created' => false, 'payment_received' => false]])
            ->header('Referrer-Policy', 'no-referrer')->header('Cache-Control', 'no-store, private');
    }

    public function reject(QuotationDecisionRequest $request, string $quotation, RejectQuotation $reject)
    {
        $entry = Quotation::query()->where('public_id', $quotation)->whereHas('quoteRequest', fn ($query) => $query->where('customer_user_id', $request->user()->getKey()))->firstOrFail();
        $reject->handle($entry, $request->user(), false, $request->validated('revision'), $request->attributes->get('request_id'));

        return response()->json(['data' => ['quotation_id' => $entry->public_id, 'status' => 'rejected']]);
    }

    public function rejectGuest(QuotationDecisionRequest $request, string $requestId, string $quotation, RejectQuotation $reject)
    {
        $quoteRequest = $request->attributes->get(QuoteRequest::class);
        abort_unless($quoteRequest instanceof QuoteRequest && $quoteRequest->public_id === $requestId, 404);
        $entry = Quotation::query()->where('public_id', $quotation)->where('quote_request_id', $quoteRequest->getKey())->where('provider_organisation_id', $quoteRequest->provider_organisation_id)->firstOrFail();
        $reject->handle($entry, null, true, $request->validated('revision'), $request->attributes->get('request_id'));

        return response()->json(['data' => ['quotation_id' => $entry->public_id, 'status' => 'rejected']])->header('Cache-Control', 'no-store, private');
    }
}
