<?php

namespace App\Console\Commands;

use App\Models\Account;
use Illuminate\Console\Command;

class AccountsUpdate extends Command
{
    protected $signature = 'groupware:accounts:update {email}
        {--name= : Display name}
        {--department= : Department}
        {--title= : Job title}
        {--phone= : Work phone}
        {--hide : Hide from the company directory}
        {--show : Show in the company directory}';

    protected $description = 'Update an account\'s directory details (changes reach the company address book immediately)';

    public function handle(): int
    {
        $account = Account::where('email', strtolower($this->argument('email')))->first();

        if (! $account) {
            $this->error('Account not found.');

            return self::FAILURE;
        }

        $changes = array_filter([
            'display_name' => $this->option('name'),
            'department' => $this->option('department'),
            'job_title' => $this->option('title'),
            'phone' => $this->option('phone'),
        ], fn ($value) => $value !== null);

        if ($this->option('hide') || $this->option('show')) {
            $changes['in_directory'] = (bool) $this->option('show');
        }

        $account->update($changes);
        $this->info("{$account->email} updated.");

        return self::SUCCESS;
    }
}
