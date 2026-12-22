<?php

namespace App\Domains\Websites\Actions;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ValidateProductionWebsitePublication
{
    /** @param array<string, mixed> $settings */
    public function handle(int $organisationId, array $settings): void
    {
        $organisation = DB::table('organisations')->where('id', $organisationId)->first();
        if ($organisation === null || $organisation->status !== 'active' || $organisation->verification_status !== 'approved') {
            throw ValidationException::withMessages(['status' => 'Only an active, approved transport organisation can publish its website.']);
        }
        $hasVerifiedDomain = DB::table('organisation_website_domains')->where('organisation_id', $organisationId)
            ->where('is_active', true)->whereNotNull('verified_at')->exists();
        if (! $hasVerifiedDomain && trim((string) config('websites.platform_domain')) === '') {
            throw ValidationException::withMessages(['status' => 'Verify a custom domain or configure the platform fallback domain before publication.']);
        }
        $contactEmail = $settings['contact_email'] ?? $organisation->contact_email;
        $contactPhone = $settings['contact_phone'] ?? $organisation->contact_phone;
        if ((! is_string($contactEmail) || trim($contactEmail) === '') && (! is_string($contactPhone) || trim($contactPhone) === '')) {
            throw ValidationException::withMessages(['status' => 'Add a public business email address or telephone number before publication.']);
        }
        foreach (['privacy_content' => 'privacy information', 'terms_content' => 'terms and conditions', 'cancellation_content' => 'cancellation information'] as $field => $label) {
            if (! is_string($settings[$field] ?? null) || trim((string) $settings[$field]) === '') {
                throw ValidationException::withMessages(['status' => "Add the approved {$label} before publication."]);
            }
        }
        $approvedUnscannedMedia = DB::table('organisation_website_media')->where('organisation_id', $organisationId)
            ->where('status', 'approved')->where('scanner_status', '!=', 'clean')->exists();
        if ($approvedUnscannedMedia) {
            throw ValidationException::withMessages(['status' => 'Every approved website image must pass malware scanning before publication.']);
        }
    }
}
