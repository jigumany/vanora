<?php

namespace App\Domains\Intelligence\Actions;

use App\Domains\Intelligence\Jobs\AnalyseInventoryRequest;
use App\Models\InventoryAnalysisRequest;
use App\Models\Organisation;
use App\Models\QuoteRequest;
use App\Models\QuoteRequestImage;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class StartInventoryAnalysis
{
    public function handle(QuoteRequest $quote, string $idempotencyKey): InventoryAnalysisRequest
    {
        $keyHash = hash('sha256', $idempotencyKey);

        return DB::transaction(function () use ($quote, $keyHash): InventoryAnalysisRequest {
            $lockedQuote = QuoteRequest::query()->whereKey($quote->getKey())
                ->where('provider_organisation_id', $quote->provider_organisation_id)->lockForUpdate()->firstOrFail();
            $byKey = InventoryAnalysisRequest::query()->where('quote_request_id', $lockedQuote->getKey())
                ->where('idempotency_key_hash', $keyHash)->first();
            $images = QuoteRequestImage::query()->where('provider_organisation_id', $lockedQuote->provider_organisation_id)
                ->where('quote_request_id', $lockedQuote->getKey())->whereNull('deleted_at')->orderBy('id')->lockForUpdate()->get();
            if ($images->isEmpty()) {
                throw ValidationException::withMessages(['images' => 'Upload at least one photograph before starting recognition.']);
            }
            if ($images->contains(fn (QuoteRequestImage $image): bool => $image->processing_status !== 'ready' || $image->prepared_storage_key === null)) {
                throw ValidationException::withMessages(['images' => 'Wait for all photographs to finish secure preparation.']);
            }

            $fingerprint = hash('sha256', $images->pluck('content_sha256')->implode(':'));
            if ($byKey !== null) {
                if (! hash_equals($byKey->input_fingerprint, $fingerprint)) {
                    throw ValidationException::withMessages(['Idempotency-Key' => 'This analysis key was already used for a different photograph set.']);
                }

                return $byKey;
            }
            if (DB::table('quotations')->where('quote_request_id', $lockedQuote->getKey())->exists()
                || DB::table('bookings')->where('quote_request_id', $lockedQuote->getKey())->exists()) {
                throw ValidationException::withMessages(['analysis' => 'Inventory recognition cannot change after quotation generation.']);
            }
            if (app()->environment('production') && $images->contains(fn (QuoteRequestImage $image): bool => $image->security_status !== 'scanner_approved')) {
                throw ValidationException::withMessages(['images' => 'Automated recognition is unavailable until production image malware scanning is configured. You can continue with manual inventory entry.']);
            }

            $previous = InventoryAnalysisRequest::query()->where('quote_request_id', $lockedQuote->getKey())
                ->where('input_fingerprint', $fingerprint)->latest('id')->first();
            if ($previous !== null && in_array($previous->status, ['completed', 'requires_review', 'queued', 'processing'], true)) {
                return $previous;
            }
            $organisation = Organisation::query()->whereKey($lockedQuote->provider_organisation_id)->lockForUpdate()->firstOrFail();
            $estimate = config('intelligence.provider') === 'fake' ? 0 : (int) config('intelligence.estimated_cost_microusd_per_analysis');
            $this->reserveBudget('organisation', (string) $organisation->getKey(), now()->startOfMonth()->toDateString(),
                (int) config('intelligence.max_analyses_per_organisation_month'),
                (int) config('intelligence.max_estimated_cost_microusd_per_organisation_month'), $estimate);
            $this->reserveBudget('global', 'global', now()->toDateString(),
                (int) config('intelligence.max_analyses_globally_per_day'),
                (int) config('intelligence.max_estimated_cost_microusd_globally_per_day'), $estimate);

            if ($previous !== null) {
                $previous->forceFill(['idempotency_key_hash' => $keyHash, 'status' => 'queued', 'attempt_count' => 0,
                    'provider' => config('intelligence.provider'), 'model_identifier' => config('intelligence.model') ?: 'unconfigured',
                    'estimated_cost_microusd' => $estimate, 'error_classification' => null,
                    'started_at' => null, 'completed_at' => null])->save();
                $previous->images()->syncWithPivotValues($images->modelKeys(), [
                    'provider_organisation_id' => $lockedQuote->provider_organisation_id,
                    'quote_request_id' => $lockedQuote->getKey(),
                ]);
                $analysis = $previous;
            } else {
                $analysis = InventoryAnalysisRequest::query()->create([
                    'provider_organisation_id' => $lockedQuote->provider_organisation_id, 'quote_request_id' => $lockedQuote->getKey(),
                    'idempotency_key_hash' => $keyHash, 'input_fingerprint' => $fingerprint, 'input_version' => 1,
                    'provider' => (string) config('intelligence.provider'), 'model_identifier' => (string) (config('intelligence.model') ?: 'unconfigured'),
                    'prompt_version' => (string) config('intelligence.prompt_version'), 'schema_version' => '1',
                    'status' => 'queued', 'attempt_count' => 0, 'estimated_cost_microusd' => $estimate,
                ]);
                $analysis->images()->attach($images->modelKeys(), [
                    'provider_organisation_id' => $lockedQuote->provider_organisation_id,
                    'quote_request_id' => $lockedQuote->getKey(),
                ]);
            }

            AnalyseInventoryRequest::dispatch($analysis->public_id)->onQueue((string) config('intelligence.analysis_queue'))->afterCommit();

            return $analysis;
        });
    }

    private function reserveBudget(string $scope, string $key, string $period, int $countLimit, int $costLimit, int $cost): void
    {
        DB::table('inventory_analysis_budgets')->insertOrIgnore([
            'scope_type' => $scope, 'scope_key' => $key, 'period_start' => $period,
            'analysis_count' => 0, 'estimated_cost_microusd' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $budget = DB::table('inventory_analysis_budgets')->where('scope_type', $scope)->where('scope_key', $key)
            ->whereDate('period_start', $period)->lockForUpdate()->first();
        if ($budget === null || $budget->analysis_count >= $countLimit || $budget->estimated_cost_microusd + $cost > $costLimit) {
            throw ValidationException::withMessages(['analysis' => 'The configured inventory recognition usage limit has been reached. Continue with manual inventory entry.']);
        }
        DB::table('inventory_analysis_budgets')->where('id', $budget->id)->update([
            'analysis_count' => $budget->analysis_count + 1,
            'estimated_cost_microusd' => $budget->estimated_cost_microusd + $cost,
            'updated_at' => now(),
        ]);
    }
}
