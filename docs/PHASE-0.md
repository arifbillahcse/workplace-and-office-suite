# Phase 0: Proof of concept

Goal: prove two things before the full build.
1. Staff can log in with their existing cPanel mailbox password (IMAP check).
2. One calendar and one address book sync to iPhone, Android and Thunderbird.

## What this phase includes

| Part | File |
|---|---|
| IMAP login check (LOGIN/LOGOUT only, never opens a mailbox) | `app/Services/Imap/ImapAuthenticator.php` |
| CalDAV/CardDAV server (sabre/dav) inside Laravel | `app/Dav/DavServerFactory.php`, `app/Http/Controllers/DavController.php` |
| HTTP Basic auth via IMAP, login cache, brute-force limit | `app/Dav/ImapAuthBackend.php` |
| Auto-create "Personal" calendar and "Contacts" book on first login | `app/Dav/Provisioner.php` |
| DAV routes and `.well-known` auto-discovery | `routes/dav.php` |
| Database tables (from sabre/dav's own schema) | `database/migrations/2026_12_16_000001_create_dav_tables.php` |
| CLI login test | `php artisan groupware:imap-check user@domain.com` |
| Automated tests | `tests/Feature/DavSyncTest.php` |

## Mail safety

The app never reads, moves or deletes mail. The IMAP client only sends
`CAPABILITY`, `LOGIN` and `LOGOUT`, and rejects any credentials containing
control characters (blocks IMAP command injection). Passwords are not stored.
After a successful login, only a bcrypt hash is cached for 10 minutes.

## Setup (test VPS)

```bash
git clone <repo> groupware && cd groupware
composer install --no-dev --optimize-autoloader
cp .env.example .env && php artisan key:generate
# edit .env: APP_URL, DB_*, IMAP_HOST (the cPanel server hostname), GROUPWARE_ALLOWED_DOMAINS
php artisan migrate --force
php artisan groupware:imap-check someone@company.com
```

Nginx: point the site root to `public/`, standard Laravel PHP-FPM config.
DAV needs these extra settings so clients' methods and headers pass through:

```nginx
location / {
    try_files $uri $uri/ /index.php?$query_string;
}
location ^~ /.well-known/ {
    try_files $uri /index.php?$query_string;
}
client_max_body_size 50M;
# Pass the Authorization header to PHP-FPM
fastcgi_param HTTP_AUTHORIZATION $http_authorization;
```

HTTPS is mandatory: clients send the password with every request.

## Client test checklist (5 pilot mailboxes)

| Client | How to add | Server value | Result |
|---|---|---|---|
| iPhone/iPad | Settings > Calendar > Accounts > Other > CalDAV, then CardDAV | `groupware.company.com` | ☐ |
| macOS | System Settings > Internet Accounts > Other > CalDAV/CardDAV | `groupware.company.com` | ☐ |
| Android | Install DAVx5, "Login with URL and user name" | `https://groupware.company.com/dav/` | ☐ |
| Thunderbird | New Calendar > On the network; Address book > CardDAV | `https://groupware.company.com/dav/` | ☐ |
| Outlook desktop | CalDAV Synchronizer add-in | `https://groupware.company.com/dav/calendars/<email>/personal/` | ☐ |

For each: add an event on one device, confirm it appears on another within
the sync interval. Edit and delete it, and confirm the change syncs.

## Pass criteria

- `groupware:imap-check` succeeds for all pilot mailboxes, under 1 s.
- Events and contacts sync both ways on all tested clients.
- Wrong password is rejected; 10 failures lock that user+IP for 15 minutes.

## Not in Phase 0

Shared company address book and shared calendars (Phase 2), web UI
(Phase 3), invitations by email and import (Phase 4).
