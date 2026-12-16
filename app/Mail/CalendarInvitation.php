<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * An iMIP email (invitation, reply or cancellation) with the event as an .ics attachment,
 * which Gmail, Outlook and Apple Mail show with Accept / Decline buttons.
 */
class CalendarInvitation extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $method,
        public string $summary,
        public string $senderEmail,
        public string $senderName,
        public string $ics,
    ) {}

    public function envelope(): Envelope
    {
        $name = trim(($this->senderName ?: $this->senderEmail).' via '.config('groupware.company_name'));

        return new Envelope(
            from: new Address((string) config('groupware.invitations.from_address'), $name),
            replyTo: [new Address($this->senderEmail, $this->senderName ?: null)],
            subject: match ($this->method) {
                'REPLY' => 'Re: '.$this->summary,
                'CANCEL' => 'Cancelled: '.$this->summary,
                default => 'Invitation: '.$this->summary,
            },
        );
    }

    public function content(): Content
    {
        return new Content(text: 'mail.calendar-invitation');
    }

    /**
     * @return array<int, Attachment>
     */
    public function attachments(): array
    {
        return [
            Attachment::fromData(fn () => $this->ics, 'invite.ics')
                ->withMime('text/calendar; charset=UTF-8; method='.$this->method),
        ];
    }
}
