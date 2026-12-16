# Phase 1: Core sync engine

Phase 0 proved IMAP login and sync. Phase 1 makes it ready for all 200+ mailboxes.

## Added in this phase

| Feature | Details |
|---|---|
| Accounts table | Every mailbox user gets an account: display name, active flag, last login time and IP. |
| Bulk import | `php artisan groupware:accounts:import mailboxes.csv` creates accounts, calendars and address books ahead of rollout. Safe to rerun. |
| Disable / enable | `groupware:accounts:disable user@company.com` blocks sync immediately, even if the login is cached. Use it for leavers. |
| Account list | `groupware:accounts:list` (`--disabled` for blocked ones). |
| Pre-registration mode | `GROUPWARE_REQUIRE_EXISTING_ACCOUNT=true`: only imported mailboxes can log in. |
| Login audit log | Every IMAP-checked login is recorded (success, failed, disabled, throttled, unavailable). Kept 90 days, pruned daily by the scheduler. |
| IMAP outage tolerance | Users with a cached login (10 min) keep syncing if the cPanel server is briefly unreachable. |
| Privacy | Users can't read, write or list another user's calendars or contacts. Tested. |
| Deploy files | `deploy/nginx-groupware.conf`, `deploy/crontab`. |

## Getting the mailbox list from cPanel

On the cPanel server, as root (one line per account, replace `cpuser`):

```bash
uapi --user=cpuser Email list_pops --output=json | jq -r '.result.data[].email' > mailboxes.csv
```

Optionally add a display name as a second column: `john@company.com,John Smith`.

## Production server

Recommended: a separate VPS with 4 vCPU, 8 GB RAM, 100 GB SSD, Ubuntu 24.04.

```bash
apt install nginx mariadb-server redis-server php8.3-fpm php8.3-{mysql,xml,mbstring,curl,redis,intl,zip} composer certbot python3-certbot-nginx
```

`.env` production values:

```ini
APP_ENV=production
APP_DEBUG=false
APP_URL=https://groupware.company.com

DB_CONNECTION=mariadb
DB_DATABASE=groupware
DB_USERNAME=groupware
DB_PASSWORD=<strong password>

CACHE_STORE=redis
REDIS_CLIENT=phpredis

IMAP_HOST=mail.company.com
GROUPWARE_ALLOWED_DOMAINS=company.com
GROUPWARE_REQUIRE_EXISTING_ACCOUNT=true
```

Deploy:

```bash
composer install --no-dev --optimize-autoloader
php artisan migrate --force
php artisan config:cache && php artisan route:cache
php artisan groupware:accounts:import mailboxes.csv
```

If the server sits behind Cloudflare or another proxy, configure trusted
proxies so the rate limiter sees real client IPs, not the proxy's.

## Known limits (handled in later phases)

- A password changed in cPanel keeps working on this server for up to 10 minutes (login cache).
- No shared calendars or company address book yet (Phase 2).
- No web interface; management is by command line (Phase 3).
