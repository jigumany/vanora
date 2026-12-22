<?php

namespace App\Domains\Intelligence\Jobs;

use App\Domains\Intelligence\Actions\PersistInventorySuggestions;
use App\Domains\Intelligence\Contracts\InventoryVisionProvider;
use App\Domains\Intelligence\DTOs\InventoryVisionRequest;
use App\Domains\Intelligence\Enums\AnalysisStatus;
use App\Domains\Intelligence\Providers\InventoryVisionFailure;
use App\Domains\Intelligence\Services\InventoryRecognitionSchema;
use App\Models\InventoryAnalysisRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

final class AnalyseInventoryRequest implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $timeout = 100;

    public int $uniqueFor = 900;

    public function __construct(public readonly string $analysisPublicId) {}

    public function uniqueId(): string
    {
        return $this->analysisPublicId;
    }

    public function tries(): int
    {
        return max(1, (int) config('intelligence.max_attempts', 3));
    }

    /** @return array<int, int> */
    public function backoff(): array
    {
        return [5, 30, 90];
    }

    public function handle(InventoryVisionProvider $provider, PersistInventorySuggestions $persist): void
    {
        $analysis = DB::transaction(function (): ?InventoryAnalysisRequest {
            $row = InventoryAnalysisRequest::query()->where('public_id', $this->analysisPublicId)->lockForUpdate()->first();
            if ($row === null || in_array($row->status, ['cancelled', 'completed', 'requires_review', 'failed'], true)) {
                return null;
            }
            if (! in_array($row->status, ['queued', 'processing'], true)) {
                return null;
            }
            $row->forceFill(['status' => AnalysisStatus::Processing->value, 'attempt_count' => $row->attempt_count + 1,
                'started_at' => $row->started_at ?? now(), 'error_classification' => null])->save();

            return $row->load(['images' => fn ($query) => $query->whereNull('quote_request_images.deleted_at')]);
        });
        if ($analysis === null || $analysis->images->isEmpty()) {
            return;
        }
        if ($analysis->images->contains(fn ($image): bool => $image->security_status !== 'scanner_approved')) {
            $this->failAnalysis($analysis, 'malware_scan_required');

            return;
        }

        if (Cache::has($this->circuitOpenKey())) {
            $this->handleProviderFailure($analysis, 'provider_circuit_open', true);

            return;
        }

        try {
            $images = [];
            foreach ($analysis->images as $image) {
                if ($image->processing_status !== 'ready' || $image->prepared_storage_key === null) {
                    $this->failAnalysis($analysis, 'image_not_prepared');

                    return;
                }
                $images[] = ['id' => $image->public_id, 'mime_type' => 'image/jpeg',
                    'bytes' => Storage::disk($image->disk)->get($image->prepared_storage_key)];
            }
            $result = $provider->analyse(new InventoryVisionRequest($analysis->public_id, $images,
                (string) config('intelligence.model'), (string) config('intelligence.prompt_version')));
            $validated = InventoryRecognitionSchema::validate($result->payload, $analysis->images->pluck('public_id')->all());
            $persist->handle($analysis, $validated, $result->providerRequestReference, $result->inputTokens, $result->outputTokens);
            Cache::forget($this->circuitFailureKey());
            Cache::forget($this->circuitOpenKey());
        } catch (InventoryVisionFailure $exception) {
            if ($exception->retryable) {
                $this->recordProviderFailure();
            }
            $this->handleProviderFailure($analysis, $exception->classification, $exception->retryable);
            if ($exception->retryable && $analysis->attempt_count < $this->tries()) {
                throw $exception;
            }
        } catch (ValidationException) {
            $this->failAnalysis($analysis, 'invalid_structured_response');
        } catch (Throwable) {
            $this->handleProviderFailure($analysis, 'analysis_processing_error', true);
            if ($analysis->attempt_count < $this->tries()) {
                throw new InventoryVisionFailure('analysis_processing_error', true);
            }
        }
    }

    public function failed(?Throwable $exception): void
    {
        InventoryAnalysisRequest::query()->where('public_id', $this->analysisPublicId)
            ->whereIn('status', ['queued', 'processing'])->update([
                'status' => AnalysisStatus::Failed->value, 'completed_at' => now(),
                'error_classification' => 'worker_attempts_exhausted',
            ]);
    }

    private function handleProviderFailure(InventoryAnalysisRequest $analysis, string $classification, bool $retryable): void
    {
        $status = $retryable && $analysis->attempt_count < $this->tries() ? AnalysisStatus::Queued->value : AnalysisStatus::Failed->value;
        $analysis->forceFill(['status' => $status, 'error_classification' => $classification,
            'completed_at' => $status === AnalysisStatus::Failed->value ? now() : null])->save();
        if ($status === AnalysisStatus::Failed->value) {
            $this->recordFailedUsage($analysis);
        }
    }

    private function failAnalysis(InventoryAnalysisRequest $analysis, string $classification): void
    {
        $analysis->forceFill(['status' => AnalysisStatus::Failed->value, 'error_classification' => $classification, 'completed_at' => now()])->save();
        $this->recordFailedUsage($analysis);
    }

    private function recordFailedUsage(InventoryAnalysisRequest $analysis): void
    {
        DB::table('inventory_analysis_usage')->insertOrIgnore([
            'provider_organisation_id' => $analysis->provider_organisation_id, 'analysis_request_id' => $analysis->getKey(),
            'provider' => $analysis->provider, 'model_identifier' => $analysis->model_identifier,
            'image_count' => $analysis->images()->count(), 'input_tokens' => null, 'output_tokens' => null,
            'estimated_cost_microusd' => $analysis->estimated_cost_microusd, 'outcome' => 'failed', 'recorded_at' => now(),
        ]);
    }

    private function circuitFailureKey(): string
    {
        return 'intelligence:provider-failures:'.(string) config('intelligence.provider');
    }

    private function circuitOpenKey(): string
    {
        return 'intelligence:provider-circuit-open:'.(string) config('intelligence.provider');
    }

    private function recordProviderFailure(): void
    {
        $threshold = max(1, (int) config('intelligence.circuit_failure_threshold', 5));
        $ttl = max(1, (int) config('intelligence.circuit_open_seconds', 60));
        Cache::add($this->circuitFailureKey(), 0, $ttl);
        $failures = (int) Cache::increment($this->circuitFailureKey());
        if ($failures >= $threshold) {
            Cache::put($this->circuitOpenKey(), true, now()->addSeconds($ttl));
        }
    }
}
