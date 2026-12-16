<?php

namespace App\Console\Commands;

use App\Models\Account;
use App\Services\Calendars\CalendarSharing;
use Illuminate\Console\Command;
use InvalidArgumentException;

class CalendarsShare extends Command
{
    protected $signature = 'groupware:calendars:share {owner : Email of the calendar owner} {sharees* : Emails to share with}
        {--calendar=personal : Calendar uri}
        {--access=read : read or readwrite}
        {--remove : Stop sharing instead}';

    protected $description = 'Share a user\'s calendar with colleagues (or stop sharing)';

    public function handle(CalendarSharing $sharing): int
    {
        $owner = Account::where('email', strtolower($this->argument('owner')))->first();

        if (! $owner) {
            $this->error('Owner account not found.');

            return self::FAILURE;
        }

        $failed = false;

        foreach ($this->argument('sharees') as $email) {
            $sharee = Account::where('email', strtolower($email))->first();

            if (! $sharee || $sharee->is($owner)) {
                $this->warn("Skipped {$email}: not a different existing account.");
                $failed = true;

                continue;
            }

            try {
                if ($this->option('remove')) {
                    $sharing->unshare($owner->principalUri(), $this->option('calendar'), $sharee);
                    $this->info("Stopped sharing with {$sharee->email}.");
                } else {
                    $sharing->share($owner->principalUri(), $this->option('calendar'), $sharee, $this->option('access'), $owner->display_name);
                    $this->info("Shared with {$sharee->email} ({$this->option('access')}).");
                }
            } catch (InvalidArgumentException $e) {
                $this->error($e->getMessage());

                return self::FAILURE;
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
