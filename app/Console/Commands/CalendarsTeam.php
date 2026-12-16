<?php

namespace App\Console\Commands;

use App\Models\Account;
use App\Services\Calendars\CalendarSharing;
use Illuminate\Console\Command;
use InvalidArgumentException;

class CalendarsTeam extends Command
{
    protected $signature = 'groupware:calendars:team {name : e.g. "Sales Team"} {members* : Member emails}
        {--access=readwrite : read or readwrite}
        {--remove : Remove these members instead}';

    protected $description = 'Create a team calendar (if needed) and add or remove members';

    public function handle(CalendarSharing $sharing): int
    {
        try {
            $uri = $sharing->ensureTeamCalendar($this->argument('name'));
        } catch (InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $failed = false;

        foreach ($this->argument('members') as $email) {
            $member = Account::where('email', strtolower($email))->first();

            if (! $member) {
                $this->warn("Skipped {$email}: account not found.");
                $failed = true;

                continue;
            }

            try {
                if ($this->option('remove')) {
                    $sharing->unshare(CalendarSharing::TeamPrincipalUri, $uri, $member);
                } else {
                    $sharing->share(CalendarSharing::TeamPrincipalUri, $uri, $member, $this->option('access'));
                }
            } catch (InvalidArgumentException $e) {
                $this->error($e->getMessage());

                return self::FAILURE;
            }
        }

        $this->info(($this->option('remove') ? 'Removed members from' : 'Updated').' team calendar "'.$this->argument('name').'".');

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
