<?php

use Illuminate\Support\Facades\Process;

function concurrencyWorker(array $args, array $environment = [])
{
    return Process::path(base_path())->env(['DB_DATABASE' => 'vanora_test', 'DB_SEARCH_PATH' => 'public', 'APP_ENV' => 'testing', 'REDIS_PREFIX' => 'vanora_backend_test_', 'HORIZON_PREFIX' => 'vanora_backend_test_horizon:', ...$environment])
        ->timeout(120)->start(['php', 'tests/Support/concurrency-worker.php', 'public', ...$args]);
}

function waitForChildren(array $processes): array
{
    $deadline = microtime(true) + 120;
    while (microtime(true) < $deadline) {
        $complete = true;
        foreach ($processes as $process) {
            if ($process->running()) {
                $complete = false;
                break;
            }
        }
        if ($complete) {
            break;
        }
        usleep(20_000);
    }

    return array_map(fn ($process) => $process->wait(), $processes);
}
