<?php

namespace App\Console\Commands;

use App\Models\Account;
use Illuminate\Console\Command;

class AccountsAdmin extends Command
{
    protected $signature = 'groupware:accounts:admin {email} {--revoke : Remove admin rights}';

    protected $description = 'Grant (or revoke) access to the web admin panel';

    public function handle(): int
    {
        $account = Account::where('email', strtolower($this->argument('email')))->first();

        if (! $account) {
            $this->error('Account not found. Import it or let the user log in once first.');

            return self::FAILURE;
        }

        $account->update(['is_admin' => ! $this->option('revoke')]);
        $this->info($account->email.($account->is_admin ? ' is now an admin.' : ' is no longer an admin.'));

        return self::SUCCESS;
    }
}
