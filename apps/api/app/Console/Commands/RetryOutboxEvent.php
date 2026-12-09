<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class RetryOutboxEvent extends Command
{
    protected $signature = 'vanora:outbox-retry {eventId : Failed outbox event ULID}';

    protected $description = 'Requeue one permanently failed outbox event for operator-directed retry';

    public function handle(): int
    {
        $updated = DB::table('outbox_events')->where('id', $this->argument('eventId'))->where('status', 'failed')->update([
            'status' => 'pending', 'available_at' => now(), 'locked_at' => null, 'last_error' => null, 'updated_at' => now(),
        ]);
        if ($updated !== 1) {
            $this->error('No failed outbox event with that identifier was requeued.');

            return self::FAILURE;
        }

        $this->info('Failed outbox event requeued.');

        return self::SUCCESS;
    }
}
