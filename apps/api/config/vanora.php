<?php

return [
    'invitation_expires_hours' => (int) env('INVITATION_EXPIRES_HOURS', 72),
    'outbox_max_attempts' => (int) env('OUTBOX_MAX_ATTEMPTS', 8),
    'outbox_lease_minutes' => (int) env('OUTBOX_LEASE_MINUTES', 5),
    'allow_unverified_platform_access_in_nonproduction' => (bool) env('VANORA_ALLOW_UNVERIFIED_PLATFORM_ACCESS', false),
    'super_admin' => [
        'name' => env('VANORA_SUPER_ADMIN_NAME'),
        'email' => env('VANORA_SUPER_ADMIN_EMAIL'),
        'password' => env('VANORA_SUPER_ADMIN_PASSWORD'),
    ],
    'compliance_reminder_days' => array_values(array_filter(array_map('intval', explode(',', (string) env('COMPLIANCE_REMINDER_DAYS', '30,7,1'))), fn (int $days): bool => $days > 0)),
    'seed_operational_demo' => (bool) env('VANORA_SEED_OPERATIONAL_DEMO', false),
];
