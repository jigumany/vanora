<?php

namespace App\Domains\Intelligence\Actions;

use App\Domains\Intelligence\Jobs\PrepareQuoteRequestImage;
use App\Models\QuoteRequest;
use App\Models\QuoteRequestImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

final class StoreQuoteImage
{
    public function handle(QuoteRequest $quote, UploadedFile $file, ?int $userId): QuoteRequestImage
    {
        $maximumBytes = (int) config('intelligence.max_image_bytes');
        if (! $file->isValid() || $file->getSize() > $maximumBytes) {
            throw ValidationException::withMessages(['image' => 'The photograph exceeds the allowed file size or could not be uploaded.']);
        }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($file->getPathname());
        $allowedTypes = ['image/jpeg' => IMAGETYPE_JPEG, 'image/png' => IMAGETYPE_PNG, 'image/webp' => IMAGETYPE_WEBP];
        $info = @getimagesize($file->getPathname());
        if (! is_string($mime) || ! isset($allowedTypes[$mime]) || ! is_array($info) || $info[2] !== $allowedTypes[$mime]) {
            throw ValidationException::withMessages(['image' => 'Upload a valid JPEG, PNG or WebP photograph.']);
        }
        $width = (int) $info[0];
        $height = (int) $info[1];
        if ($width < 1 || $height < 1 || $width > config('intelligence.max_image_side_px') || $height > config('intelligence.max_image_side_px')
            || $width * $height > config('intelligence.max_image_pixels')) {
            throw ValidationException::withMessages(['image' => 'The image dimensions exceed the supported limit.']);
        }
        $hash = hash_file('sha256', $file->getPathname());
        if (! is_string($hash)) {
            throw ValidationException::withMessages(['image' => 'The photograph could not be read.']);
        }

        return DB::transaction(function () use ($quote, $file, $userId, $mime, $width, $height, $hash, $maximumBytes): QuoteRequestImage {
            $lockedQuote = QuoteRequest::query()->whereKey($quote->getKey())
                ->where('provider_organisation_id', $quote->provider_organisation_id)->lockForUpdate()->firstOrFail();
            $existing = QuoteRequestImage::query()->where('quote_request_id', $lockedQuote->getKey())
                ->where('content_sha256', $hash)->first();
            if ($existing !== null) {
                return $existing;
            }
            $count = QuoteRequestImage::query()->where('quote_request_id', $lockedQuote->getKey())->count();
            if ($count >= (int) config('intelligence.max_images_per_quote')) {
                throw ValidationException::withMessages(['image' => 'This quotation already has the maximum number of photographs.']);
            }

            $disk = 'intelligence';
            $key = 'quarantine/'.$lockedQuote->provider_organisation_id.'/'.$lockedQuote->public_id.'/'.Str::ulid().'.upload';
            $contents = file_get_contents($file->getPathname());
            if (! is_string($contents) || ! Storage::disk($disk)->put($key, $contents)) {
                throw ValidationException::withMessages(['image' => 'The photograph could not be stored securely.']);
            }
            try {
                $lockedQuote->inventoryAnalyses()->whereIn('status', ['pending', 'preparing_images', 'queued', 'processing'])
                    ->update(['status' => 'cancelled', 'completed_at' => now(), 'error_classification' => 'image_set_changed']);
                $clientName = basename(str_replace('\\', '/', (string) $file->getClientOriginalName()));
                $clientName = mb_substr(preg_replace('/[^\pL\pN ._()-]/u', '', $clientName) ?? '', 0, 180);
                $image = QuoteRequestImage::query()->create([
                    'provider_organisation_id' => $lockedQuote->provider_organisation_id,
                    'quote_request_id' => $lockedQuote->getKey(), 'uploaded_by_user_id' => $userId,
                    'disk' => $disk, 'original_storage_key' => $key,
                    'original_filename' => $clientName === '' ? null : $clientName,
                    'mime_type' => $mime, 'file_size_bytes' => min((int) $file->getSize(), $maximumBytes),
                    'width_px' => $width, 'height_px' => $height, 'content_sha256' => $hash,
                    'processing_status' => 'pending', 'security_status' => 'quarantined',
                    'original_retention_expires_at' => now()->addDays((int) config('intelligence.original_retention_days')),
                    'prepared_retention_expires_at' => now()->addDays((int) config('intelligence.prepared_retention_days')),
                ]);
                PrepareQuoteRequestImage::dispatch($image->public_id)->onQueue((string) config('intelligence.analysis_queue'))->afterCommit();
            } catch (Throwable $exception) {
                Storage::disk($disk)->delete($key);
                throw $exception;
            }

            return $image;
        });
    }
}
