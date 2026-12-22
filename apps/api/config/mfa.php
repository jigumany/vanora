<?php

return [
    'session_max_hours' => (int) env('MFA_SESSION_MAX_HOURS', 12),
    'recovery_code_count' => 10,
];
