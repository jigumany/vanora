<?php

namespace App\Models;

use App\Enums\MembershipStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @property int $organisation_id
 * @property int $user_id
 * @property int $role_id
 * @property string $public_id
 * @property MembershipStatus|string $status
 * @property Carbon|null $joined_at
 * @property int|null $invited_by
 * @property-read AccessRole|null $role
 * @property-read User|null $user
 */
#[Fillable(['organisation_id', 'user_id', 'role_id', 'status', 'joined_at', 'invited_by'])]
class OrganisationMembership extends Model
{
    protected static function booted(): void
    {
        static::creating(fn (self $membership) => $membership->public_id ??= (string) Str::ulid());
    }

    protected function casts(): array
    {
        return ['status' => MembershipStatus::class, 'joined_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Organisation, $this> */
    public function organisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<AccessRole, $this> */
    public function role(): BelongsTo
    {
        return $this->belongsTo(AccessRole::class, 'role_id');
    }
}
