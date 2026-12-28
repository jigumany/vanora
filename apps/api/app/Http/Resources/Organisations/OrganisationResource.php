<?php

namespace App\Http\Resources\Organisations;

use App\Domains\AccessControl\TenantContext;
use App\Models\Organisation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Organisation */
class OrganisationResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var TenantContext|null $context */
        $context = $request->attributes->get(TenantContext::class);
        $membership = $context?->membership;
        if ($membership === null && $this->relationLoaded('memberships')) {
            $membership = $this->memberships->firstWhere('user_id', $request->user()?->getKey());
        }
        $permissions = $membership?->role?->permissions?->pluck('key')->values() ?? [];

        return [
            'id' => $this->public_id,
            'name' => $this->name,
            'legal_name' => $this->legal_name,
            'slug' => $this->slug,
            'type' => $this->type,
            'contact_email' => $this->contact_email,
            'contact_phone' => $this->contact_phone,
            'country_code' => $this->country_code,
            'timezone' => $this->timezone,
            'currency' => $this->currency,
            'status' => $this->status,
            'verification_status' => $this->verification_status,
            'created_at' => $this->created_at,
            'my_permissions' => $permissions,
        ];
    }
}
