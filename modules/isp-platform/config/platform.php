<?php

// Request-driven scheduler fallback (see App\Services\Platform\SchedulerSelfTick). An empty value means "on".
$selfTick = env('PLATFORM_SELF_TICK', true);

return [
    /*
    | Shared secret that lets a cron service (hPanel cron, UptimeRobot, etc.) drive the scheduler over HTTPS on
    | hosts without CLI access: POST /api/system/scheduler with `Authorization: Bearer <CRON_TOKEN>`.
    | The same token protects public/detect.php?cron=1. Minimum 32 characters; empty disables the endpoint.
    */
    'cron_token' => env('CRON_TOKEN', ''),
    /*
    | Request-driven fallback for the scheduler (see App\Services\Platform\SchedulerSelfTick): the first request of
    | each minute starts one pass of the scheduled work in the background. It does nothing once the host cron runs
    | every minute. Set PLATFORM_SELF_TICK=false to turn it off.
    */
    'self_tick' => ($selfTick === null || $selfTick === '') ? true : filter_var($selfTick, FILTER_VALIDATE_BOOLEAN),
    // Data retention windows in days for the prune pass (0 disables a rule). Live sessions, invoices, payments and clients are never pruned.
    'retention' => [
        'sms_logs_days' => env('RETENTION_SMS_LOG_DAYS', 180),
        'ended_sessions_days' => env('RETENTION_ENDED_SESSIONS_DAYS', 365),
        'webhook_inbox_days' => env('RETENTION_WEBHOOK_INBOX_DAYS', 30),
        'notification_log_days' => env('RETENTION_NOTIFICATION_LOG_DAYS', 365),
        'audit_events_days' => env('RETENTION_AUDIT_EVENTS_DAYS', 400),
    ],
];
