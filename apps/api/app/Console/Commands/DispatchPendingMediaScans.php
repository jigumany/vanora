<?php

namespace App\Console\Commands;

use App\Domains\Security\Jobs\ScanStoredMedia;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class DispatchPendingMediaScans extends Command
{
    protected $signature = 'media:scan-pending';

    protected $description = 'Dispatch private quarantined media that still needs a malware scan';

    public function handle(): int
    {
        if (! Schema::hasColumn('organisation_website_media', 'scanner_status')
            || ! Schema::hasColumn('compliance_documents', 'scanner_status')
            || ! Schema::hasTable('workforce_profile_media')
            || ! Schema::hasTable('vehicle_media')) {
            $this->warn('Media scan dispatch skipped until all Phase 08 media migrations have run.');

            return self::SUCCESS;
        }

        $count = 0;
        DB::table('quote_request_images')->whereNotNull('original_storage_key')->whereIn('security_status', ['quarantined', 'scanner_approved'])
            ->orderBy('id')->chunkById(100, function ($images) use (&$count): void {
                foreach ($images as $image) {
                    ScanStoredMedia::dispatch('quote_image', $image->public_id);
                    $count++;
                }
            });
        DB::table('organisation_website_media')->whereIn('scanner_status', ['pending', 'unavailable'])
            ->orderBy('id')->chunkById(100, function ($mediaRows) use (&$count): void {
                foreach ($mediaRows as $media) {
                    ScanStoredMedia::dispatch('website_media', $media->public_id);
                    $count++;
                }
            });
        DB::table('compliance_documents')->whereIn('scanner_status', ['pending', 'unavailable'])
            ->orderBy('id')->chunkById(100, function ($documents) use (&$count): void {
                foreach ($documents as $document) {
                    ScanStoredMedia::dispatch('compliance_document', $document->public_id);
                    $count++;
                }
            });
        foreach (['workforce_profile_media' => 'workforce_image', 'vehicle_media' => 'vehicle_image'] as $table => $type) {
            DB::table($table)->whereIn('scanner_status', ['pending', 'unavailable'])->orderBy('id')->chunkById(100, function ($mediaRows) use (&$count, $type): void {
                foreach ($mediaRows as $media) {
                    ScanStoredMedia::dispatch($type, $media->public_id);
                    $count++;
                }
            });
        }

        $this->info("Dispatched {$count} pending private media scans.");

        return self::SUCCESS;
    }
}
