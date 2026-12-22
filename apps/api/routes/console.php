<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('vanora:outbox-relay')->everyMinute()->withoutOverlapping();
Schedule::command('vanora:compliance-reminders')->daily()->withoutOverlapping();
Schedule::command('vanora:quotations-expire')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('vanora:reservations-expire')->everyMinute()->withoutOverlapping();
Schedule::command('intelligence:cleanup-images')->dailyAt('02:15')->withoutOverlapping();
Schedule::command('intelligence:recover-stale')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('media:scan-pending')->everyMinute()->withoutOverlapping();
Schedule::command('vanora:scheduler-heartbeat')->everyMinute()->withoutOverlapping();
