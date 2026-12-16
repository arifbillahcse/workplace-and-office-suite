# Workplace & Office Suite: Calendar and Contacts

A Laravel application that adds synced calendars and shared contacts to an
existing cPanel mail server. Staff log in with their mailbox address and
password. Mail itself stays on cPanel and is never touched by this app.

- CalDAV/CardDAV sync through [sabre/dav](https://sabre.io/dav/) (phones, Thunderbird, Apple, Outlook with CalDAV Synchronizer)
- Login verified against cPanel IMAP (login check only)
- Built in phases. See `docs/` for each phase.

| Phase | Scope | Status |
|---|---|---|
| 0 | Proof of concept: IMAP login, one calendar + address book syncing | Built, needs client testing ([docs/PHASE-0.md](docs/PHASE-0.md)) |
| 1 | Core sync engine for all users | Built ([docs/PHASE-1.md](docs/PHASE-1.md)) |
| 2 | Shared company address book and shared calendars | Built ([docs/PHASE-2.md](docs/PHASE-2.md)) |
| 3 | Web interface and admin panel | Built ([docs/PHASE-3.md](docs/PHASE-3.md)) |
| 4 | Invitations, reminders, import/export | Built ([docs/PHASE-4.md](docs/PHASE-4.md)) |
| 5 | Hardening, load test, backups, rollout | Built ([docs/PHASE-5.md](docs/PHASE-5.md)) |

## Requirements

PHP 8.3+, Composer, MariaDB/MySQL, PostgreSQL or SQLite, Nginx, HTTPS.

## Quick start

```bash
composer install
cp .env.example .env && php artisan key:generate
php artisan migrate
php artisan groupware:imap-check user@company.com
php artisan test
```
