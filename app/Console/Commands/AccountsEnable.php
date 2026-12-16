<?php

namespace App\Console\Commands;

use App\Models\Account;
use Illuminate\Console\Command;

class AccountsEnable extends Command
{
    protected $signature = 'groupware:accounts:enable {email}';

    protected $description = 'Allow a disabled account to sync again';

    public function handle(): int
    {
        $account = Account::where('email', strtolower($this->argument('email')))->first();

        if (! $account) {
            $this->error('Account not found.');

            return self::FAILURE;
        }

        $account->enable();
        $this->info("{$account->email} enabled.");

        return self::SUCCESS;
    }
}
