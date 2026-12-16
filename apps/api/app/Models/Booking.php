<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $public_id
 * @property int $provider_organisation_id
 * @property int $quote_request_id
 * @property int $quotation_acceptance_id
 * @property int|null $customer_user_id
 * @property string $booking_reference
 * @property string $status
 * @property string $allocation_status
 * @property string $fulfilment_status
 * @property string $payment_status
 * @property array<string,mixed> $snapshot
 * @property string $currency
 * @property int $total_minor
 * @property int $current_total_minor
 * @property CarbonImmutable|null $requested_start_at
 * @property CarbonImmutable|null $requested_end_at
 * @property CarbonImmutable|null $confirmed_start_at
 * @property CarbonImmutable|null $confirmed_end_at
 * @property CarbonImmutable|null $operational_start_at
 * @property CarbonImmutable|null $operational_end_at
 * @property CarbonImmutable|null $estimated_delivery_start_at
 * @property CarbonImmutable|null $estimated_delivery_end_at
 * @property CarbonImmutable|null $actual_collection_at
 * @property CarbonImmutable|null $actual_delivery_at
 * @property CarbonImmutable|null $confirmed_at
 * @property CarbonImmutable|null $cancelled_at
 */
#[Fillable(['provider_organisation_id', 'quote_request_id', 'quotation_acceptance_id', 'customer_user_id', 'booking_reference', 'status', 'allocation_status', 'fulfilment_status', 'payment_status', 'currency', 'total_minor', 'current_total_minor', 'snapshot', 'requested_start_at', 'requested_end_at', 'confirmed_start_at', 'confirmed_end_at', 'operational_start_at', 'operational_end_at', 'estimated_delivery_start_at', 'estimated_delivery_end_at', 'actual_collection_at', 'actual_delivery_at', 'confirmed_at', 'cancelled_at'])]
class Booking extends Model
{
    use HasUlids;

    /** @return list<string> */
    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    /** @return array<string,string> */
    protected function casts(): array
    {
        return ['snapshot' => 'array', 'requested_start_at' => 'immutable_datetime', 'requested_end_at' => 'immutable_datetime', 'confirmed_start_at' => 'immutable_datetime', 'confirmed_end_at' => 'immutable_datetime', 'operational_start_at' => 'immutable_datetime', 'operational_end_at' => 'immutable_datetime', 'estimated_delivery_start_at' => 'immutable_datetime', 'estimated_delivery_end_at' => 'immutable_datetime', 'actual_collection_at' => 'immutable_datetime', 'actual_delivery_at' => 'immutable_datetime', 'confirmed_at' => 'immutable_datetime', 'cancelled_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Organisation,$this> */
    public function provider(): BelongsTo
    {
        return $this->belongsTo(Organisation::class, 'provider_organisation_id');
    }

    /** @return BelongsTo<QuoteRequest,$this> */
    public function quoteRequest(): BelongsTo
    {
        return $this->belongsTo(QuoteRequest::class);
    }

    /** @return BelongsTo<QuotationAcceptance,$this> */
    public function acceptance(): BelongsTo
    {
        return $this->belongsTo(QuotationAcceptance::class, 'quotation_acceptance_id');
    }

    /** @return HasMany<BookingContact,$this> */
    public function contacts(): HasMany
    {
        return $this->hasMany(BookingContact::class);
    }

    /** @return HasMany<BookingStop,$this> */
    public function stops(): HasMany
    {
        return $this->hasMany(BookingStop::class)->orderBy('position');
    }

    /** @return HasMany<BookingStatusHistory,$this> */
    public function statusHistory(): HasMany
    {
        return $this->hasMany(BookingStatusHistory::class)->orderBy('created_at');
    }

    /** @return HasMany<BookingAllocation,$this> */
    public function allocations(): HasMany
    {
        return $this->hasMany(BookingAllocation::class);
    }

    /** @return HasMany<BookingFulfilmentEvent,$this> */
    public function fulfilmentEvents(): HasMany
    {
        return $this->hasMany(BookingFulfilmentEvent::class);
    }
}
