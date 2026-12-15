<?php

return [
    'provider' => env('ROUTING_PROVIDER', 'mapbox'),
    'timeout_seconds' => (int) env('ROUTING_TIMEOUT_SECONDS', 8),
    'max_attempts' => (int) env('ROUTING_MAX_ATTEMPTS', 2),
    'fixtures' => json_decode((string) env('ROUTING_FIXTURES', '[]'), true) ?: [],
];
