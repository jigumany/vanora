<?php

return [
    // Local development may bypass interactive MFA while the website is being
    // exercised. Production always enforces it, regardless of environment input.
    'enforcement_enabled' => env('APP_ENV', 'production') === 'production' || (bool) env('MFA_ENFORCEMENT_ENABLED', true),
    'session_max_hours' => (int) env('MFA_SESSION_MAX_HOURS', 12),
    'recovery_code_count' => 10,
    // Accept adjacent 30-second TOTP windows to tolerate modest device clock drift.
    'totp_window' => (int) env('MFA_TOTP_WINDOW', 1),
];
