<?php

namespace App\Http\Controllers\Api\V1\Workforce;

use App\Domains\AccessControl\TenantContext;
use App\Domains\Audit\RecordAuditEvent;
use App\Domains\Security\Jobs\ScanStoredMedia;
use App\Http\Controllers\Controller;
use App\Models\Vehicle;
use App\Models\WorkforceProfile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class OrganisationProfileMediaController extends Controller
{
    public function index(Request $request, string $organisation, string $resource, string $resourceType): JsonResponse
    {
        [$table, $model] = $this->resource($resourceType);
        $context = $request->attributes->get(TenantContext::class);
        $entry = $model::query()->where('organisation_id', $context->organisation->getKey())->where('public_id', $resource)->firstOrFail();
        Gate::authorize('view', [$entry, $context]);
        $records = DB::table($table)->where('organisation_id', $context->organisation->getKey())->where('resource_id', $entry->getKey())
            ->orderByDesc('created_at')->get();

        return response()->json(['data' => $records->map(fn (object $record): array => $this->present($record))])
            ->header('Cache-Control', 'private, no-store');
    }

    public function upload(Request $request, RecordAuditEvent $audit, string $organisation, string $resource, string $resourceType): JsonResponse
    {
        [$table, $model] = $this->resource($resourceType);
        $context = $request->attributes->get(TenantContext::class);
        $entry = $model::query()->where('organisation_id', $context->organisation->getKey())->where('public_id', $resource)->firstOrFail();
        Gate::authorize('update', [$entry, $context]);
        $file = $request->validate(['image' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240']])['image'];
        $info = @getimagesize($file->getRealPath());
        $width = is_array($info) ? (int) $info[0] : 0;
        $height = is_array($info) ? (int) $info[1] : 0;
        if (! is_array($info) || ! in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)
            || $width < 1 || $height < 1 || ($width * $height) > 20_000_000) {
            throw ValidationException::withMessages(['image' => 'Upload a valid image up to 20 megapixels.']);
        }
        $bytes = file_get_contents($file->getRealPath());
        if (! is_string($bytes) || $bytes === '') {
            throw ValidationException::withMessages(['image' => 'The uploaded image could not be read.']);
        }
        $hash = hash('sha256', $bytes);
        $existing = DB::table($table)->where('organisation_id', $context->organisation->getKey())
            ->where('resource_id', $entry->getKey())->where('content_sha256', $hash)->first();
        if ($existing !== null) {
            return response()->json(['data' => $this->present($existing)], $existing->scanner_status === 'pending' ? 202 : 200);
        }
        $disk = Storage::disk('private');
        $key = 'quarantine/'.$context->organisation->getKey().'/'.Str::ulid().'.upload';
        if (! $disk->put($key, $bytes, ['visibility' => 'private'])) {
            throw new \RuntimeException('The private image could not be stored.');
        }
        $id = (string) Str::ulid();
        $mediaId = DB::table($table)->insertGetId([
            'public_id' => $id, 'organisation_id' => $context->organisation->getKey(), 'resource_id' => $entry->getKey(),
            'disk' => 'private', 'storage_key' => $key, 'scanner_status' => 'pending',
            'mime_type' => $file->getMimeType() ?: 'application/octet-stream', 'size_bytes' => strlen($bytes),
            'width_px' => $width, 'height_px' => $height, 'content_sha256' => $hash, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $audit->handle($context->organisation->getKey(), $context->user->getKey(), 'media.profile_image.uploaded', $resourceType, $id,
            null, ['scanner_status' => 'pending', 'size_bytes' => strlen($bytes)], $request->attributes->get('request_id'));
        ScanStoredMedia::dispatch($resourceType.'_image', $id)->afterCommit();
        $record = DB::table($table)->where('id', $mediaId)->first();

        return response()->json(['data' => $this->present($record)], 202);
    }

    public function show(Request $request, string $organisation, string $resource, string $media, string $resourceType): mixed
    {
        [$table, $model] = $this->resource($resourceType);
        $context = $request->attributes->get(TenantContext::class);
        $entry = $model::query()->where('organisation_id', $context->organisation->getKey())->where('public_id', $resource)->firstOrFail();
        Gate::authorize('view', [$entry, $context]);
        $record = DB::table($table)->where('organisation_id', $context->organisation->getKey())
            ->where('resource_id', $entry->getKey())->where('public_id', $media)->firstOrFail();
        abort_unless($record->scanner_status === 'clean', 404);

        $response = response()->file(Storage::disk($record->disk)->path($record->storage_key));
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        return $response;
    }

    public function destroy(Request $request, RecordAuditEvent $audit, string $organisation, string $resource, string $media, string $resourceType): JsonResponse
    {
        [$table, $model] = $this->resource($resourceType);
        $context = $request->attributes->get(TenantContext::class);
        $entry = $model::query()->where('organisation_id', $context->organisation->getKey())->where('public_id', $resource)->firstOrFail();
        Gate::authorize('update', [$entry, $context]);
        $record = DB::table($table)->where('organisation_id', $context->organisation->getKey())
            ->where('resource_id', $entry->getKey())->where('public_id', $media)->firstOrFail();
        Storage::disk($record->disk)->delete($record->storage_key);
        DB::table($table)->where('id', $record->id)->delete();
        $audit->handle($context->organisation->getKey(), $context->user->getKey(), 'media.profile_image.deleted', $resourceType, $media,
            ['scanner_status' => $record->scanner_status], null, $request->attributes->get('request_id'));

        return response()->json(['data' => ['deleted' => true]]);
    }

    /** @return array{string, class-string<WorkforceProfile|Vehicle>} */
    private function resource(string $type): array
    {
        return match ($type) {
            'workforce' => ['workforce_profile_media', WorkforceProfile::class],
            'vehicle' => ['vehicle_media', Vehicle::class],
            default => abort(404),
        };
    }

    private function present(object $record): array
    {
        return ['id' => $record->public_id, 'scanner_status' => $record->scanner_status,
            'mime_type' => $record->mime_type, 'size_bytes' => $record->size_bytes,
            'width_px' => $record->width_px, 'height_px' => $record->height_px,
            'created_at' => $record->created_at];
    }
}
