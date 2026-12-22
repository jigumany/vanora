<?php

namespace App\Console\Commands;

use App\Domains\Security\MalwareScanner;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Throwable;

final class CheckReadiness extends Command
{
    protected $signature = 'vanora:check-readiness';

    protected $description = 'Check readiness of the database, Redis and malware scanner';

    public function handle(MalwareScanner $scanner): int
    {
        $checks = [];
        try {
            DB::select('select 1');
            $checks['database'] = true;
        } catch (Throwable) {
            $checks['database'] = false;
        }
        try {
            Redis::connection()->ping();
            $checks['redis'] = true;
        } catch (Throwable) {
            $checks['redis'] = false;
        }
        try {
            $checks['malware_scanner'] = $scanner->clean('Vanora dependency readiness probe.');
        } catch (Throwable) {
            $checks['malware_scanner'] = false;
        }

        foreach ($checks as $dependency => $ready) {
            $this->line($dependency.': '.($ready ? 'ready' : 'unavailable'));
        }

        return in_array(false, $checks, true) ? self::FAILURE : self::SUCCESS;
    }
}
