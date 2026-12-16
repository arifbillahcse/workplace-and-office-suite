# Phase 5: Hardening, load test, backups and rollout

## 1. Security review

| Area | Status |
|---|---|
| Mail safety | The app only sends IMAP `LOGIN`/`LOGOUT`; it never opens a mailbox. Control characters in credentials are rejected (no IMAP command injection). |
| Passwords | Never stored. A successful login is cached for 10 min as an HMAC keyed with `APP_KEY` (see *Performance*). Protect `.env`. |
| Brute force | 10 failures per mailbox+IP → 15 min lockout. **New:** password spraying is blocked: 30 *different* mailboxes failing from one IP within 15 min blocks that IP. A phone with an old password counts once, so it can't lock out an office sharing one IP. |
| Disabled accounts | Rejected on the next DAV request and logged out of the web on the next click. |
| Access control | Users can only read/write their own data and what is shared with them; other users' calendars are hidden from listings. Enforced by sabre ACLs on the server; covered by tests. |
| Web | CSRF on all forms, Blade escaping everywhere (no raw output), session regeneration on login. **New:** Content-Security-Policy (`script-src 'self'`, no inline scripts), `X-Frame-Options: DENY`, `nosniff`, `Referrer-Policy`, `Permissions-Policy`. |
| Information leaks | **New:** sabre's `X-Sabre-Version` header removed; the DAV browser plugin only exists when `APP_DEBUG=true`. |
| Invitations | Sent from a fixed system address (no spoofing of staff addresses); the organizer is only the Reply-To. Imports never send invitations. |
| Backups | Written with mode 600; DB password passed to `mysqldump` through the environment, never on the command line. |
| Proxies | **New:** `TRUSTED_PROXIES` so the limits and logs see real client IPs behind Cloudflare or a load balancer. |

Run `php artisan groupware:health` after every deploy; it flags `APP_DEBUG`, non-HTTPS `APP_URL`,
unverified IMAP certificates, mail not configured, queue backlog and low disk.

## 2. Performance and load test

`deploy/loadtest.php` simulates devices doing the real sync cycle (calendar home, calendar
sync-collection, address book home, directory sync-collection).

Test data: 250 accounts, 75,000 events (300 each), 250-person directory.
Server: PHP built-in server with 4 workers + SQLite on a 4-core box that also ran the load generator,
so a production VPS with PHP-FPM + MariaDB should do at least as well.

| Run | Throughput | p95 latency | Errors |
|---|---|---|---|
| Before fix, 20 devices at once | 15.9 syncs/s | ~385 ms | 0 |
| **After fix**, 20 devices at once | **89.9 syncs/s** | **~70 ms** | 0 |
| After fix, 50 devices at once (saturated) | 94.7 syncs/s | ~150 ms | 0 |

**Need:** 250 staff × 3 devices polling every 15 min ≈ **1 sync/s**, so there is ~90× headroom.

**Fix found by the test:** each request re-checked the cached login with bcrypt (~49 ms CPU,
deliberately slow). Replaced with HMAC-SHA256 keyed by `APP_KEY` (~0.001 ms). IMAP is still
the real password check.

Run it against production with a few pilot accounts before go-live:

```bash
php deploy/loadtest.php --url=https://groupware.company.com --users=pilot-users.txt --concurrency=20 --syncs=1000
```

## 3. Backups and restore

```bash
php artisan groupware:backup            # compressed DB backup + prune old ones
php artisan groupware:restore FILE.gz   # takes a safety backup first, then restores
```

- Runs automatically every night at 02:15 (scheduler, see `deploy/crontab`).
- Kept 14 days (`GROUPWARE_BACKUP_KEEP_DAYS`), in `GROUPWARE_BACKUP_PATH` (default `storage/backups`).
- MariaDB/MySQL: `mysqldump --single-transaction` (no locks). PostgreSQL: `pg_dump`. SQLite: `VACUUM INTO`.
- Covers all calendars, contacts, accounts, shares and logs. **Mail is not in it**: it stays on cPanel and is backed up there.
- **Fix found by the tests:** two backups in the same second used the same filename, so restore's safety
  backup could overwrite the file being restored. Filenames are now never reused.

**Off-site copy (required):** a backup on the same server doesn't survive losing that server.
Example with rclone to a Hetzner Storage Box or Backblaze B2, after `rclone config`:

```cron
30 2 * * * rclone sync /var/backups/groupware remote:groupware-backups --max-age 15d
```

**Restore drill (monthly):** copy the latest backup to a test VPS, run `groupware:restore`, log in and check a calendar.

## 4. Monitoring

| What | How |
|---|---|
| App + IMAP + queue + disk | `php artisan groupware:health` from cron or your monitoring (exit code 1 = problem) |
| Site up | Uptime monitor on `https://groupware.company.com/up` |
| Queue worker | supervisor (`deploy/supervisor-groupware-worker.conf`) restarts it |
| Logins | Admin › Login log: watch for `failed`/`throttled` spikes |

## 5. Rollout plan

| Week | Step |
|---|---|
| 0 | Deploy to production VPS, HTTPS, `groupware:health` all ok, load test with pilot accounts, first backup + restore drill. |
| 1 | **Pilot (5–10 people, mix of iPhone, Android, Outlook, Thunderbird).** Import accounts, they connect devices using the Setup page, import old calendars/contacts. Collect issues daily. |
| 2 | Fix pilot issues. Write a one-page guide per device with screenshots from the pilot. |
| 3 | **Department by department** (20–40 people per batch). Short session per batch; admins create team calendars for each department. |
| 4 | Remaining staff. Turn on `GROUPWARE_REQUIRE_EXISTING_ACCOUNT=true`. |
| 5 | Review login log and support requests; hand over (admin training, this repo, docs). |

**Rollback:** nothing changes on the mail server, so stopping the rollout only means staff keep
their old local calendars. Exported/imported data stays available on both sides.

## 6. Go-live checklist

- [ ] `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://...`, `SESSION_SECURE_COOKIE=true`
- [ ] `IMAP_VERIFY_PEER=true` and `groupware:imap-check` passes for a real mailbox
- [ ] `GROUPWARE_ALLOWED_DOMAINS` set; `GROUPWARE_TIMEZONE` set (e.g. `Asia/Dhaka`)
- [ ] MariaDB + Redis (`CACHE_STORE=redis`); `php artisan migrate --force`
- [ ] SMTP via a `calendar@` mailbox; test invitation reaches Gmail and Outlook with Accept/Decline
- [ ] Supervisor queue worker running; cron for `schedule:run` installed
- [ ] `TRUSTED_PROXIES` set if behind Cloudflare
- [ ] `php artisan config:cache route:cache view:cache`
- [ ] `groupware:health` shows no FAIL/WARN
- [ ] Nightly backup + off-site sync working; one restore drill done
- [ ] First admin: `groupware:accounts:admin you@company.com`
