<?php

namespace App\Domains\Security\Jobs;

use App\Domains\Audit\RecordAuditEvent;
use App\Domains\Intelligence\Jobs\PrepareQuoteRequestImage;
use App\Domains\Security\MalwareScanner;
use App\Models\QuoteRequestImage;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

final class ScanStoredMedia implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 5;

    public int $timeout = 90;

    public function __construct(public readonly string $type, public readonly string $publicId)
    {
        $this->onQueue((string) config('malware.queue'));
    }

    public function uniqueId(): string
    {
        return $this->type.':'.$this->publicId;
    }

    /** @return array<int, WithoutOverlapping> */
    public function middleware(): array
    {
        return [(new WithoutOverlapping($this->uniqueId()))->expireAfter(120)];
    }

    public function handle(MalwareScanner $scanner): void
    {
        match ($this->type) {
            'quote_image' => $this->scanQuoteImage($scanner),
            'website_media' => $this->scanWebsiteMedia($scanner),
            'compliance_document' => $this->scanComplianceDocument($scanner),
            'workforce_image' => $this->scanProfileImage($scanner, 'workforce_profile_media'),
            'vehicle_image' => $this->scanProfileImage($scanner, 'vehicle_media'),
            default => throw new \InvalidArgumentException('Unsupported private media type.'),
        };
    }

    public function failed(?Throwable $exception): void
    {
        if ($this->type === 'quote_image') {
            QuoteRequestImage::query()->where('public_id', $this->publicId)->where('security_status', 'quarantined')->update(['rejection_reason' => 'scanner_unavailable']);
        } elseif ($this->type === 'website_media') {
            DB::table('organisation_website_media')->where('public_id', $this->publicId)->where('scanner_status', 'pending')->update(['scanner_status' => 'unavailable', 'updated_at' => now()]);
        } elseif ($this->type === 'compliance_document') {
            DB::table('compliance_documents')->where('public_id', $this->publicId)->where('scanner_status', 'pending')->update(['scanner_status' => 'unavailable', 'updated_at' => now()]);
        } elseif (in_array($this->type, ['workforce_image', 'vehicle_image'], true)) {
            DB::table($this->type === 'workforce_image' ? 'workforce_profile_media' : 'vehicle_media')
                ->where('public_id', $this->publicId)->where('scanner_status', 'pending')->update(['scanner_status' => 'unavailable', 'updated_at' => now()]);
        }
        $organisationId = match ($this->type) {
            'quote_image' => QuoteRequestImage::query()->where('public_id', $this->publicId)->value('provider_organisation_id'),
            'website_media' => DB::table('organisation_website_media')->where('public_id', $this->publicId)->value('organisation_id'),
            'compliance_document' => DB::table('compliance_documents')->where('public_id', $this->publicId)->value('organisation_id'),
            'workforce_image' => DB::table('workforce_profile_media')->where('public_id', $this->publicId)->value('organisation_id'),
            'vehicle_image' => DB::table('vehicle_media')->where('public_id', $this->publicId)->value('organisation_id'),
            default => null,
        };
        if (is_int($organisationId)) {
            app(RecordAuditEvent::class)->handle($organisationId, null, 'media.scan.unavailable', $this->type, $this->publicId,
                null, ['result' => 'unavailable'], null);
        }
    }

    private function scanQuoteImage(MalwareScanner $scanner): void
    {
        $image = QuoteRequestImage::query()->where('public_id', $this->publicId)->first();
        if ($image === null || $image->security_status === 'scanner_approved' || $image->security_status === 'rejected' || $image->original_storage_key === null) {
            return;
        }
        $disk = Storage::disk($image->disk);
        $clean = $scanner->clean($disk->get($image->original_storage_key));
        if (! $clean) {
            $disk->delete($image->original_storage_key);
            $image->forceFill(['security_status' => 'rejected', 'processing_status' => 'rejected', 'rejection_reason' => 'malware_detected', 'original_storage_key' => null])->save();
            $this->recordScan($image->provider_organisation_id, 'rejected');

            return;
        }
        $image->forceFill(['security_status' => 'scanner_approved', 'rejection_reason' => null])->save();
        $this->recordScan($image->provider_organisation_id, 'clean');
        PrepareQuoteRequestImage::dispatch($image->public_id)->onQueue((string) config('intelligence.analysis_queue'));
    }

    private function scanWebsiteMedia(MalwareScanner $scanner): void
    {
        $media = DB::table('organisation_website_media')->where('public_id', $this->publicId)->first();
        if ($media === null || $media->scanner_status === 'clean' || $media->scanner_status === 'infected') {
            return;
        }
        $disk = Storage::disk('website');
        $sourceBytes = $disk->get($media->storage_key);
        $clean = $scanner->clean($sourceBytes);
        if (! $clean) {
            $disk->delete($media->storage_key);
            DB::table('organisation_website_media')->where('id', $media->id)->update(['scanner_status' => 'infected', 'status' => 'rejected', 'updated_at' => now()]);
            $this->recordScan((int) $media->organisation_id, 'rejected');

            return;
        }
        $source = @imagecreatefromstring($sourceBytes);
        if ($source === false) {
            $disk->delete($media->storage_key);
            DB::table('organisation_website_media')->where('id', $media->id)->update(['scanner_status' => 'rejected', 'status' => 'rejected', 'updated_at' => now()]);
            $this->recordScan((int) $media->organisation_id, 'rejected');

            return;
        }
        $scale = min(1, 1800 / max(imagesx($source), imagesy($source)));
        $width = max(1, (int) round(imagesx($source) * $scale));
        $height = max(1, (int) round(imagesy($source) * $scale));
        $derivative = imagecreatetruecolor($width, $height);
        imagealphablending($derivative, false);
        imagesavealpha($derivative, true);
        imagecopyresampled($derivative, $source, 0, 0, 0, 0, $width, $height, imagesx($source), imagesy($source));
        ob_start();
        $encoded = imagewebp($derivative, null, 82);
        $webp = ob_get_clean();
        imagedestroy($source);
        imagedestroy($derivative);
        if (! $encoded || ! is_string($webp) || $webp === '') {
            throw new \RuntimeException('The scanned website image derivative could not be encoded.');
        }
        $preparedKey = preg_replace('/\.upload$/', '.webp', $media->storage_key);
        if (! is_string($preparedKey) || ! $disk->put($preparedKey, $webp)) {
            throw new \RuntimeException('The scanned website image derivative could not be stored.');
        }
        $disk->delete($media->storage_key);
        DB::table('organisation_website_media')->where('id', $media->id)->update([
            'storage_key' => $preparedKey, 'mime_type' => 'image/webp', 'width_px' => $width, 'height_px' => $height,
            'size_bytes' => strlen($webp), 'scanner_status' => 'clean', 'updated_at' => now(),
        ]);
        $this->recordScan((int) $media->organisation_id, 'clean');
    }

    private function scanComplianceDocument(MalwareScanner $scanner): void
    {
        $document = DB::table('compliance_documents')->where('public_id', $this->publicId)->first();
        if ($document === null || $document->scanner_status === 'clean' || $document->scanner_status === 'infected') {
            return;
        }
        $disk = Storage::disk('compliance');
        $clean = $scanner->clean($disk->get($document->storage_key));
        if (! $clean) {
            $disk->delete($document->storage_key);
            DB::table('compliance_documents')->where('id', $document->id)->update(['scanner_status' => 'infected', 'updated_at' => now()]);
            $this->recordScan((int) $document->organisation_id, 'rejected');

            return;
        }
        DB::table('compliance_documents')->where('id', $document->id)->update(['scanner_status' => 'clean', 'updated_at' => now()]);
        $this->recordScan((int) $document->organisation_id, 'clean');
    }

    private function scanProfileImage(MalwareScanner $scanner, string $table): void
    {
        $media = DB::table($table)->where('public_id', $this->publicId)->first();
        if ($media === null || $media->scanner_status === 'clean' || $media->scanner_status === 'infected') {
            return;
        }
        $disk = Storage::disk($media->disk);
        $bytes = $disk->get($media->storage_key);
        if (! $scanner->clean($bytes)) {
            $disk->delete($media->storage_key);
            DB::table($table)->where('id', $media->id)->update(['scanner_status' => 'infected', 'updated_at' => now()]);
            $this->recordScan((int) $media->organisation_id, 'rejected');

            return;
        }
        $source = @imagecreatefromstring($bytes);
        if ($source === false) {
            $disk->delete($media->storage_key);
            DB::table($table)->where('id', $media->id)->update(['scanner_status' => 'rejected', 'updated_at' => now()]);
            $this->recordScan((int) $media->organisation_id, 'rejected');

            return;
        }
        $width = imagesx($source);
        $height = imagesy($source);
        $scale = min(1, 1200 / max($width, $height));
        $targetWidth = max(1, (int) round($width * $scale));
        $targetHeight = max(1, (int) round($height * $scale));
        $derivative = imagecreatetruecolor($targetWidth, $targetHeight);
        imagealphablending($derivative, false);
        imagesavealpha($derivative, true);
        imagecopyresampled($derivative, $source, 0, 0, 0, 0, $targetWidth, $targetHeight, $width, $height);
        ob_start();
        $encoded = imagewebp($derivative, null, 82);
        $webp = ob_get_clean();
        imagedestroy($source);
        imagedestroy($derivative);
        if (! $encoded || ! is_string($webp) || $webp === '') {
            throw new \RuntimeException('The scanned profile image derivative could not be encoded.');
        }
        $preparedKey = 'clean/'.$media->organisation_id.'/'.$media->public_id.'.webp';
        if (! $disk->put($preparedKey, $webp, ['visibility' => 'private'])) {
            throw new \RuntimeException('The scanned profile image derivative could not be stored.');
        }
        $disk->delete($media->storage_key);
        DB::table($table)->where('id', $media->id)->update([
            'storage_key' => $preparedKey, 'mime_type' => 'image/webp', 'width_px' => $targetWidth,
            'height_px' => $targetHeight, 'size_bytes' => strlen($webp), 'scanner_status' => 'clean', 'updated_at' => now(),
        ]);
        $this->recordScan((int) $media->organisation_id, 'clean');
    }

    private function recordScan(int $organisationId, string $result): void
    {
        app(RecordAuditEvent::class)->handle($organisationId, null, 'media.scan.completed', $this->type, $this->publicId,
            null, ['result' => $result], null);
    }
}
