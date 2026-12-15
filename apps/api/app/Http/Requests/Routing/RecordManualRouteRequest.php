<?php

namespace App\Http\Requests\Routing;

use Illuminate\Foundation\Http\FormRequest;

final class RecordManualRouteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'route_kind' => ['required', 'string', 'in:loaded_journey,depot_to_collection,return_to_depot'],
            'depot_id' => ['required_if:route_kind,depot_to_collection,return_to_depot', 'nullable', 'string', 'size:26'],
            'distance_metres' => ['required', 'integer', 'min:1', 'max:100000000'],
            'duration_seconds' => ['required', 'integer', 'min:1', 'max:604800'],
            'departure_at' => ['nullable', 'date'],
            'reason' => ['required', 'string', 'min:10', 'max:500'],
        ];
    }
}
