<?php

namespace App\Dav;

use App\Services\Auth\MailboxAuthenticator;
use Sabre\DAV\Auth\Backend\AbstractBasic;

/**
 * HTTP Basic auth for CalDAV/CardDAV clients, decided by MailboxAuthenticator.
 */
class ImapAuthBackend extends AbstractBasic
{
    public function __construct(private MailboxAuthenticator $authenticator)
    {
        $this->principalPrefix = 'principals/';
        $this->realm = 'Groupware';
    }

    /**
     * @param  string  $username
     * @param  string  $password
     */
    protected function validateUserPass($username, $password): bool
    {
        return $this->authenticator->attempt((string) $username, (string) $password, request()->ip()) !== null;
    }
}
