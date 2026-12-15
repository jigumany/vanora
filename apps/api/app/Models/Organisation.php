<?php

namespace App\Models;

use App\Enums\OrganisationStatus;
use App\Enums\VerificationStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @property string $public_id
 * @property string $name
 * @property string|null $legal_name
 * @property string $slug
 * @property string $type
 * @property string|null $contact_email
 * @property string|null $contact_phone
 * @property string $country_code
 * @property string $timezone
 * @property string $currency
 * @property OrganisationStatus|string $status
 * @property VerificationStatus|string $verification_status
 * @property int $created_by
 * @property Carbon $created_at
 */
#[Fillable(['name', 'legal_name', 'slug', 'type', 'contact_email', 'contact_phone', 'country_code', 'timezone', 'currency'])]
class Organisation extends Model
{
    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    protected static function booted(): void
    {
        static::creating(fn (self $organisation) => $organisation->public_id ??= (string) Str::ulid());
    }

    protected function casts(): array
    {
        return [
            'status' => OrganisationStatus::class,
            'verification_status' => VerificationStatus::class,
        ];
    }

    /** @return HasMany<OrganisationMembership, $this> */
    public function memberships(): HasMany
    {
        return $this->hasMany(OrganisationMembership::class);
    }

    /** @return HasMany<OrganisationInvitation, $this> */
    public function invitations(): HasMany
    {
        return $this->hasMany(OrganisationInvitation::class);
    }

    /** @return HasMany<OrganisationService, $this> */
    public function services(): HasMany
    {
        return $this->hasMany(OrganisationService::class);
    }

    /** @return HasMany<RateCard, $this> */
    public function rateCards(): HasMany
    {
        return $this->hasMany(RateCard::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
