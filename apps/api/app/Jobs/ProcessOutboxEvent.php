<?php

namespace App\Jobs;

use App\Domains\Outbox\DeliverOutboxEvent;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class ProcessOutboxEvent implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public function __construct(public readonly string $eventId, public readonly int $attempt) {}

    public function handle(DeliverOutboxEvent $deliver): void
    {
        $deliver->handle($this->eventId, $this->attempt);
    }
}
