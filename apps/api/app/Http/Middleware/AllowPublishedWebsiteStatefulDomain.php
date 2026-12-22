<?php

namespace App\Http\Middleware;

use App\Domains\Websites\ResolvePublicWebsiteHost;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

final class AllowPublishedWebsiteStatefulDomain
{
    public function handle(Request $request, Closure $next): Response
    {
        if (app()->environment('production') && ! config('websites.production_publication_enabled')) {
            return $next($request);
        }
        $origin = $request->headers->get('Origin');
        if (! is_string($origin) || $origin === '') {
            return $next($request);
        }
        $parts = parse_url($origin);
        if (! is_array($parts) || ! in_array($parts['scheme'] ?? '', ['http', 'https'], true) || ! isset($parts['host'])
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['path']) || isset($parts['query']) || isset($parts['fragment'])) {
            return $next($request);
        }
        $host = strtolower(rtrim((string) $parts['host'], '.'));
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return $next($request);
        }
        try {
            $published = DB::table('organisation_website_domains')->join('organisations', 'organisations.id', '=', 'organisation_website_domains.organisation_id')
                ->join('organisation_website_settings', 'organisation_website_settings.organisation_id', '=', 'organisations.id')
                ->where('organisation_website_domains.hostname', $host)->where('organisation_website_domains.is_active', true)
                ->whereNotNull('organisation_website_domains.verified_at')->where('organisation_website_settings.status', 'published')
                ->where('organisations.status', 'active')->where('organisations.verification_status', 'approved')->exists();
            $published = $published || app(ResolvePublicWebsiteHost::class)->platformSubdomain($host) !== null;
        } catch (\Throwable) {
            return $next($request);
        }
        $previousStateful = config('sanctum.stateful', []);
        $previousOrigins = config('cors.allowed_origins', []);
        if ($published) {
            $stateful = $previousStateful;
            if (! is_array($stateful)) {
                $stateful = explode(',', (string) $stateful);
            }
            $stateful = array_filter(array_map('trim', [...$stateful, $host]));
            config(['sanctum.stateful' => array_values(array_unique($stateful))]);
            $origins = $previousOrigins;
            if (! is_array($origins)) {
                $origins = explode(',', (string) $origins);
            }
            config(['cors.allowed_origins' => array_values(array_unique([...$origins, $origin]))]);
        }
        try {
            return $next($request);
        } finally {
            if ($published) {
                config(['sanctum.stateful' => $previousStateful]);
                config(['cors.allowed_origins' => $previousOrigins]);
            }
        }
    }
}
