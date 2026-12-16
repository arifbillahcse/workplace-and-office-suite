<?php

namespace App\Services\Auth;

use App\Dav\Provisioner;
use App\Models\Account;
use App\Models\AuthLog;
use App\Services\Imap\ImapAuthenticator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;

/**
 * The single place where a mailbox login is decided, for both DAV clients and the web interface.
 * Checks domain, account status and rate limits, then the cPanel IMAP server.
 * Passwords are never stored: only a short-lived keyed fingerprint of a successful login is cached.
 */
class MailboxAuthenticator
{
    public function __construct(private ImapAuthenticator $imap, private Provisioner $provisioner) {}

    public function attempt(string $email, string $password, ?string $ip): ?Account
    {
        $email = strtolower(trim($email));

        if (! filter_var($email, FILTER_VALIDATE_EMAIL) || ! $this->domainAllowed($email)) {
            return null;
        }

        $account = Account::where('email', $email)->first();

        if ($account && ! $account->is_active) {
            $this->log($email, $ip, AuthLog::Disabled);

            return null;
        }

        if (! $account && config('groupware.require_existing_account')) {
            $this->log($email, $ip, AuthLog::Failed);

            return null;
        }

        $cached = Cache::get(Account::authCacheKey($email));

        if ($account && is_string($cached) && hash_equals($cached, $this->fingerprint($email, $password))) {
            return $account;
        }

        $limiterKey = 'davauth-fail:'.$email.'|'.$ip;

        if (RateLimiter::tooManyAttempts($limiterKey, (int) config('groupware.max_failed_logins')) || $this->ipIsSpraying($ip)) {
            $this->log($email, $ip, AuthLog::Throttled);

            return null;
        }

        try {
            $valid = $this->imap->check($email, $password);
        } catch (Throwable $e) {
            Log::warning('IMAP auth unavailable', ['error' => $e->getMessage()]);
            $this->log($email, $ip, AuthLog::Unavailable);

            return null;
        }

        if (! $valid) {
            if (RateLimiter::attempts($limiterKey) === 0) {
                RateLimiter::hit($this->ipKey($ip), 900);
            }

            RateLimiter::hit($limiterKey, 900);
            $this->log($email, $ip, AuthLog::Failed);

            return null;
        }

        RateLimiter::clear($limiterKey);
        Cache::put(Account::authCacheKey($email), $this->fingerprint($email, $password), (int) config('groupware.auth_cache_seconds'));

        $account = $this->provisioner->ensure($email);
        $account->update(['last_login_at' => now(), 'last_login_ip' => $ip]);
        $this->log($email, $ip, AuthLog::Success);

        return $account;
    }

    /**
     * What is cached after a successful login: an HMAC keyed with APP_KEY, never the password.
     * Deliberately fast (unlike bcrypt), because every sync request from every device checks it;
     * without APP_KEY a leaked cache entry cannot be used to guess the password.
     */
    private function fingerprint(string $email, string $password): string
    {
        return hash_hmac('sha256', $email."\0".$password, (string) config('app.key'));
    }

    public function isThrottled(string $email, ?string $ip): bool
    {
        return RateLimiter::tooManyAttempts('davauth-fail:'.strtolower(trim($email)).'|'.$ip, (int) config('groupware.max_failed_logins'))
            || $this->ipIsSpraying($ip);
    }

    /**
     * Password spraying: too many *different* mailboxes failing from one IP.
     * Counting distinct mailboxes (not attempts) keeps a phone with an old saved
     * password from locking out a whole office that shares one IP address.
     */
    private function ipIsSpraying(?string $ip): bool
    {
        $limit = (int) config('groupware.max_failed_mailboxes_per_ip');

        return $limit > 0 && RateLimiter::tooManyAttempts($this->ipKey($ip), $limit);
    }

    private function ipKey(?string $ip): string
    {
        return 'davauth-ip:'.$ip;
    }

    private function domainAllowed(string $email): bool
    {
        $allowed = config('groupware.allowed_domains');

        return empty($allowed) || in_array(substr(strrchr($email, '@'), 1), $allowed, true);
    }

    private function log(string $email, ?string $ip, string $result): void
    {
        AuthLog::create(['email' => $email, 'ip' => $ip, 'result' => $result]);
    }
}
