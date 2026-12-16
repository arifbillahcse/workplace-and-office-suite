<?php

namespace App\Dav;

use App\Services\Imap\ImapAuthenticator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Sabre\DAV\Auth\Backend\AbstractBasic;
use Throwable;

/**
 * HTTP Basic auth for CalDAV/CardDAV clients, checked against cPanel IMAP.
 * Passwords are never stored: only a short-lived hash of a successful login is cached.
 */
class ImapAuthBackend extends AbstractBasic
{
    public function __construct(private ImapAuthenticator $imap, private Provisioner $provisioner)
    {
        $this->principalPrefix = 'principals/';
        $this->realm = 'Groupware';
    }

    protected function validateUserPass($username, $password): bool
    {
        $username = strtolower(trim((string) $username));

        if (! filter_var($username, FILTER_VALIDATE_EMAIL) || ! $this->domainAllowed($username)) {
            return false;
        }

        $cacheKey = 'davauth:'.hash('sha256', $username);
        $hash = Cache::get($cacheKey);
        if ($hash && password_verify($password, $hash)) {
            return true;
        }

        $limiterKey = 'davauth-fail:'.$username.'|'.request()->ip();
        if (RateLimiter::tooManyAttempts($limiterKey, 10)) {
            return false;
        }

        try {
            $ok = $this->imap->check($username, (string) $password);
        } catch (Throwable $e) {
            Log::warning('IMAP auth unavailable', ['error' => $e->getMessage()]);

            return false;
        }

        if (! $ok) {
            RateLimiter::hit($limiterKey, 900);

            return false;
        }

        RateLimiter::clear($limiterKey);
        Cache::put($cacheKey, password_hash($password, PASSWORD_DEFAULT), (int) config('groupware.auth_cache_seconds'));
        $this->provisioner->ensure($username);

        return true;
    }

    private function domainAllowed(string $email): bool
    {
        $allowed = config('groupware.allowed_domains');

        return empty($allowed) || in_array(substr(strrchr($email, '@'), 1), $allowed, true);
    }
}
