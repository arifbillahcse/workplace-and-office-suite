<?php

namespace App\Console\Commands;

use App\Services\Directory\DirectorySync as Directory;
use Illuminate\Console\Command;

class DirectorySync extends Command
{
    protected $signature = 'groupware:directory:sync';

    protected $description = 'Rebuild the shared company address book from the accounts table';

    public function handle(Directory $directory): int
    {
        $result = $directory->syncAll();
        $this->info("Directory synced: {$result['synced']} account(s) checked, {$result['removed']} stale card(s) removed.");

        return self::SUCCESS;
    }
}
