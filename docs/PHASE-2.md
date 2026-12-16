# Phase 2: Company directory and shared calendars

## Company directory (shared contacts)

Every user automatically sees a read-only **Company Directory** address book
next to their personal **Contacts** on every synced device. It contains every
active account: name, email, department, job title and work phone.

- Built from the accounts table and updated instantly when an account changes.
- Disabled accounts and accounts hidden with `--hide` are removed automatically.
- Users can't edit or delete directory entries (the server refuses).
- Supports incremental sync, so phones download only what changed.

| Task | Command |
|---|---|
| Import with details | `groupware:accounts:import staff.csv` (columns: `email,name,department,title,phone`) |
| Edit one person | `groupware:accounts:update john@company.com --department=Sales --title="Manager" --phone="+880..."` |
| Hide from directory | `groupware:accounts:update ceo@company.com --hide` (`--show` to undo) |
| Full rebuild | `groupware:directory:sync` |

Set the organisation name with `GROUPWARE_COMPANY_NAME` and the address
book name with `GROUPWARE_DIRECTORY_NAME`.

## Shared calendars

### Personal calendar sharing

```bash
# Bob and Carol can see Alice's calendar (read only)
php artisan groupware:calendars:share alice@company.com bob@company.com carol@company.com

# Her assistant can also add and edit events
php artisan groupware:calendars:share alice@company.com assistant@company.com --access=readwrite

# Stop sharing
php artisan groupware:calendars:share alice@company.com bob@company.com --remove
```

The shared calendar appears on the colleague's devices under the owner's name.
Apple Calendar users can also share their own calendars from the app.

### Team calendars

```bash
php artisan groupware:calendars:team "Sales Team" alice@company.com bob@company.com
php artisan groupware:calendars:team "Sales Team" carol@company.com --access=read
php artisan groupware:calendars:team "Sales Team" bob@company.com --remove
```

Team calendars belong to the company, not a person, so they survive staff changes.

### Check what someone sees

```bash
php artisan groupware:calendars:list bob@company.com
```

## Client notes

- iPhone, macOS and DAVx5 (Android) show the directory and shared calendars automatically.
- Thunderbird: add the directory address book with its URL, `https://groupware.company.com/dav/addressbooks/<email>/directory/`.
- Outlook (CalDAV Synchronizer): add one sync profile per shared calendar.

## Next

Phase 3 adds a web interface so managers can share calendars and edit
directory details without the command line.
