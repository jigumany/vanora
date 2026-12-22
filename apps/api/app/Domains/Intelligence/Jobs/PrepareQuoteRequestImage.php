<?php

namespace App\Domains\Intelligence\Jobs;

use App\Models\QuoteRequestImage;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;
use Throwable;

final class PrepareQuoteRequestImage implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 3;

    public int $timeout = 60;

    public function __construct(public readonly string $imagePublicId) {}

    public function uniqueId(): string
    {
        return $this->imagePublicId;
    }

    public function handle(): void
    {
        $image = QuoteRequestImage::query()->where('public_id', $this->imagePublicId)->first();
        if ($image === null || $image->original_storage_key === null || $image->processing_status === 'ready' || $image->security_status !== 'scanner_approved') {
            return;
        }
        $image->forceFill(['processing_status' => 'preparing'])->save();
        $disk = Storage::disk($image->disk);
        $bytes = $disk->get($image->original_storage_key);
        $source = @imagecreatefromstring($bytes);
        if ($source === false) {
            $image->forceFill(['processing_status' => 'rejected', 'security_status' => 'rejected', 'rejection_reason' => 'invalid_image'])->save();
            $disk->delete($image->original_storage_key);

            return;
        }

        $source = $this->orient($source, $disk->path($image->original_storage_key));
        $analysis = $this->resize($source, (int) config('intelligence.analysis_max_dimension_px'));
        $prepared = $this->encodeJpeg($analysis, 84);
        $thumbnail = $this->resize($analysis, (int) config('intelligence.thumbnail_max_dimension_px'));
        $thumbnailBytes = $this->encodeJpeg($thumbnail, 78);
        imagedestroy($source);
        imagedestroy($analysis);
        imagedestroy($thumbnail);

        $preparedKey = 'prepared/'.$image->provider_organisation_id.'/'.$image->quote_request_id.'/'.$image->public_id.'.jpg';
        $thumbnailKey = 'thumbnails/'.$image->provider_organisation_id.'/'.$image->quote_request_id.'/'.$image->public_id.'.jpg';
        try {
            $disk->put($preparedKey, $prepared);
            $disk->put($thumbnailKey, $thumbnailBytes);
        } catch (Throwable $exception) {
            $disk->delete([$preparedKey, $thumbnailKey]);
            throw $exception;
        }
        $preparedSize = getimagesizefromstring($prepared);
        $image->forceFill([
            'prepared_storage_key' => $preparedKey, 'thumbnail_storage_key' => $thumbnailKey,
            'width_px' => is_array($preparedSize) ? (int) $preparedSize[0] : $image->width_px,
            'height_px' => is_array($preparedSize) ? (int) $preparedSize[1] : $image->height_px,
            'processing_status' => 'ready',
            'security_status' => 'scanner_approved',
            'rejection_reason' => null,
        ])->save();
    }

    public function failed(?Throwable $exception): void
    {
        QuoteRequestImage::query()->where('public_id', $this->imagePublicId)->update([
            'processing_status' => 'failed', 'rejection_reason' => 'image_preparation_failed',
        ]);
    }

    private function orient(\GdImage $image, string $path): \GdImage
    {
        if (! function_exists('exif_read_data')) {
            return $image;
        }
        $exif = @exif_read_data($path);
        $orientation = is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1;
        if (in_array($orientation, [2, 4, 5, 7], true)) {
            imageflip($image, in_array($orientation, [2, 5], true) ? IMG_FLIP_HORIZONTAL : IMG_FLIP_VERTICAL);
        }
        if (in_array($orientation, [3, 4], true)) {
            return imagerotate($image, 180, 0);
        }
        if (in_array($orientation, [5, 6], true)) {
            return imagerotate($image, -90, 0);
        }
        if ($orientation === 7 || $orientation === 8) {
            return imagerotate($image, 90, 0);
        }

        return $image;
    }

    private function resize(\GdImage $source, int $maximumSide): \GdImage
    {
        $width = imagesx($source);
        $height = imagesy($source);
        $scale = min(1, $maximumSide / max($width, $height));
        $targetWidth = max(1, (int) round($width * $scale));
        $targetHeight = max(1, (int) round($height * $scale));
        $target = imagecreatetruecolor($targetWidth, $targetHeight);
        $white = imagecolorallocate($target, 255, 255, 255);
        imagefill($target, 0, 0, $white);
        imagecopyresampled($target, $source, 0, 0, 0, 0, $targetWidth, $targetHeight, $width, $height);

        return $target;
    }

    private function encodeJpeg(\GdImage $image, int $quality): string
    {
        ob_start();
        imagejpeg($image, null, $quality);
        $bytes = ob_get_clean();
        if (! is_string($bytes) || $bytes === '') {
            throw new \RuntimeException('The image derivative could not be encoded.');
        }

        return $bytes;
    }
}
