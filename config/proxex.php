<?php

/*
| Limits for customer uploads. Retention is not configured here: the Master
| Admin sets it, and it lives in the privacy_settings table.
*/

return [
    'uploads' => [
        'max_file_bytes' => 25 * 1024 * 1024,
        'max_files_per_order' => 20,
        'max_order_bytes' => 100 * 1024 * 1024,
        'max_pages_per_file' => 500,
        // New uploads are refused while this much is waiting to be printed or deleted.
        'max_store_bytes' => (int) env('DOCUMENTS_MAX_GB', 20) * 1024 ** 3,
    ],

    'session' => [
        // Counted from the last upload or order.
        'idle_minutes' => 120,
        // Never longer than this in total.
        'max_minutes' => 720,
    ],

    // A single order above this must be arranged at the counter.
    'max_order_minor' => 10_000_000,

    // Where browsers reach Reverb. Empty means the same host and port as the page, which is
    // right when Nginx passes /app on to it. Local development uses port 8080 directly.
    'live' => [
        'host' => env('REVERB_PUBLIC_HOST'),
        'port' => env('REVERB_PUBLIC_PORT'),
    ],

    'malware' => [
        // For example unix:///var/run/clamav/clamd.ctl or tcp://127.0.0.1:3310.
        // Empty means uploads are not scanned. When set, uploads fail if it cannot be reached.
        'clamd' => env('CLAMD_SOCKET'),
        'timeout_seconds' => 20,
    ],
];
