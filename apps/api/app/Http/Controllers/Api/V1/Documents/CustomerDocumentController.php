<?php

namespace App\Http\Controllers\Api\V1\Documents;

use App\Domains\AccessControl\TenantContext;
use App\Domains\Documents\SimplePdf;
use App\Models\Booking;
use App\Models\Quotation;
use App\Models\QuoteRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class CustomerDocumentController
{
    public function providerQuotation(Request $request, string $organisation, string $quotation, SimplePdf $pdf): mixed
    {
        $context = $request->attributes->get(TenantContext::class);
        abort_unless($context instanceof TenantContext, 404);
        $request->validate(['revision' => ['sometimes', 'integer', 'min:1']]);
        $entry = Quotation::query()->where('provider_organisation_id', $context->organisation->getKey())
            ->where('public_id', $quotation)->with(['provider', 'quoteRequest', 'revisions.lineItems'])->firstOrFail();
        Gate::authorize('view', [$entry, $context]);

        return $this->quotationPdf($entry, $pdf, $request->integer('revision') ?: null);
    }

    public function quotation(Request $request, string $quotation, SimplePdf $pdf): mixed
    {
        $request->validate(['revision' => ['sometimes', 'integer', 'min:1']]);
        $entry = Quotation::query()->where('public_id', $quotation)
            ->whereHas('quoteRequest', fn ($query) => $query->where('customer_user_id', $request->user()->getKey()))
            ->with(['provider', 'quoteRequest', 'revisions.lineItems'])->firstOrFail();

        return $this->quotationPdf($entry, $pdf, $request->integer('revision') ?: null);
    }

    public function guestQuotation(Request $request, string $requestId, string $quotation, SimplePdf $pdf): mixed
    {
        $request->validate(['revision' => ['sometimes', 'integer', 'min:1']]);
        $quoteRequest = $request->attributes->get(QuoteRequest::class);
        abort_unless($quoteRequest instanceof QuoteRequest && $quoteRequest->public_id === $requestId, 404);
        $entry = Quotation::query()->where('public_id', $quotation)->where('quote_request_id', $quoteRequest->getKey())
            ->where('provider_organisation_id', $quoteRequest->provider_organisation_id)->with(['provider', 'quoteRequest', 'revisions.lineItems'])->firstOrFail();

        return $this->quotationPdf($entry, $pdf, $request->integer('revision') ?: null);
    }

    public function receipt(Request $request, string $booking, string $entry, SimplePdf $pdf): mixed
    {
        $bookingRecord = Booking::query()->where('public_id', $booking)->where('customer_user_id', $request->user()->getKey())->firstOrFail();

        return $this->receiptPdf($bookingRecord, $entry, $pdf);
    }

    public function guestReceipt(Request $request, string $requestId, string $booking, string $entry, SimplePdf $pdf): mixed
    {
        $quoteRequest = $request->attributes->get(QuoteRequest::class);
        abort_unless($quoteRequest instanceof QuoteRequest && $quoteRequest->public_id === $requestId, 404);
        $bookingRecord = Booking::query()->where('quote_request_id', $quoteRequest->getKey())->where('provider_organisation_id', $quoteRequest->provider_organisation_id)
            ->whereNull('customer_user_id')->where('public_id', $booking)->firstOrFail();

        return $this->receiptPdf($bookingRecord, $entry, $pdf);
    }

    public function bookingSummary(Request $request, string $booking, SimplePdf $pdf): mixed
    {
        $record = Booking::query()->where('public_id', $booking)->where('customer_user_id', $request->user()->getKey())->with(['provider', 'stops'])->firstOrFail();

        return $this->bookingPdf($record, $pdf);
    }

    public function guestBookingSummary(Request $request, string $requestId, string $booking, SimplePdf $pdf): mixed
    {
        $quoteRequest = $request->attributes->get(QuoteRequest::class);
        abort_unless($quoteRequest instanceof QuoteRequest && $quoteRequest->public_id === $requestId, 404);
        $record = Booking::query()->where('quote_request_id', $quoteRequest->getKey())->where('provider_organisation_id', $quoteRequest->provider_organisation_id)
            ->whereNull('customer_user_id')->where('public_id', $booking)->with(['provider', 'stops'])->firstOrFail();

        return $this->bookingPdf($record, $pdf);
    }

    private function bookingPdf(Booking $booking, SimplePdf $pdf): mixed
    {
        $brand = DB::table('organisation_website_settings')->where('organisation_id', $booking->provider_organisation_id)->value('brand_name');
        $lines = [
            'Provider: '.(is_string($brand) && $brand !== '' ? $brand : $booking->provider->name),
            'Booking reference: '.$booking->booking_reference,
            'Status: '.str_replace('_', ' ', $booking->status),
            'Fulfilment status: '.str_replace('_', ' ', $booking->fulfilment_status),
            'Requested collection: '.($booking->requested_start_at?->toIso8601String() ?? 'Not specified'),
            'Confirmed collection: '.($booking->confirmed_start_at?->toIso8601String() ?? 'Awaiting provider confirmation'),
            'Total: '.strtoupper($booking->currency).' '.number_format($booking->current_total_minor / 100, 2),
        ];
        foreach ($booking->stops as $stop) {
            /** @var mixed $locationSnapshot */
            $locationSnapshot = $stop->location_snapshot;
            $location = is_array($locationSnapshot) ? $locationSnapshot : [];
            $parts = [];
            foreach (['address_line_1', 'postcode'] as $field) {
                $value = $location[$field] ?? null;
                if (is_string($value) && $value !== '') {
                    $parts[] = $value;
                }
            }
            $lines[] = ucfirst($stop->type).': '.implode(', ', $parts);
        }
        $contents = $pdf->render('Customer booking summary', $lines, $this->accentFor($booking->provider_organisation_id));

        return response($contents, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="booking-'.$booking->booking_reference.'.pdf"', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    private function quotationPdf(Quotation $quotation, SimplePdf $pdf, ?int $revisionNumber = null): mixed
    {
        $revision = $quotation->revisions->firstWhere('revision_number', $revisionNumber ?? $quotation->latest_revision);
        abort_if($revision === null || ! in_array($revision->status, ['issued', 'accepted', 'expired', 'withdrawn', 'superseded'], true), 404);
        $snapshot = $revision->snapshot;
        $businessName = DB::table('organisation_website_settings')->where('organisation_id', $quotation->provider_organisation_id)->value('brand_name');
        $brand = is_string($businessName) && $businessName !== '' ? $businessName : $quotation->provider->name;
        $lines = ['Provider: '.$brand, 'Quotation: '.$quotation->quote_number.' · Revision '.$revision->revision_number,
            'Issued: '.($revision->issued_at?->toIso8601String() ?? 'Not issued'),
            'Customer: '.$quotation->quoteRequest->contact_name, 'Email: '.$quotation->quoteRequest->contact_email,
            'Status: '.$revision->status, 'Quotation type: '.$revision->type,
            'Valid until: '.($revision->valid_until?->toIso8601String() ?? 'Not specified'), ''];
        foreach ($this->journeyLines($snapshot['quote_request']['journey'] ?? $quotation->quoteRequest->journey) as $journeyLine) {
            $lines[] = $journeyLine;
        }
        $lines[] = 'Preferred date: '.($snapshot['quote_request']['preferred_date'] ?? $quotation->quoteRequest->preferred_date?->toDateString() ?? 'Not specified');
        $inventory = $snapshot['inventory'] ?? [];
        if (is_array($inventory) && $inventory !== []) {
            $lines[] = '';
            $lines[] = 'Inventory summary';
            foreach ($inventory as $item) {
                if (is_array($item)) {
                    $lines[] = (string) ($item['snapshot_name'] ?? 'Item').' · quantity '.(string) ($item['quantity'] ?? 1);
                }
            }
        }
        foreach ([['route', 'Route summary'], ['capacity', 'Vehicle suitability'], ['labour', 'Labour and assistance']] as [$key, $label]) {
            $summary = $snapshot[$key]['customer_summary'] ?? null;
            if (is_array($summary) && $summary !== []) {
                $lines[] = $label.': '.implode('; ', $this->scalarValues($summary));
            }
        }
        $lines[] = '';
        $lines[] = 'Itemised charges';
        foreach ($revision->lineItems as $item) {
            $lines[] = $item->description.' · '.$item->quantity.' '.$item->unit.' · '.strtoupper($revision->currency).' '.number_format($item->total_minor / 100, 2);
        }
        $lines[] = '';
        $lines[] = 'Subtotal: '.strtoupper($revision->currency).' '.number_format($revision->subtotal_minor / 100, 2);
        $lines[] = 'Discount: '.strtoupper($revision->currency).' '.number_format($revision->discount_minor / 100, 2);
        $lines[] = 'Tax: '.strtoupper($revision->currency).' '.number_format($revision->tax_minor / 100, 2);
        $lines[] = 'Total: '.strtoupper($revision->currency).' '.number_format($revision->total_minor / 100, 2);
        if ($revision->customer_terms) {
            $lines[] = '';
            $lines[] = 'Terms';
            array_push($lines, ...$this->wrap($revision->customer_terms));
        }
        $wrapped = [];
        foreach ($lines as $line) {
            array_push($wrapped, ...$this->wrap($line));
        }
        $logo = str_contains(strtolower($brand), 'man with a van') ? resource_path('branding/man-with-a-van-master-logo.png') : null;
        $contents = $pdf->render('Customer quotation', $wrapped, $this->accentFor($quotation->provider_organisation_id), $logo);

        return response($contents, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="quotation-'.$quotation->quote_number.'-r'.$revision->revision_number.'.pdf"', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    private function receiptPdf(Booking $booking, string $entryId, SimplePdf $pdf): mixed
    {
        $payment = DB::table('booking_financial_entries')->where('organisation_id', $booking->provider_organisation_id)->where('booking_id', $booking->getKey())
            ->where('public_id', $entryId)->where('kind', 'payment')->where('status', 'confirmed')->first() ?? abort(404);
        $provider = $booking->provider()->firstOrFail();
        $website = DB::table('organisation_website_settings')->where('organisation_id', $booking->provider_organisation_id)->first(['brand_name']);
        $brand = is_string($website?->brand_name) && $website->brand_name !== '' ? $website->brand_name : $provider->name;
        $contents = $pdf->render('Payment receipt · '.$brand, [
            'Receipt for booking '.$booking->booking_reference, 'Transport provider: '.$brand,
            'Payment date: '.$payment->occurred_at, 'Payment method: '.($payment->method ?? 'Not specified'),
            'External reference: '.($payment->external_reference ?: 'Not supplied'),
            'Amount received: '.strtoupper($payment->currency).' '.number_format(((int) $payment->amount_minor) / 100, 2),
            '', 'This receipt records a confirmed external payment entry reported by the transport provider.',
        ], $this->accentFor($booking->provider_organisation_id));

        return response($contents, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="receipt-'.$booking->booking_reference.'-'.$entryId.'.pdf"', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    /** @return list<string> */
    private function wrap(string $value): array
    {
        $lines = [];
        foreach (explode("\n", wordwrap($value, 90, "\n", true)) as $line) {
            $lines[] = $line;
        }

        return $lines;
    }

    private function accentFor(int $organisationId): string
    {
        $palette = DB::table('organisation_website_settings')->where('organisation_id', $organisationId)->value('brand_palette');

        return match ($palette) {
            'forest_sun' => '#14532D',
            'berry_ice' => '#831843',
            'royal_sky' => '#1E40AF',
            default => '#1800FF',
        };
    }

    /** @return list<string> */
    private function journeyLines(mixed $journey): array
    {
        if (! is_array($journey)) {
            return [];
        }

        $lines = [];
        foreach (['collection' => 'Collection', 'delivery' => 'Delivery'] as $point => $label) {
            $address = $journey[$point] ?? null;
            if (! is_array($address)) {
                continue;
            }

            $parts = [];
            foreach (['address_line_1', 'postcode'] as $field) {
                $value = $address[$field] ?? null;
                if (is_string($value) && $value !== '') {
                    $parts[] = $value;
                }
            }

            if ($parts !== []) {
                $lines[] = $label.': '.implode(', ', $parts);
            }
        }

        return $lines;
    }

    /** @param array<string, mixed> $values @return list<string> */
    private function scalarValues(array $values): array
    {
        $lines = [];
        foreach ($values as $key => $value) {
            if (is_scalar($value)) {
                $lines[] = str_replace('_', ' ', (string) $key).': '.(string) $value;
            } elseif (is_array($value)) {
                array_push($lines, ...$this->scalarValues($value));
            }
        }

        return $lines;
    }
}
