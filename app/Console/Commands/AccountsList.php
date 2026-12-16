<?php

namespace App\Console\Commands;

use App\Models\Account;
use Illuminate\Console\Command;

class AccountsList extends Command
{
    protected $signature = 'groupware:accounts:list {--disabled : Only show disabled accounts}';

    protected $description = 'List groupware accounts with status and last login';

    public function handle(): int
    {
        $accounts = Account::query()
            ->when($this->option('disabled'), fn ($q) => $q->where('is_active', false))
            ->orderBy('email')
            ->get();

        $this->table(['Email', 'Name', 'Active', 'Last login', 'Last IP'], $accounts->map(fn (Account $a) => [
            $a->email,
            $a->display_name,
            $a->is_active ? 'yes' : 'NO',
            $a->last_login_at?->toDateTimeString() ?? 'never',
            $a->last_login_ip ?? '',
        ]));

        $this->line($accounts->count().' account(s)');

        return self::SUCCESS;
    }
}
