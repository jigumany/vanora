<?php

namespace App\Console\Commands;

use App\Models\InventoryAnalysisRequest;
use App\Models\QuoteRequestImage;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class RecoverStaleInventoryAnalyses extends Command
{
    protected $signature = 'intelligence:recover-stale';

    protected $description = 'Fail stale inventory jobs safely so customers and operators can retry or continue manually';

    public function handle(): int
    {
        $cutoff = now()->subHours(2);
        $stale = InventoryAnalysisRequest::query()->whereIn('status', ['pending', 'preparing_images', 'queued', 'processing'])
            ->where('updated_at', '<=', $cutoff)->orderBy('id')->limit(500)->get();
        foreach ($stale as $analysis) {
            DB::transaction(function () use ($analysis): void {
                $row = InventoryAnalysisRequest::query()->whereKey($analysis->getKey())->lockForUpdate()->first();
                if ($row === null || ! in_array($row->status, ['pending', 'preparing_images', 'queued', 'processing'], true)
                    || $row->updated_at?->greaterThan(now()->subHours(2))) {
                    return;
                }
                $row->forceFill(['status' => 'failed', 'completed_at' => now(), 'error_classification' => 'worker_interrupted'])->save();
                DB::table('inventory_analysis_usage')->insertOrIgnore([
                    'provider_organisation_id' => $row->provider_organisation_id, 'analysis_request_id' => $row->getKey(),
                    'provider' => $row->provider, 'model_identifier' => $row->model_identifier,
                    'image_count' => $row->images()->count(), 'input_tokens' => null, 'output_tokens' => null,
                    'estimated_cost_microusd' => $row->estimated_cost_microusd, 'outcome' => 'failed', 'recorded_at' => now(),
                ]);
            });
        }
        QuoteRequestImage::query()->where('processing_status', 'preparing')->where('updated_at', '<=', now()->subMinutes(30))
            ->update(['processing_status' => 'failed', 'rejection_reason' => 'worker_interrupted']);
        $this->info('Recovered '.$stale->count().' stale inventory analyses.');

        return self::SUCCESS;
    }
}
