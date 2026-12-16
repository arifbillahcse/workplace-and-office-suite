<?php

namespace App\Console\Commands;

use App\Dav\Provisioner;
use Illuminate\Console\Command;

class AccountsImport extends Command
{
    protected $signature = 'groupware:accounts:import {file : CSV columns: email[,name,department,title,phone]}';

    protected $description = 'Create accounts with a default calendar and address book for each mailbox';

    public function handle(Provisioner $provisioner): int
    {
        $file = $this->argument('file');

        if (! is_readable($file)) {
            $this->error("Cannot read {$file}");

            return self::FAILURE;
        }

        $handle = fopen($file, 'r');
        $created = $skipped = 0;

        while (($row = fgetcsv($handle, escape: '')) !== false) {
            $email = strtolower(trim((string) ($row[0] ?? '')));

            if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                if ($email !== '' && $email !== 'email') {
                    $this->warn("Skipped invalid line: {$email}");
                }
                $skipped++;

                continue;
            }

            $account = $provisioner->ensure($email, trim((string) ($row[1] ?? '')) ?: null);
            $wasCreated = $account->wasRecentlyCreated;

            $details = array_filter([
                'department' => trim((string) ($row[2] ?? '')),
                'job_title' => trim((string) ($row[3] ?? '')),
                'phone' => trim((string) ($row[4] ?? '')),
            ]);

            if ($details) {
                $account->update($details);
            }

            $wasCreated ? $created++ : $skipped++;
        }

        fclose($handle);
        $this->info("Created {$created} account(s), skipped {$skipped}.");

        return self::SUCCESS;
    }
}
