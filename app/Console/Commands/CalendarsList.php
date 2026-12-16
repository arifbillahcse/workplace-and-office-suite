<?php

namespace App\Console\Commands;

use App\Models\Account;
use App\Services\Calendars\CalendarSharing;
use Illuminate\Console\Command;

class CalendarsList extends Command
{
    protected $signature = 'groupware:calendars:list {email}';

    protected $description = 'List the calendars a user can see, including shared and team calendars';

    public function handle(CalendarSharing $sharing): int
    {
        $account = Account::where('email', strtolower($this->argument('email')))->first();

        if (! $account) {
            $this->error('Account not found.');

            return self::FAILURE;
        }

        $this->table(['Name', 'Uri', 'Access', 'Owner'], array_map(
            fn (array $calendar) => [$calendar['name'], $calendar['uri'], $calendar['access'], $calendar['owner']],
            $sharing->calendarsFor($account),
        ));

        return self::SUCCESS;
    }
}
