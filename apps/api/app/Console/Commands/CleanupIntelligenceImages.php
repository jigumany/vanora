<?php

namespace App\Console\Commands;

use App\Models\InventoryAnalysisRequest;
use App\Models\QuoteRequestImage;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

final class CleanupIntelligenceImages extends Command
{
    protected $signature = 'intelligence:cleanup-images';

    protected $description = 'Remove private quote photographs and recognition results after configured retention periods';

    public function handle(): int
    {
        $originalsDeleted = 0;
        QuoteRequestImage::query()->whereNotNull('original_storage_key')->whereNotNull('original_retention_expires_at')
            ->where('original_retention_expires_at', '<=', now())->orderBy('id')->chunkById(100, function ($images) use (&$originalsDeleted): void {
                foreach ($images as $image) {
                    if ($image->original_storage_key !== null) {
                        Storage::disk($image->disk)->delete($image->original_storage_key);
                        $image->forceFill(['original_storage_key' => null, 'original_filename' => null])->save();
                        $originalsDeleted++;
                    }
                }
            });

        $imagesDeleted = 0;
        QuoteRequestImage::query()->whereNotNull('prepared_retention_expires_at')->where('prepared_retention_expires_at', '<=', now())
            ->orderBy('id')->chunkById(100, function ($images) use (&$imagesDeleted): void {
                foreach ($images as $image) {
                    $keys = array_filter([$image->original_storage_key, $image->prepared_storage_key, $image->thumbnail_storage_key]);
                    if ($keys !== []) {
                        Storage::disk($image->disk)->delete($keys);
                    }
                    $image->delete();
                    $imagesDeleted++;
                }
            });

        $resultsDeleted = InventoryAnalysisRequest::query()->whereNotNull('completed_at')
            ->where('completed_at', '<=', now()->subDays((int) config('intelligence.result_retention_days')))
            ->delete();
        DB::table('inventory_analysis_usage')->where('recorded_at', '<=', now()->subDays((int) config('intelligence.result_retention_days')))->delete();
        DB::table('inventory_analysis_budgets')->where('period_start', '<', now()->subYear()->toDateString())->delete();
        $this->info("Removed {$originalsDeleted} originals, {$imagesDeleted} image records and {$resultsDeleted} analysis results.");

        return self::SUCCESS;
    }
}
