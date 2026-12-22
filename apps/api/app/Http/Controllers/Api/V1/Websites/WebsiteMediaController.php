<?php

namespace App\Http\Controllers\Api\V1\Websites;

use App\Domains\AccessControl\OperationalPermissions;
use App\Domains\AccessControl\TenantContext;
use App\Domains\Audit\RecordAuditEvent;
use App\Domains\Security\Jobs\ScanStoredMedia;
use App\Domains\Websites\ResolvePublicWebsiteHost;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class WebsiteMediaController
{
    public function index(Request $request, OperationalPermissions $permissions, string $organisation): JsonResponse
    {
        $context = $this->context($request);
        abort_unless($permissions->organisation($context->user, $context, 'organisation.website.view'), 403);
        $media = DB::table('organisation_website_media')->where('organisation_id', $context->organisation->getKey())->orderByDesc('created_at')
            ->get(['public_id as id', 'kind', 'title', 'alt_text', 'mime_type', 'width_px', 'height_px', 'size_bytes', 'status', 'scanner_status', 'created_at']);

        return response()->json(['data' => $media]);
    }

    public function preview(Request $request, OperationalPermissions $permissions, string $organisation, string $media): mixed
    {
        $context = $this->context($request);
        abort_unless($permissions->organisation($context->user, $context, 'organisation.website.view'), 403);
        $row = DB::table('organisation_website_media')->where('organisation_id', $context->organisation->getKey())
            ->where('public_id', $media)->first() ?? abort(404);
        abort_unless($row->scanner_status === 'clean' && $row->mime_type === 'image/webp', 404);
        abort_unless(Storage::disk('website')->exists($row->storage_key), 404);

        return response(Storage::disk('website')->get($row->storage_key), 200, [
            'Content-Type' => 'image/webp', 'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff', 'Content-Security-Policy' => "default-src 'none'; sandbox",
        ]);
    }

    public function upload(Request $request, OperationalPermissions $permissions, RecordAuditEvent $audit, string $organisation): JsonResponse
    {
        $context = $this->context($request);
        abort_unless($permissions->organisation($context->user, $context, 'organisation.website.update'), 403);
        if (app()->environment('production') && ! config('websites.production_media_enabled')) {
            throw ValidationException::withMessages(['image' => 'Website media uploads are disabled until the production scanner is enabled.']);
        }
        $data = $request->validate([
            'kind' => ['required', 'in:hero,service,fleet,logo'], 'title' => ['required', 'string', 'max:160'],
            'alt_text' => ['required', 'string', 'max:250'], 'image' => ['required', 'file', 'max:10240'],
        ]);
        $file = $data['image'];
        $bytes = file_get_contents($file->getPathname());
        if (! is_string($bytes)) {
            throw ValidationException::withMessages(['image' => 'The uploaded image could not be read.']);
        }
        $size = @getimagesizefromstring($bytes);
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->buffer($bytes);
        if (! is_array($size) || ! in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)
            || ! in_array($size['mime'], ['image/jpeg', 'image/png', 'image/webp'], true) || $size[0] < 32 || $size[1] < 32
            || $size[0] > 8000 || $size[1] > 8000 || $size[0] * $size[1] > 40_000_000) {
            throw ValidationException::withMessages(['image' => 'Use a valid JPEG, PNG or WebP image no larger than 40 megapixels.']);
        }
        $width = (int) $size[0];
        $height = (int) $size[1];
        $id = (string) Str::ulid();
        $key = 'quarantine/'.$context->organisation->public_id.'/'.$id.'.upload';
        if (! Storage::disk('website')->put($key, $bytes)) {
            throw ValidationException::withMessages(['image' => 'The website image could not be stored.']);
        }
        DB::table('organisation_website_media')->insert([
            'public_id' => $id, 'organisation_id' => $context->organisation->getKey(), 'kind' => $data['kind'], 'title' => $data['title'],
            'alt_text' => $data['alt_text'], 'storage_key' => $key, 'mime_type' => $mime, 'width_px' => $width,
            'height_px' => $height, 'size_bytes' => strlen($bytes), 'status' => 'quarantined', 'uploaded_by_user_id' => $context->user->getKey(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        ScanStoredMedia::dispatch('website_media', $id)->afterCommit();
        $audit->handle($context->organisation->getKey(), $context->user->getKey(), 'organisation.website-media.uploaded', 'website_media', $id, null,
            ['kind' => $data['kind'], 'mime_type' => $mime, 'status' => 'quarantined'], $request->attributes->get('request_id'));

        return response()->json(['data' => ['id' => $id, 'kind' => $data['kind'], 'title' => $data['title'], 'alt_text' => $data['alt_text'], 'status' => 'quarantined']], 201);
    }

    public function approve(Request $request, OperationalPermissions $permissions, RecordAuditEvent $audit, string $organisation, string $media): JsonResponse
    {
        $context = $this->context($request);
        abort_unless($permissions->organisation($context->user, $context, 'organisation.website.update'), 403);
        $row = DB::table('organisation_website_media')->where('organisation_id', $context->organisation->getKey())->where('public_id', $media)->first() ?? abort(404);
        abort_unless(Storage::disk('website')->exists($row->storage_key), 404);
        abort_unless($row->scanner_status === 'clean', 409, 'The image cannot be approved until malware scanning reports it clean.');
        DB::table('organisation_website_media')->where('id', $row->id)->update(['status' => 'approved', 'updated_at' => now()]);
        $this->clearPublicCache($context->organisation->getKey());
        $audit->handle($context->organisation->getKey(), $context->user->getKey(), 'organisation.website-media.approved', 'website_media', $media,
            ['status' => $row->status], ['status' => 'approved'], $request->attributes->get('request_id'));

        return response()->json(['data' => ['id' => $media, 'status' => 'approved']]);
    }

    public function delete(Request $request, OperationalPermissions $permissions, RecordAuditEvent $audit, string $organisation, string $media): Response
    {
        $context = $this->context($request);
        abort_unless($permissions->organisation($context->user, $context, 'organisation.website.update'), 403);
        $row = DB::table('organisation_website_media')->where('organisation_id', $context->organisation->getKey())->where('public_id', $media)->first() ?? abort(404);
        $replacement = DB::table('organisation_website_media')->where('organisation_id', $context->organisation->getKey())
            ->where('public_id', '<>', $media)->where('kind', $row->kind)->where('status', 'approved');
        if (in_array($row->kind, ['service', 'fleet'], true)) {
            $replacement->where('title', $row->title);
        }
        $replacementExists = $replacement->exists();
        $siteIsPublished = DB::table('organisation_website_settings')->where('organisation_id', $context->organisation->getKey())->where('status', 'published')->exists();
        abort_if($siteIsPublished && $row->status === 'approved' && ! $replacementExists,
            409, 'This approved image is still used by the published website. Upload and approve a replacement with the same title first.');
        DB::table('organisation_website_media')->where('id', $row->id)->delete();
        Storage::disk('website')->delete($row->storage_key);
        $this->clearPublicCache($context->organisation->getKey());
        $audit->handle($context->organisation->getKey(), $context->user->getKey(), 'organisation.website-media.deleted', 'website_media', $media,
            ['kind' => $row->kind, 'status' => $row->status], null, $request->attributes->get('request_id'));

        return response()->noContent();
    }

    public function publicImage(string $hostname, string $media, ResolvePublicWebsiteHost $hosts): mixed
    {
        $domain = $hosts->handle($hostname);
        $row = DB::table('organisation_website_media')->where('organisation_id', $domain->organisation_id)->where('public_id', $media)
            ->where('status', 'approved')->where('scanner_status', 'clean')->first() ?? abort(404);
        abort_unless(Storage::disk('website')->exists($row->storage_key), 404);

        return response(Storage::disk('website')->get($row->storage_key), 200, [
            'Content-Type' => 'image/webp', 'Content-Length' => (string) $row->size_bytes, 'Cache-Control' => 'public, max-age=3600',
            'X-Content-Type-Options' => 'nosniff', 'Content-Security-Policy' => "default-src 'none'; sandbox", 'Cross-Origin-Resource-Policy' => 'cross-origin',
        ]);
    }

    private function context(Request $request): TenantContext
    {
        return $request->attributes->get(TenantContext::class);
    }

    private function clearPublicCache(int $organisationId): void
    {
        DB::table('organisation_website_domains')->where('organisation_id', $organisationId)->pluck('hostname')
            ->each(fn (string $hostname) => Cache::forget('public-website:'.$hostname));
    }
}
