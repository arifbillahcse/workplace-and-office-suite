<?php

namespace App\Models;

use Database\Factories\AccountFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/**
 * A mailbox user of the groupware server.
 */
#[Fillable(['email', 'display_name', 'is_active', 'last_login_at', 'last_login_ip'])]
class Account extends Model
{
    /** @use HasFactory<AccountFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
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
}
