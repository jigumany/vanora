<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Tests\Support\QueueVerificationOperation;

it('processes a verification operation through the configured queue', function () {
    expect(config('database.redis.options.prefix'))->toBe('vanora_backend_test_');

    Queue::connection('redis')->pushOn('phase02-verification', new QueueVerificationOperation);

    $queuedJob = Queue::connection('redis')->pop('phase02-verification');

    expect($queuedJob)->not->toBeNull();
    $queuedJob->fire();
    expect(Cache::get('queue-verification'))->toBe('processed');
});
