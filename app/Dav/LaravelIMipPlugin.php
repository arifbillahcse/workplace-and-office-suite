<?php

namespace App\Dav;

use App\Mail\CalendarInvitation;
use App\Models\Account;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Sabre\CalDAV\Schedule\IMipPlugin;
use Sabre\VObject\ITip\Message;
use Throwable;

/**
 * Emails invitations, replies and cancellations (iMIP) to people outside this server,
 * through Laravel's mailer instead of PHP mail(). Colleagues with an account here
 * receive invitations directly in their calendar, so they are not emailed.
 */
class LaravelIMipPlugin extends IMipPlugin
{
    public function __construct()
    {
        parent::__construct((string) config('groupware.invitations.from_address'));
    }

    public function schedule(Message $iTipMessage): void
    {
        if (! $iTipMessage->significantChange) {
            $iTipMessage->scheduleStatus ??= '1.0;Not significant enough to email';

            return;
        }

        if (! config('groupware.invitations.email_enabled')
            || ! str_starts_with(strtolower($iTipMessage->sender), 'mailto:')
            || ! str_starts_with(strtolower($iTipMessage->recipient), 'mailto:')) {
            return;
        }

        $recipient = strtolower(substr($iTipMessage->recipient, 7));

        if (Account::where('email', $recipient)->where('is_active', true)->exists()) {
            return;
        }

        try {
            Mail::to($recipient, $iTipMessage->recipientName ?: null)->queue(new CalendarInvitation(
                method: strtoupper($iTipMessage->method),
                summary: (string) ($iTipMessage->message->VEVENT->SUMMARY ?? 'Event'),
                senderEmail: strtolower(substr($iTipMessage->sender, 7)),
                senderName: (string) ($iTipMessage->senderName ?: ''),
                ics: $iTipMessage->message->serialize(),
            ));
            $iTipMessage->scheduleStatus = '1.1;Scheduling message sent via iMip';
        } catch (Throwable $e) {
            Log::error('Failed to queue calendar email', ['to' => $recipient, 'error' => $e->getMessage()]);
            $iTipMessage->scheduleStatus = '5.1;Could not send the email';
        }
    }
}
