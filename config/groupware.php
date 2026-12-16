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

    // Only accounts created beforehand (groupware:accounts:import) may log in.
    // When false, any valid mailbox in an allowed domain is created on first login.
    'require_existing_account' => env('GROUPWARE_REQUIRE_EXISTING_ACCOUNT', false),

    // Cache successful logins so 200+ syncing devices don't hammer IMAP.
    'auth_cache_seconds' => env('GROUPWARE_AUTH_CACHE', 600),

    // Failed logins per user+IP before a 15 minute lockout.
    'max_failed_logins' => env('GROUPWARE_MAX_FAILED_LOGINS', 10),

    // Timezone for the web calendar and events created on the web (e.g. Asia/Dhaka).
    'timezone' => env('GROUPWARE_TIMEZONE', 'UTC'),

    // Meeting invitations to people outside this server are emailed (iMIP).
    'invitations' => [
        'email_enabled' => env('GROUPWARE_INVITE_EMAILS', true),
        'from_address' => env('GROUPWARE_INVITE_FROM', env('MAIL_FROM_ADDRESS', 'calendar@example.com')),
    ],

    // Largest .ics / .vcf upload for import, in kilobytes.
    'import_max_kb' => env('GROUPWARE_IMPORT_MAX_KB', 10240),

    // Shown as the organisation on directory contacts.
    'company_name' => env('GROUPWARE_COMPANY_NAME', env('APP_NAME', 'Company')),

    // Name of the shared company address book in users' apps.
    'directory_name' => env('GROUPWARE_DIRECTORY_NAME', 'Company Directory'),

    // Different mailboxes that may fail to log in from one IP within 15 minutes
    // before that IP is blocked (password spraying). 0 = off.
    'max_failed_mailboxes_per_ip' => env('GROUPWARE_MAX_FAILED_MAILBOXES_PER_IP', 30),

    'backup' => [
        // Keep this on a different disk, or sync it off-site (see docs/PHASE-5.md).
        'path' => env('GROUPWARE_BACKUP_PATH', storage_path('backups')),
        'keep_days' => env('GROUPWARE_BACKUP_KEEP_DAYS', 14),
    ],

    // Days to keep the login audit log.
    'auth_log_days' => env('GROUPWARE_AUTH_LOG_DAYS', 90),

    // "Inbox" page: a read-only view of the newest messages in the user's own INBOX.
    // The login password is kept encrypted in the web session only (never in the database).
    'inbox' => [
        'enabled' => env('GROUPWARE_INBOX', true),
        'limit' => env('GROUPWARE_INBOX_LIMIT', 30),
        'max_message_mb' => env('GROUPWARE_INBOX_MAX_MESSAGE_MB', 10),
        // Full webmail for replying; cPanel serves Roundcube on port 2096.
        'webmail_url' => env('GROUPWARE_WEBMAIL_URL', 'https://'.env('IMAP_HOST', 'mail.example.com').':2096'),
    ],
];
