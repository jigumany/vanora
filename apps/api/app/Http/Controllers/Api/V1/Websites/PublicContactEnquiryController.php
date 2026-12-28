<?php

namespace App\Http\Controllers\Api\V1\Websites;

use App\Domains\Websites\ResolvePublicWebsiteHost;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class PublicContactEnquiryController
{
    public function store(Request $request, string $hostname, ResolvePublicWebsiteHost $hosts): JsonResponse
    {
        $domain = $hosts->handle($hostname);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'email' => ['nullable', 'required_without:phone', 'email', 'max:254'],
            'phone' => ['nullable', 'required_without:email', 'string', 'max:40'],
            'subject' => ['required', 'string', 'max:160'],
            'message' => ['required', 'string', 'min:10', 'max:5000'],
        ]);

        $id = DB::transaction(function () use ($data, $domain): string {
            $publicId = (string) Str::ulid();
            DB::table('public_contact_enquiries')->insert([
                'public_id' => $publicId,
                'organisation_id' => $domain->organisation_id,
                'name' => trim($data['name']),
                'email' => isset($data['email']) ? mb_strtolower(trim($data['email'])) : null,
                'phone' => isset($data['phone']) ? trim($data['phone']) : null,
                'subject' => trim($data['subject']),
                'message' => trim($data['message']),
                'created_at' => now(),
            ]);
            DB::table('outbox_events')->insert([
                'id' => (string) Str::ulid(),
                'event_type' => 'website.contact-enquiry.created.v1',
                'aggregate_type' => 'public_contact_enquiry',
                'aggregate_id' => $publicId,
                'organisation_id' => $domain->organisation_id,
                'payload_version' => 1,
                'payload' => json_encode(['enquiry_id' => $publicId], JSON_THROW_ON_ERROR),
                'status' => 'pending',
                'available_at' => now(),
                'attempts' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return $publicId;
        });

        return response()->json(['data' => ['id' => $id, 'status' => 'received']], 201)
            ->header('Cache-Control', 'no-store');
    }
}
