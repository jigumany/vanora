<?php

namespace App\Http\Controllers\Api\V1\Intelligence;

use App\Domains\AccessControl\OperationalPermissions;
use App\Domains\AccessControl\TenantContext;
use App\Domains\Audit\RecordAuditEvent;
use App\Domains\Intelligence\Actions\ResolveQuoteRequestAccess;
use App\Domains\Intelligence\Actions\StoreQuoteImage;
use App\Http\Requests\Api\V1\Intelligence\UploadQuoteImageRequest;
use App\Models\QuoteRequest;
use App\Models\QuoteRequestImage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

final class QuoteImageController
{
    public function index(Request $request, ResolveQuoteRequestAccess $access, OperationalPermissions $permissions): JsonResponse
    {
        $quote = $access->handle($request, $permissions);
        $images = $quote->images()->orderBy('id')->get()->map(fn (QuoteRequestImage $image): array => $this->safeImage($image, $request));

        return response()->json(['data' => $images])->header('Cache-Control', 'no-store, private');
    }

    public function store(UploadQuoteImageRequest $request, ResolveQuoteRequestAccess $access, OperationalPermissions $permissions, StoreQuoteImage $store, RecordAuditEvent $audit): JsonResponse
    {
        $quote = $access->handle($request, $permissions, true);
        $context = $request->attributes->get(TenantContext::class);
        if ($context instanceof TenantContext) {
            abort_unless($permissions->organisation($context->user, $context, 'organisation.quote-requests.manage'), 403);
        }
        $this->assertInventoryWritable($quote);
        $data = $request->validated();
        $image = $store->handle($quote, $data['image'], $request->user()?->getKey());
        $status = $image->wasRecentlyCreated ? 201 : 200;
        if ($image->wasRecentlyCreated) {
            $audit->handle($quote->provider_organisation_id, $request->user()?->getKey(), 'quote_request.image.uploaded', 'quote_request', $quote->public_id,
                null, ['image_id' => $image->public_id, 'file_size_bytes' => $image->file_size_bytes, 'mime_type' => $image->mime_type], $request->attributes->get('request_id'));
        }

        return response()->json(['data' => $this->safeImage($image, $request)], $status)->header('Cache-Control', 'no-store, private');
    }

    public function preview(Request $request, ResolveQuoteRequestAccess $access, OperationalPermissions $permissions): mixed
    {
        $quote = $access->handle($request, $permissions);
        $imageId = (string) $request->route('image');
        $image = $quote->images()->where('public_id', $imageId)->firstOrFail();
        abort_unless($image->prepared_storage_key !== null && $image->processing_status === 'ready'
            && $image->security_status === 'scanner_approved', 409, 'The photograph preview is being securely prepared.');
        $stream = Storage::disk($image->disk)->readStream($image->prepared_storage_key);
        abort_unless(is_resource($stream), 404);

        return response()->stream(function () use ($stream): void {
            fpassthru($stream);
            fclose($stream);
        }, 200, ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'no-store, private', 'X-Content-Type-Options' => 'nosniff', 'Content-Disposition' => 'inline']);
    }

    public function destroy(Request $request, ResolveQuoteRequestAccess $access, OperationalPermissions $permissions, RecordAuditEvent $audit): JsonResponse
    {
        $quote = $access->handle($request, $permissions, true);
        $context = $request->attributes->get(TenantContext::class);
        if ($context instanceof TenantContext) {
            abort_unless($permissions->organisation($context->user, $context, 'organisation.quote-requests.manage'), 403);
        }
        $imageId = (string) $request->route('image');
        DB::transaction(function () use ($quote, $imageId, $audit, $request): void {
            $lockedQuote = $quote->newQuery()->whereKey($quote->getKey())->lockForUpdate()->firstOrFail();
            $image = $lockedQuote->images()->where('public_id', $imageId)->lockForUpdate()->firstOrFail();
            $keys = array_filter([$image->original_storage_key, $image->prepared_storage_key, $image->thumbnail_storage_key]);
            if ($keys !== []) {
                Storage::disk($image->disk)->delete($keys);
            }
            $lockedQuote->inventoryAnalyses()->whereIn('status', ['pending', 'preparing_images', 'queued', 'processing'])
                ->update(['status' => 'cancelled', 'completed_at' => now(), 'error_classification' => 'image_set_changed']);
            $image->delete();
            $lockedQuote->forceFill(['inventory_confirmed' => false])->save();
            $audit->handle($lockedQuote->provider_organisation_id, $request->user()?->getKey(), 'quote_request.image.deleted', 'quote_request', $lockedQuote->public_id,
                ['image_id' => $image->public_id], null, $request->attributes->get('request_id'));
        });

        return response()->json([], 204);
    }

    /** @return array<string, mixed> */
    private function safeImage(QuoteRequestImage $image, Request $request): array
    {
        return ['id' => $image->public_id, 'filename' => $image->original_filename, 'mime_type' => $image->mime_type,
            'file_size_bytes' => $image->file_size_bytes, 'width_px' => $image->width_px, 'height_px' => $image->height_px,
            'processing_status' => $image->processing_status, 'security_status' => $image->security_status,
            'preview_url' => $image->processing_status === 'ready' ? $request->url().'/'.$image->public_id.'/preview' : null,
            'created_at' => $image->created_at?->toIso8601String()];
    }

    private function assertInventoryWritable(QuoteRequest $quote): void
    {
        abort_if($quote->inventory_confirmed, 409, 'Confirmed inventory must be reopened through its supported review workflow.');
        abort_if(DB::table('quotations')->where('quote_request_id', $quote->getKey())->exists(), 409,
            'Inventory is locked after quotation generation. Create a new quotation request for further inventory changes.');
        abort_if(DB::table('bookings')->where('quote_request_id', $quote->getKey())->exists(), 409,
            'Inventory cannot be changed after booking creation.');
    }
}
