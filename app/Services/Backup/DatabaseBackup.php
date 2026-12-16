<?php

namespace App\Services\Backup;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use RuntimeException;

/**
 * Compressed backups of the groupware database (all calendars, contacts, accounts,
 * shares and logs). Mail is not included: it stays on the cPanel server.
 */
class DatabaseBackup
{
    public function create(): string
    {
        $directory = $this->directory();
        File::ensureDirectoryExists($directory, 0700);

        $driver = $this->driver();
        $extension = ($driver === 'sqlite' ? 'sqlite' : 'sql').'.gz';
        $stamp = now()->format('Ymd-His');
        $target = $directory."/groupware-{$stamp}.{$extension}";

        for ($n = 2; file_exists($target); $n++) {
            $target = $directory."/groupware-{$stamp}-{$n}.{$extension}";
        }
        $raw = tempnam($directory, 'raw');

        try {
            match ($driver) {
                'sqlite' => DB::statement('VACUUM INTO ?', [$this->prepareTarget($raw)]),
                'mysql' => $this->run(['mysqldump', '--single-transaction', '--quick', '--routines', '--no-tablespaces', ...$this->mysqlConnectionArgs(), $this->config('database')], ['MYSQL_PWD' => $this->config('password')], $raw),
                'pgsql' => $this->run(['pg_dump', '--clean', '--if-exists', '--no-owner', '-h', $this->config('host'), '-p', (string) $this->config('port'), '-U', $this->config('username'), $this->config('database')], ['PGPASSWORD' => $this->config('password')], $raw),
            };

            $this->gzip($raw, $target);
        } finally {
            File::delete($raw);
        }

        chmod($target, 0600);

        return $target;
    }

    public function restore(string $file): void
    {
        if (! is_readable($file) || ! str_ends_with($file, '.gz')) {
            throw new RuntimeException("Not a readable .gz backup: {$file}");
        }

        $raw = tempnam(dirname($file), 'restore');

        try {
            $this->gunzip($file, $raw);

            match ($this->driver()) {
                'sqlite' => $this->restoreSqlite($raw),
                'mysql' => $this->run(['mysql', ...$this->mysqlConnectionArgs(), $this->config('database')], ['MYSQL_PWD' => $this->config('password')], input: $raw),
                'pgsql' => $this->run(['psql', '--quiet', '-v', 'ON_ERROR_STOP=1', '-h', $this->config('host'), '-p', (string) $this->config('port'), '-U', $this->config('username'), $this->config('database')], ['PGPASSWORD' => $this->config('password')], input: $raw),
            };
        } finally {
            File::delete($raw);
            DB::purge();
        }
    }

    /**
     * Delete backups older than the retention period.
     */
    public function prune(): int
    {
        $cutoff = now()->subDays((int) config('groupware.backup.keep_days'))->getTimestamp();
        $deleted = 0;

        foreach (File::glob($this->directory().'/groupware-*.gz') as $file) {
            if (filemtime($file) < $cutoff) {
                File::delete($file);
                $deleted++;
            }
        }

        return $deleted;
    }

    public function directory(): string
    {
        return rtrim((string) config('groupware.backup.path'), '/');
    }

    private function restoreSqlite(string $raw): void
    {
        $header = file_get_contents($raw, length: 16);

        if ($header !== "SQLite format 3\0") {
            throw new RuntimeException('Backup is not an SQLite database.');
        }

        $database = $this->config('database');
        DB::disconnect();
        File::copy($raw, $database);
    }

    /**
     * VACUUM INTO refuses to overwrite an existing file.
     */
    private function prepareTarget(string $path): string
    {
        File::delete($path);

        return $path;
    }

    /**
     * @param  array<int, string>  $command
     * @param  array<string, ?string>  $env
     */
    private function run(array $command, array $env, ?string $output = null, ?string $input = null): void
    {
        $process = Process::timeout(3600)->env(array_filter($env, fn ($value) => $value !== null && $value !== ''));

        if ($input !== null) {
            $process = $process->input(fopen($input, 'r'));
        }

        $result = $process->run($command, $output === null ? null : function (string $type, string $buffer) use ($output) {
            if ($type === 'out') {
                file_put_contents($output, $buffer, FILE_APPEND);
            }
        });

        if ($result->failed()) {
            throw new RuntimeException($command[0].' failed: '.trim($result->errorOutput()));
        }
    }

    /**
     * @return array<int, string>
     */
    private function mysqlConnectionArgs(): array
    {
        return array_values(array_filter([
            '-h', $this->config('host'),
            '-P', (string) $this->config('port'),
            '-u', $this->config('username'),
        ], fn ($value) => $value !== null && $value !== ''));
    }

    private function gzip(string $source, string $target): void
    {
        $in = fopen($source, 'rb');
        $out = gzopen($target, 'wb6');

        while (! feof($in)) {
            gzwrite($out, fread($in, 1048576));
        }

        fclose($in);
        gzclose($out);
    }

    private function gunzip(string $source, string $target): void
    {
        $in = gzopen($source, 'rb');
        $out = fopen($target, 'wb');

        while (! gzeof($in)) {
            $chunk = gzread($in, 1048576);

            if ($chunk === false) {
                throw new RuntimeException('Backup file is corrupt.');
            }
            fwrite($out, $chunk);
        }

        gzclose($in);
        fclose($out);
    }

    private function driver(): string
    {
        return match ($driver = DB::connection()->getDriverName()) {
            'mysql', 'mariadb' => 'mysql',
            'sqlite', 'pgsql' => $driver,
            default => throw new RuntimeException("Backups are not supported for {$driver}"),
        };
    }

    private function config(string $key): mixed
    {
        return DB::connection()->getConfig($key);
    }
}
