<?php

namespace App\Http\Resources;

use App\Models\AuditEvent;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin AuditEvent */
class AuditEventResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'organisation_id' => $this->organisation_id,
            'actor_id' => $this->actor_public_id,
            'action' => $this->action,
            'subject_type' => $this->subject_type,
            'subject_id' => $this->subject_id,
            'before' => $this->before === null ? null : json_decode($this->before, true),
            'after' => $this->after === null ? null : json_decode($this->after, true),
            'reason' => $this->reason,
            'correlation_id' => $this->correlation_id,
            'recorded_at' => $this->recorded_at,
        ];
    }
}
