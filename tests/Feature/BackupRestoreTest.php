<?php

namespace Tests\Feature;

use App\Dav\Provisioner;
use App\Models\Account;
use Illuminate\Database\Connection;
use Illuminate\Database\DatabaseManager;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

class BackupRestoreTest extends TestCase
{
    private string $workDir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->workDir = sys_get_temp_dir().'/groupware-backup-test-'.uniqid();
        File::ensureDirectoryExists($this->workDir);
        touch($this->workDir.'/db.sqlite');

        config([
            'database.connections.sqlite.database' => $this->workDir.'/db.sqlite',
            'groupware.backup.path' => $this->workDir.'/backups',
            'groupware.backup.keep_days' => 14,
        ]);
        DB::purge('sqlite');
        Artisan::call('migrate', ['--force' => true]);
    }

    protected function tearDown(): void
    {
        DB::disconnect('sqlite');
        File::deleteDirectory($this->workDir);

        parent::tearDown();
    }

    public function test_backup_and_restore_round_trip(): void
    {
        app(Provisioner::class)->ensure('keep@company.test', 'Keep Me');

        $this->artisan('groupware:backup')->expectsOutputToContain('Backup written')->assertSuccessful();
        $backup = File::glob($this->workDir.'/backups/groupware-*.sqlite.gz')[0];
        $this->assertSame('600', substr(sprintf('%o', fileperms($backup)), -3), 'Backups are readable by the owner only');

        Account::where('email', 'keep@company.test')->delete();
        app(Provisioner::class)->ensure('after-backup@company.test');

        $this->artisan('groupware:restore', ['file' => $backup, '--force' => true])->assertSuccessful();

        $this->assertTrue(Account::where('email', 'keep@company.test')->exists());
        $this->assertFalse(Account::where('email', 'after-backup@company.test')->exists());
        $this->assertTrue(DB::table('principals')->where('uri', 'principals/keep@company.test')->exists());
        $this->assertCount(2, File::glob($this->workDir.'/backups/groupware-*.gz'), 'A safety backup was taken before restoring');
    }

    public function test_restore_rejects_a_file_that_is_not_a_backup(): void
    {
        File::ensureDirectoryExists($this->workDir.'/backups');
        $bogus = $this->workDir.'/backups/bogus.gz';
        file_put_contents($bogus, gzencode('DROP TABLE accounts;'));
        app(Provisioner::class)->ensure('still-here@company.test');

        $this->artisan('groupware:restore', ['file' => $bogus, '--force' => true])
            ->expectsOutputToContain('not an SQLite database')
            ->assertFailed();

        $this->assertTrue(Account::where('email', 'still-here@company.test')->exists());
    }

    public function test_old_backups_are_pruned(): void
    {
        File::ensureDirectoryExists($this->workDir.'/backups');
        $old = $this->workDir.'/backups/groupware-20200101-000000.sqlite.gz';
        file_put_contents($old, 'x');
        touch($old, now()->subDays(30)->getTimestamp());

        $this->artisan('groupware:backup')->expectsOutputToContain('Old backups removed: 1')->assertSuccessful();
        $this->assertFileDoesNotExist($old);
    }

    public function test_mariadb_backup_uses_mysqldump_without_password_on_the_command_line(): void
    {
        Process::fake(['*' => Process::result(output: "-- dump\n")]);
        config(['database.connections.mariadb' => [
            'driver' => 'mariadb', 'host' => 'db.internal', 'port' => 3306, 'database' => 'groupware',
            'username' => 'gw', 'password' => 's3cret-pw', 'prefix' => '',
        ], 'database.default' => 'mariadb']);

        $this->mock(DatabaseManager::class)->makePartial();
        $connection = \Mockery::mock(Connection::class);
        $connection->shouldReceive('getDriverName')->andReturn('mariadb');
        $connection->shouldReceive('getConfig')->andReturnUsing(fn (string $key) => config("database.connections.mariadb.{$key}"));
        DB::shouldReceive('connection')->andReturn($connection);
        DB::shouldReceive('disconnect', 'purge');

        $this->artisan('groupware:backup')->assertSuccessful();

        Process::assertRan(function (PendingProcess $process) {
            $command = implode(' ', (array) $process->command);

            return str_starts_with($command, 'mysqldump --single-transaction')
                && str_contains($command, '-h db.internal')
                && str_ends_with($command, 'groupware')
                && ! str_contains($command, 's3cret-pw')
                && $process->environment['MYSQL_PWD'] === 's3cret-pw';
        });
    }
}
