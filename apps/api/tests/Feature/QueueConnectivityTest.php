<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Tests\Support\QueueVerificationOperation;

it('processes a verification operation through the configured queue', function () {
    Queue::connection('redis')->push(new QueueVerificationOperation);

    $queuedJob = Queue::connection('redis')->pop('default');

    expect($queuedJob)->not->toBeNull();
    $queuedJob->fire();
    expect(Cache::get('queue-verification'))->toBe('processed');
});
