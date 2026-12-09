<?php

namespace App\Http\Resources\Organisations;

use App\Models\OrganisationMembership;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin OrganisationMembership */
class MembershipResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->public_id,
            'status' => $this->getRawOriginal('status'),
            'role' => $this->role?->key,
            'permissions' => $this->user_id === $request->user()?->getKey() ? ($this->role?->permissions->pluck('key')->values() ?? []) : [],
            'joined_at' => $this->joined_at,
            'user' => [
                'id' => $this->user?->public_id,
                'first_name' => $this->user?->first_name,
                'last_name' => $this->user?->last_name,
                'email' => $this->user?->email,
            ],
        ];
    }
}
