<?php

namespace App\Console\Commands;

use App\Models\Account;
use Illuminate\Console\Command;

class AccountsDisable extends Command
{
    protected $signature = 'groupware:accounts:disable {email}';

    protected $description = 'Block an account from syncing (takes effect immediately)';

    public function handle(): int
    {
        $account = Account::where('email', strtolower($this->argument('email')))->first();

        if (! $account) {
            $this->error('Account not found.');

            return self::FAILURE;
        }

        $account->disable();
        $this->info("{$account->email} disabled.");

        return self::SUCCESS;
    }
}
