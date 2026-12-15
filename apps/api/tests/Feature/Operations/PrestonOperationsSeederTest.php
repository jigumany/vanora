<?php

use App\Models\Organisation;
use App\Models\Quotation;
use App\Models\QuoteRequest;
use App\Models\RateCard;
use App\Models\User;
use Database\Seeders\AccessControlSeeder;
use Database\Seeders\ComplianceDocumentTypeSeeder;
use Database\Seeders\OperationalCatalogueSeeder;
use Database\Seeders\PrestonOperationsSeeder;
use Database\Seeders\PrestonQuotationSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    $this->seed([AccessControlSeeder::class, OperationalCatalogueSeeder::class, ComplianceDocumentTypeSeeder::class]);
    Storage::fake('compliance');
});

it('requires an explicit development opt-in and verified existing owner', function (): void {
    putenv('VANORA_SEED_OPERATIONAL_DEMO=false');
    $_ENV['VANORA_SEED_OPERATIONAL_DEMO'] = 'false';
    $_SERVER['VANORA_SEED_OPERATIONAL_DEMO'] = 'false';
    expect(fn () => app(PrestonOperationsSeeder::class)->run())->toThrow(RuntimeException::class);
    expect(Organisation::query()->where('slug', 'vanora-preston-demo')->exists())->toBeFalse();
    putenv('VANORA_SEED_OPERATIONAL_DEMO');
    unset($_ENV['VANORA_SEED_OPERATIONAL_DEMO'], $_SERVER['VANORA_SEED_OPERATIONAL_DEMO']);
});

it('seeds the Preston demonstration twice without duplicating or rewriting records', function (): void {
    $owner = User::factory()->create();
    putenv('VANORA_SEED_OPERATIONAL_DEMO=true');
    putenv('VANORA_DEMO_OWNER_EMAIL='.$owner->email);
    $_ENV['VANORA_SEED_OPERATIONAL_DEMO'] = 'true';
    $_ENV['VANORA_DEMO_OWNER_EMAIL'] = $owner->email;
    $_SERVER['VANORA_SEED_OPERATIONAL_DEMO'] = 'true';
    $_SERVER['VANORA_DEMO_OWNER_EMAIL'] = $owner->email;

    try {
        app(PrestonOperationsSeeder::class)->run();
        app(PrestonQuotationSeeder::class)->run();
        $organisation = Organisation::query()->where('slug', 'vanora-preston-demo')->firstOrFail();
        $isolationOrganisation = Organisation::query()->where('slug', 'vanora-isolation-demo')->firstOrFail();
        $firstCounts = [
            'organisations' => Organisation::query()->count(),
            'vehicles' => DB::table('vehicles')->where('organisation_id', $organisation->getKey())->count(),
            'documents' => DB::table('compliance_documents')->where('organisation_id', $organisation->getKey())->count(),
            'schedules' => DB::table('working_intervals')->where('organisation_id', $organisation->getKey())->count(),
        ];
        expect($firstCounts['vehicles'])->toBe(3)->and($firstCounts['documents'])->toBe(2)->and($firstCounts['schedules'])->toBeGreaterThan(0);
        expect(RateCard::query()->where('organisation_id', $organisation->getKey())->count())->toBeGreaterThanOrEqual(2)
            ->and(RateCard::query()->where('organisation_id', $isolationOrganisation->getKey())->where('name', 'Phase 04 isolation distance')->exists())->toBeTrue()
            ->and(QuoteRequest::query()->where('provider_organisation_id', $organisation->getKey())->count())->toBeGreaterThanOrEqual(3)
            ->and(Quotation::query()->where('provider_organisation_id', $organisation->getKey())->count())->toBeGreaterThanOrEqual(3);
        $sampleQuote = Quotation::query()->where('provider_organisation_id', $organisation->getKey())->where('quote_number', 'VN-DEMO-ISSUED')->firstOrFail();
        $sampleQuote->quoteRequest->forceFill(['contact_name' => 'Preserved operator edit'])->save();

        app(PrestonOperationsSeeder::class)->run();
        app(PrestonQuotationSeeder::class)->run();
        expect(Organisation::query()->count())->toBe($firstCounts['organisations'])
            ->and(RateCard::query()->where('organisation_id', $isolationOrganisation->getKey())->count())->toBe(1)
            ->and(DB::table('vehicles')->where('organisation_id', $organisation->getKey())->count())->toBe($firstCounts['vehicles'])
            ->and(DB::table('compliance_documents')->where('organisation_id', $organisation->getKey())->count())->toBe($firstCounts['documents'])
            ->and(DB::table('working_intervals')->where('organisation_id', $organisation->getKey())->count())->toBe($firstCounts['schedules'])
            ->and(Quotation::query()->where('provider_organisation_id', $organisation->getKey())->count())->toBe(3)
            ->and($sampleQuote->quoteRequest->fresh()->contact_name)->toBe('Preserved operator edit');

        $fixture = User::query()->where('email', 'demo-driver-one@vanora.test')->firstOrFail();
        $fixture->forceFill(['first_name' => 'Operator managed'])->save();
        expect(fn () => app(PrestonOperationsSeeder::class)->run())->toThrow(RuntimeException::class);
        expect($fixture->fresh()->first_name)->toBe('Operator managed');
    } finally {
        putenv('VANORA_SEED_OPERATIONAL_DEMO');
        putenv('VANORA_DEMO_OWNER_EMAIL');
        unset($_ENV['VANORA_SEED_OPERATIONAL_DEMO'], $_ENV['VANORA_DEMO_OWNER_EMAIL'], $_SERVER['VANORA_SEED_OPERATIONAL_DEMO'], $_SERVER['VANORA_DEMO_OWNER_EMAIL']);
    }
});
