<?php

namespace Database\Factories;

use App\Models\Organisation;
use App\Models\QuoteRequest;
use App\Models\TransportService;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class QuoteRequestFactory extends Factory
{
    protected $model = QuoteRequest::class;

    public function definition(): array
    {
        return [
            'provider_organisation_id' => fn (): int => Organisation::query()->forceCreate([
                'name' => 'Quote Request Provider', 'slug' => 'quote-request-'.Str::lower(Str::random(12)),
                'type' => 'transport_company', 'created_by' => User::factory()->create()->getKey(),
            ])->getKey(),
            'contact_name' => 'Test Guest', 'contact_email' => $this->faker->safeEmail(), 'channel' => 'direct',
            'transport_service_id' => fn (): int => TransportService::factory()->create()->getKey(),
            'journey' => [], 'collection_access' => [], 'delivery_access' => [], 'status' => 'submitted', 'inventory_confirmed' => false,
        ];
    }
}
