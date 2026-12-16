<?php

namespace App\Models;

use App\Observers\AccountObserver;
use Database\Factories\AccountFactory;
use Illuminate\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Authenticatable as AuthenticatableContract;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/**
 * A mailbox user of the groupware server. Passwords live on the cPanel
 * mail server only; web sessions are started by MailboxAuthenticator.
 */
#[Fillable(['email', 'display_name', 'department', 'job_title', 'phone', 'in_directory', 'is_active', 'is_admin', 'last_login_at', 'last_login_ip'])]
#[ObservedBy(AccountObserver::class)]
class Account extends Model implements AuthenticatableContract
{
    /** @use HasFactory<AccountFactory> */
    use Authenticatable, HasFactory;

    /**
     * Mirrors the column defaults so a just-created account is already complete.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'is_active' => true,
        'in_directory' => true,
        'is_admin' => false,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'in_directory' => 'boolean',
            'is_admin' => 'boolean',
            'last_login_at' => 'datetime',
        ];
    }

    public function principalUri(): string
    {
        return 'principals/'.$this->email;
    }

    public static function authCacheKey(string $email): string
    {
        return 'davauth:'.hash('sha256', strtolower($email));
    }

    /**
     * Block the account and drop any cached login so it takes effect immediately.
     */
    public function disable(): void
    {
        $this->update(['is_active' => false]);
        Cache::forget(self::authCacheKey($this->email));
    }

    public function enable(): void
    {
        $this->update(['is_active' => true]);
    }

    /**
     * No remember-me tokens: sessions end with the browser or the session lifetime.
     */
    public function getRememberTokenName(): string
    {
        return '';
    }
}
