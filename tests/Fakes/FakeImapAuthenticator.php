<?php

namespace Tests\Fakes;

use App\Services\Imap\ImapAuthenticator;
use RuntimeException;

/**
 * Stands in for the cPanel IMAP server in tests.
 */
class FakeImapAuthenticator extends ImapAuthenticator
{
    public int $calls = 0;

    public bool $down = false;

    /**
     * @param  array<string, string>  $users  email => password
     */
    public function __construct(private array $users = [])
    {
        parent::__construct('fake');
    }

    public function check(string $username, string $password): bool
    {
        $this->calls++;

        if ($this->down) {
            throw new RuntimeException('IMAP connect failed');
        }

        return ($this->users[$username] ?? null) === $password;
    }
}
