<?php

namespace App\Console\Commands;

use App\Services\Imap\ImapAuthenticator;
use Illuminate\Console\Command;
use Throwable;

class ImapCheck extends Command
{
    protected $signature = 'groupware:imap-check {email}';

    protected $description = 'Phase 0: verify a mailbox login against the cPanel IMAP server (login only, no mail access)';

    public function handle(): int
    {
        $email = $this->argument('email');
        $password = $this->secret("Password for {$email}");

        $this->info('Connecting to '.config('groupware.imap.host').':'.config('groupware.imap.port').' ...');

        try {
            $start = microtime(true);
            $ok = app(ImapAuthenticator::class)->check($email, (string) $password);
            $ms = round((microtime(true) - $start) * 1000);
        } catch (Throwable $e) {
            $this->error('Connection error: '.$e->getMessage());

            return self::FAILURE;
        }

        $ok ? $this->info("Login OK ({$ms} ms)") : $this->error("Login rejected ({$ms} ms)");

        return $ok ? self::SUCCESS : self::FAILURE;
    }
}
