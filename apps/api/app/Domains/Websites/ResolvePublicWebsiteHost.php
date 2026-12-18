<?php

namespace App\Domains\Websites;

use Illuminate\Support\Facades\DB;

final class ResolvePublicWebsiteHost
{
    public function handle(string $hostname): object
    {
        abort_if(app()->environment('production') && ! config('websites.production_publication_enabled'), 404);
        $hostname = strtolower(rtrim(trim($hostname), '.'));
        $hostname = preg_replace('/:\\d+$/', '', $hostname) ?? '';
        if (function_exists('idn_to_ascii') && $hostname !== '') {
            $ascii = idn_to_ascii($hostname, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46);
            $hostname = is_string($ascii) ? $ascii : '';
        }
        abort_if($hostname === '' || str_contains($hostname, '/') || str_contains($hostname, '\\'), 404);
        abort_if(filter_var($hostname, FILTER_VALIDATE_IP) !== false, 404);

        $preview = config('websites.preview_hosts', []);
        if (! app()->environment('production') && is_array($preview) && isset($preview[$hostname])) {
            $organisation = DB::table('organisations')->where('public_id', $preview[$hostname])
                ->where('status', 'active')->where('verification_status', 'approved')->first(['id']);
            abort_if($organisation === null, 404);
            abort_unless(DB::table('organisation_website_settings')->where('organisation_id', $organisation->id)->where('status', 'published')->exists(), 404);

            return (object) ['organisation_id' => $organisation->id, 'hostname' => $hostname];
        }

        $domain = DB::table('organisation_website_domains')->where('hostname', $hostname)->where('is_active', true)
            ->whereNotNull('verified_at')->first(['organisation_id', 'hostname']);
        abort_if($domain === null, 404);
        abort_unless(DB::table('organisations')->where('id', $domain->organisation_id)->where('status', 'active')->where('verification_status', 'approved')->exists(), 404);
        abort_unless(DB::table('organisation_website_settings')->where('organisation_id', $domain->organisation_id)->where('status', 'published')->exists(), 404);

        return $domain;
    }
}
