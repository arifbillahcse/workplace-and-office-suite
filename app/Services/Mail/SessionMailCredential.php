<?php

namespace App\Services\Mail;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Facades\Crypt;

/**
 * Holds the web user's mailbox password, encrypted with APP_KEY, in their
 * session only, so the Inbox page can read mail without a second login.
 * It is never written to the accounts table and disappears at logout.
 */
class SessionMailCredential
{
    private const Key = 'mail_credential';

    private const StashKey = 'impersonator_mail_credential';

    public function __construct(private Session $session) {}

    public function store(string $password): void
    {
        $this->session->put(self::Key, Crypt::encryptString($password));
    }

    public function password(): ?string
    {
        $encrypted = $this->session->get(self::Key);

        if (! is_string($encrypted)) {
            return null;
        }

        try {
            return Crypt::decryptString($encrypted);
        } catch (DecryptException) {
            $this->forget();

            return null;
        }
    }

    public function forget(): void
    {
        $this->session->forget(self::Key);
    }

    /**
     * Sets the admin's own credential aside while they view another account.
     */
    public function stash(): void
    {
        $this->session->put(self::StashKey, $this->session->pull(self::Key));
    }

    public function restore(): void
    {
        $stashed = $this->session->pull(self::StashKey);

        if (is_string($stashed)) {
            $this->session->put(self::Key, $stashed);
        }
    }
}
