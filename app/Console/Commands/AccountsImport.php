<?php

namespace App\Console\Commands;

use App\Services\Accounts\AccountImporter;
use Illuminate\Console\Command;

class AccountsImport extends Command
{
    protected $signature = 'groupware:accounts:import {file : CSV columns: email[,name,department,title,phone]}';

    protected $description = 'Create accounts with a default calendar and address book for each mailbox';

    public function handle(AccountImporter $importer): int
    {
        $file = $this->argument('file');

        if (! is_readable($file)) {
            $this->error("Cannot read {$file}");

            return self::FAILURE;
        }

        $result = $importer->import($file);

        foreach ($result['invalid'] as $line) {
            $this->warn("Skipped invalid line: {$line}");
        }

        $this->info("Created {$result['created']} account(s), skipped {$result['skipped']}.");

        return self::SUCCESS;
    }
}
