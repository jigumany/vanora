<?php

namespace App\Domains\Websites;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

final class InvalidateWebsiteCache
{
    public function handle(int $organisationId): void
    {
        DB::table('organisation_website_domains')->where('organisation_id', $organisationId)->pluck('hostname')
            ->each(fn (string $hostname) => Cache::forget('public-website:'.$hostname));
    }
}
