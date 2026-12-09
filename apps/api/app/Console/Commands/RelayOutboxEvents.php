<?php

namespace App\Console\Commands;

use App\Jobs\ProcessOutboxEvent;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class RelayOutboxEvents extends Command
{
    protected $signature = 'vanora:outbox-relay {--limit=50}';

    protected $description = 'Claim eligible transactional outbox events and dispatch them to Horizon';

    public function handle(): int
    {
        $now = now();
        $leaseBefore = $now->copy()->subMinutes(config('vanora.outbox_lease_minutes', 5));
        $claimed = DB::transaction(function () use ($now, $leaseBefore): array {
            $events = DB::table('outbox_events')->where(function ($query) use ($now, $leaseBefore): void {
                $query->where(fn ($pending) => $pending->where('status', 'pending')->where('available_at', '<=', $now))
                    ->orWhere(fn ($expired) => $expired->where('status', 'processing')->where('locked_at', '<=', $leaseBefore));
            })->orderBy('created_at')->limit(max(1, min(200, (int) $this->option('limit'))))
                ->lock('FOR UPDATE SKIP LOCKED')->get(['id', 'attempts']);

            foreach ($events as $event) {
                DB::table('outbox_events')->where('id', $event->id)->update([
                    'status' => 'processing', 'locked_at' => $now,
                    'attempts' => DB::raw('attempts + 1'), 'updated_at' => $now,
                ]);
            }

            return $events->map(fn ($event): array => ['id' => $event->id, 'attempt' => $event->attempts + 1])->all();
        }, 3);

        foreach ($claimed as $claim) {
            try {
                ProcessOutboxEvent::dispatch($claim['id'], $claim['attempt'])->onQueue('default');
            } catch (\Throwable $exception) {
                DB::table('outbox_events')->where('id', $claim['id'])->where('attempts', $claim['attempt'])->update([
                    'status' => 'pending', 'locked_at' => null, 'available_at' => now()->addMinute(),
                    'last_error' => class_basename($exception), 'updated_at' => now(),
                ]);
            }
        }

        $this->info('Dispatched '.count($claimed).' outbox event(s).');

        return self::SUCCESS;
    }
}
