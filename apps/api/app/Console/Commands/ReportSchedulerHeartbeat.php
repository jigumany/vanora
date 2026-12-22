<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

final class ReportSchedulerHeartbeat extends Command
{
    protected $signature = 'vanora:scheduler-heartbeat';

    protected $description = 'Record a short-lived heartbeat for the protected platform operations summary';

    public function handle(): int
    {
        Cache::put('vanora:scheduler:last-heartbeat', now()->timestamp, now()->addMinutes(3));

        return self::SUCCESS;
    }
}
