<?php

return [
    'imap' => [
        'host' => env('IMAP_HOST', 'mail.example.com'),
        'port' => env('IMAP_PORT', 993),
        'encryption' => env('IMAP_ENCRYPTION', 'ssl'), // ssl | tls
        'verify_peer' => env('IMAP_VERIFY_PEER', true),
        'timeout' => env('IMAP_TIMEOUT', 10),
    ],

    // Only these mail domains may log in (comma separated). Empty = any.
    'allowed_domains' => array_filter(array_map('trim', explode(',', env('GROUPWARE_ALLOWED_DOMAINS', '')))),

    // Cache successful logins so 200+ syncing devices don't hammer IMAP.
    'auth_cache_seconds' => env('GROUPWARE_AUTH_CACHE', 600),
];
