<?php

namespace Tests\Fakes;

use App\Services\Mail\InboxReader;
use App\Services\Mail\MailboxLoginFailed;
use App\Services\Mail\MimeMessage;
use RuntimeException;

/**
 * Stands in for the IMAP inbox in tests.
 */
class FakeInboxReader extends InboxReader
{
    /** @var array<int, string> uid => raw message */
    public array $messages = [];

    /** @var list<int> */
    public array $unseen = [];

    public ?string $password = null;

    public bool $down = false;

    /** @var list<string> */
    public array $calls = [];

    public function __construct()
    {
        parent::__construct('fake');
    }

    public function recent(string $email, string $password, int $limit = 30): array
    {
        $this->guard('recent', $password);

        return collect($this->messages)->sortKeysDesc()->take($limit)->map(function (string $raw, int $uid) {
            $parsed = MimeMessage::parse($raw);

            return ['uid' => $uid, 'seen' => ! in_array($uid, $this->unseen, true), 'size' => strlen($raw), 'subject' => $parsed->subject,
                'from_name' => $parsed->fromName, 'from_email' => $parsed->fromEmail, 'date' => $parsed->date, 'preview' => $parsed->preview(), 'has_attachments' => $parsed->attachments !== []];
        })->values()->all();
    }

    public function message(string $email, string $password, int $uid, int $maxBytes): ?array
    {
        $this->guard('message', $password);

        if (! isset($this->messages[$uid])) {
            return null;
        }

        $size = strlen($this->messages[$uid]);

        return ['uid' => $uid, 'seen' => true, 'size' => $size, 'too_large' => $size > $maxBytes, 'message' => $size > $maxBytes ? null : MimeMessage::parse($this->messages[$uid])];
    }

    public function unseenCount(string $email, string $password): int
    {
        $this->guard('unseen', $password);

        return count($this->unseen);
    }

    private function guard(string $call, string $password): void
    {
        $this->calls[] = $call;

        if ($this->down) {
            throw new RuntimeException('IMAP connect failed');
        }
        if ($this->password !== null && $password !== $this->password) {
            throw new MailboxLoginFailed('rejected');
        }
    }
}
