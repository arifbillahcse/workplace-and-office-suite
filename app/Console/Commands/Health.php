<?php

namespace App\Console\Commands;

use App\Services\Imap\ImapAuthenticator;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

class Health extends Command
{
    protected $signature = 'groupware:health';

    protected $description = 'Check database, cache, IMAP, queue, disk and production settings (exit code 1 if anything fails)';

    public function handle(ImapAuthenticator $imap): int
    {
        $checks = [
            'Database' => fn () => DB::select('select 1') ? 'ok' : 'FAIL no answer',
            'Cache' => function () {
                Cache::put('health-check', 'ok', 10);

                return Cache::get('health-check') === 'ok' ? 'ok ('.config('cache.default').')' : 'FAIL read-back';
            },
            'IMAP server' => function () use ($imap) {
                $imap->check('health-check@invalid.invalid', 'x');

                return 'reachable ('.config('groupware.imap.host').')';
            },
            'Queue backlog' => function () {
                if (config('queue.default') !== 'database') {
                    return 'ok ('.config('queue.default').')';
                }
                $pending = DB::table('jobs')->count();
                $failed = DB::table('failed_jobs')->count();

                return $pending > 100 || $failed > 0 ? "WARN {$pending} pending, {$failed} failed" : "ok ({$pending} pending)";
            },
            'Disk space' => function () {
                $free = disk_free_space(storage_path());
                $total = disk_total_space(storage_path());

                return $free / $total < 0.1 ? 'WARN '.round($free / 1073741824, 1).' GB free' : 'ok ('.round($free / 1073741824, 1).' GB free)';
            },
            'Production settings' => function () {
                $problems = array_keys(array_filter([
                    'APP_DEBUG is on' => config('app.debug'),
                    'APP_URL is not https' => ! str_starts_with((string) config('app.url'), 'https://'),
                    'mail is not sent (MAIL_MAILER=log)' => config('mail.default') === 'log' && config('groupware.invitations.email_enabled'),
                    'IMAP certificate not verified' => ! config('groupware.imap.verify_peer'),
                ]));

                return $problems ? 'WARN '.implode('; ', $problems) : 'ok';
            },
        ];

        $failed = false;
        $rows = [];

        foreach ($checks as $name => $check) {
            try {
                $result = $check();
            } catch (Throwable $e) {
                $result = 'FAIL '.$e->getMessage();
            }

            $failed = $failed || str_starts_with($result, 'FAIL');
            $rows[] = [$name, $result];
        }

        $this->table(['Check', 'Result'], $rows);

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
