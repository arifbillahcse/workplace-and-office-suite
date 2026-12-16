<?php

namespace App\Observers;

use App\Models\Account;
use App\Services\Directory\DirectorySync;

/**
 * Mirrors account changes into the company directory address book.
 */
class AccountObserver
{
    public function __construct(private DirectorySync $directory) {}

    public function saved(Account $account): void
    {
        if ($account->wasRecentlyCreated || $account->wasChanged(['display_name', 'department', 'job_title', 'phone', 'in_directory', 'is_active', 'email'])) {
            $this->directory->syncAccount($account);
        }
    }

    public function deleted(Account $account): void
    {
        $this->directory->syncAccount($account);
    }
}
