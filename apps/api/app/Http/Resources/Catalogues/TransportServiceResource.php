<?php

namespace App\Http\Resources\Catalogues;

use App\Models\TransportService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin TransportService */
class TransportServiceResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->public_id, 'code' => $this->code, 'name' => $this->name,
            'description' => $this->description, 'is_active' => $this->is_active, 'display_order' => $this->display_order,

        ];
    }
}
