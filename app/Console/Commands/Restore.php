<?php

namespace App\Console\Commands;

use App\Services\Backup\DatabaseBackup;
use Illuminate\Console\Command;
use Throwable;

class Restore extends Command
{
    protected $signature = 'groupware:restore {file : Path to a groupware-*.gz backup} {--force : Do not ask for confirmation}';

    protected $description = 'Replace the database with a backup (a safety backup of the current data is taken first)';

    public function handle(DatabaseBackup $backup): int
    {
        $file = $this->argument('file');

        if (! $this->option('force') && ! $this->confirm("This REPLACES all calendars, contacts and accounts with {$file}. Continue?")) {
            return self::FAILURE;
        }

        try {
            $safety = $backup->create();
            $this->line("Safety backup of current data: {$safety}");

            $backup->restore($file);
        } catch (Throwable $e) {
            $this->error('Restore failed: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->info('Restore complete. Run "php artisan cache:clear" and restart the queue worker.');

        return self::SUCCESS;
    }
}
