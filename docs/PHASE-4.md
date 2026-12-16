# Phase 4: Invitations, reminders, editing, import/export

## Meeting invitations

Add guests in the "Invite people" field (web) or from any phone/desktop calendar app.

| Guest | What happens |
|---|---|
| Colleague with an account | The meeting appears in their calendar straight away, marked "Invited". They reply Going / Maybe / Not going (web or device) and the organizer's copy updates. |
| Anyone else | They get an email from `GROUPWARE_INVITE_FROM` ("Alice via Company") with an `.ics` invitation that Gmail, Outlook and Apple Mail show with Accept/Decline. Reply-To is the organizer. |

Changing a meeting updates every guest's copy; deleting it sends a cancellation
(colleagues see it struck through as "Cancelled"). Only the organizer can edit;
guests can only reply. All of this is sabre/dav's standard iTIP scheduling, so it
behaves the same from the web and from devices.

**Limit:** when an outside guest clicks Accept in Gmail/Outlook, their reply goes
to the organizer's mailbox, not to this server, so the guest list on the web
doesn't update for outside guests.

### Email setup (cPanel)

1. In cPanel create a mailbox `calendar@company.com`.
2. `.env`:

```ini
MAIL_MAILER=smtp
MAIL_HOST=mail.company.com
MAIL_PORT=465
MAIL_SCHEME=smtps
MAIL_USERNAME=calendar@company.com
MAIL_PASSWORD=<mailbox password>
MAIL_FROM_ADDRESS=calendar@company.com
GROUPWARE_INVITE_FROM=calendar@company.com
QUEUE_CONNECTION=database
```

3. Run the queue worker so emails don't slow down saving events:
   `deploy/supervisor-groupware-worker.conf` (apt install supervisor).
4. Because mail is sent through the company's own server, the existing SPF/DKIM records cover it.

Turn outside emails off with `GROUPWARE_INVITE_EMAILS=false`.

## Reminders

Pick a reminder (5 min to 1 day) when adding/editing. It is stored in the event
(VALARM), so every phone and desktop app pops up its own notification.

## Editing events

Edit title, date, time, location, notes, reminder and guests from the calendar
page. For repeating events the date/time/repeat rule is changed on a device;
everything else can be changed on the web. Repeating events can now be deleted
(all occurrences, with a warning).

## Import / export (moving off local calendars)

Page: **Import / export**.

- Import `.ics` into any calendar you can edit; `.vcf` into your Contacts.
- Importing the same file again updates entries instead of duplicating them.
- Imports never send invitations, even if old meetings have guests.
- Download any calendar as `.ics`, your contacts as `.vcf`, and the company
  directory as `.vcf` (for apps that can't sync).
- The page shows how to export from Outlook, Google, Mac and Thunderbird.

Max upload: `GROUPWARE_IMPORT_MAX_KB` (default 10 MB). Also check PHP's
`upload_max_filesize` / `post_max_size` and nginx `client_max_body_size`.
