<?php

namespace App\Console\Commands;

use App\Services\Backup\DatabaseBackup;
use Illuminate\Console\Command;
use Throwable;

class Backup extends Command
{
    protected $signature = 'groupware:backup';

    protected $description = 'Write a compressed database backup and delete backups past the retention period';

    public function handle(DatabaseBackup $backup): int
    {
        try {
            $file = $backup->create();
        } catch (Throwable $e) {
            $this->error('Backup failed: '.$e->getMessage());

            return self::FAILURE;
        }

        $deleted = $backup->prune();
        $this->info('Backup written: '.$file.' ('.round(filesize($file) / 1024, 1).' KB). Old backups removed: '.$deleted.'.');

        return self::SUCCESS;
    }
}
