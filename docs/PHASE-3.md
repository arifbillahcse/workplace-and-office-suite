# Phase 3: Web interface and admin panel

Staff log in at `https://groupware.company.com` with their email address and
email password (checked against cPanel, same as devices).

## For everyone

| Page | What it does |
|---|---|
| Setup | Step-by-step device setup with the user's own server URLs (iPhone, Android, Mac, Thunderbird, Outlook). |
| Calendar | Month view of all calendars they can see (own, shared, team), with recurring events. Add and delete events; changes sync to all devices. |
| Sharing | Share own calendar with a colleague (view only / can edit), stop sharing, see what's shared with them. |
| Directory | Search colleagues by name, email, job title or department. |
| Profile | Edit own job title and phone (name and department are admin-only). |

## For admins

| Page | What it does |
|---|---|
| Accounts | Search accounts, edit details, disable/enable, grant admin, hide from directory, import CSV. |
| Team calendars | Create team calendars, add/remove members with access level. |
| Login log | Every login attempt, filterable by email and result. |

Make the first admin from the command line (the account must exist, so
import it or log in once first):

```bash
php artisan groupware:accounts:admin you@company.com
```

## Settings

```ini
GROUPWARE_TIMEZONE=Asia/Dhaka   # web calendar and events created on the web
GROUPWARE_COMPANY_NAME="Company Ltd"
```

## Security

- Same login rules as devices: domain allow-list, disabled accounts, 10 failures = 15 min lockout, audit log.
- An account disabled by an admin is logged out of the web on its next click.
- Admins cannot disable themselves or remove their own admin rights.
- Users can only change calendars they own or have "can edit" access to (server-side checks, not just hidden buttons).
- No build step: plain CSS, no external scripts or CDNs.

## Limits (Phase 4)

- Events can be added and deleted on the web but not edited; recurring events can't be deleted on the web (do it on a device).
- No meeting invitations by email yet.
