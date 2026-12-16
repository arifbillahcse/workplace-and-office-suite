<?php

namespace App\Dav;

use App\Models\Account;
use App\Models\AuthLog;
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

    /**
     * @param  string  $username
     * @param  string  $password
     */
    protected function validateUserPass($username, $password): bool
    {
        $email = strtolower(trim((string) $username));
        $password = (string) $password;

        if (! filter_var($email, FILTER_VALIDATE_EMAIL) || ! $this->domainAllowed($email)) {
            return false;
        }

        $account = Account::where('email', $email)->first();

        if ($account && ! $account->is_active) {
            $this->log($email, AuthLog::Disabled);

            return false;
        }

        if (! $account && config('groupware.require_existing_account')) {
            $this->log($email, AuthLog::Failed);

            return false;
        }

        $hash = Cache::get(Account::authCacheKey($email));
        if ($hash && password_verify($password, $hash)) {
            return true;
        }

        $limiterKey = 'davauth-fail:'.$email.'|'.request()->ip();
        if (RateLimiter::tooManyAttempts($limiterKey, (int) config('groupware.max_failed_logins'))) {
            $this->log($email, AuthLog::Throttled);

            return false;
        }

        try {
            $ok = $this->imap->check($email, $password);
        } catch (Throwable $e) {
            Log::warning('IMAP auth unavailable', ['error' => $e->getMessage()]);
            $this->log($email, AuthLog::Unavailable);

            return false;
        }

        if (! $ok) {
            RateLimiter::hit($limiterKey, 900);
            $this->log($email, AuthLog::Failed);

            return false;
        }

        RateLimiter::clear($limiterKey);
        Cache::put(Account::authCacheKey($email), password_hash($password, PASSWORD_DEFAULT), (int) config('groupware.auth_cache_seconds'));

        $account = $this->provisioner->ensure($email);
        $account->update(['last_login_at' => now(), 'last_login_ip' => request()->ip()]);
        $this->log($email, AuthLog::Success);

        return true;
    }

    private function domainAllowed(string $email): bool
    {
        $allowed = config('groupware.allowed_domains');

        return empty($allowed) || in_array(substr(strrchr($email, '@'), 1), $allowed, true);
    }

    private function log(string $email, string $result): void
    {
        AuthLog::create(['email' => $email, 'ip' => request()->ip(), 'result' => $result]);
    }
}
