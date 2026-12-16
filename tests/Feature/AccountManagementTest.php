<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\AuthLog;
use App\Services\Imap\ImapAuthenticator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesDavRequests;
use Tests\Fakes\FakeImapAuthenticator;
use Tests\TestCase;

class AccountManagementTest extends TestCase
{
    use MakesDavRequests, RefreshDatabase;

    private FakeImapAuthenticator $imap;

    protected function setUp(): void
    {
        parent::setUp();

        $this->imap = new FakeImapAuthenticator(['alice@company.test' => 'pw']);
        $this->app->instance(ImapAuthenticator::class, $this->imap);
    }

    private function login(string $pass = 'pw', string $user = 'alice@company.test')
    {
        return $this->dav('PROPFIND', '/dav/', $user, $pass, headers: ['Depth' => '0']);
    }

    public function test_successful_login_records_last_login_and_audit_entry(): void
    {
        $this->login()->assertStatus(207);

        $this->assertNotNull(Account::firstWhere('email', 'alice@company.test')->last_login_at);
        $this->assertDatabaseHas('auth_logs', ['email' => 'alice@company.test', 'result' => AuthLog::Success]);
    }

    public function test_disabling_blocks_access_immediately_despite_cached_login(): void
    {
        $this->login()->assertStatus(207);

        $this->artisan('groupware:accounts:disable', ['email' => 'alice@company.test'])->assertSuccessful();

        $this->login()->assertStatus(401);
        $this->assertDatabaseHas('auth_logs', ['result' => AuthLog::Disabled]);

        $this->artisan('groupware:accounts:enable', ['email' => 'alice@company.test'])->assertSuccessful();
        $this->login()->assertStatus(207);
    }

    public function test_repeated_failures_are_throttled(): void
    {
        config(['groupware.max_failed_logins' => 3]);

        foreach (range(1, 3) as $i) {
            $this->login('bad')->assertStatus(401);
        }

        $this->login()->assertStatus(401);
        $this->assertSame(3, $this->imap->calls);
        $this->assertDatabaseHas('auth_logs', ['result' => AuthLog::Throttled]);
    }

    public function test_cached_users_keep_working_when_imap_is_down(): void
    {
        $this->login()->assertStatus(207);
        $this->imap->down = true;

        $this->login()->assertStatus(207);
        $this->login('other')->assertStatus(401);
        $this->assertDatabaseHas('auth_logs', ['result' => AuthLog::Unavailable]);
    }

    public function test_unknown_accounts_are_rejected_when_preregistration_is_required(): void
    {
        config(['groupware.require_existing_account' => true]);

        $this->login()->assertStatus(401);
        $this->assertSame(0, $this->imap->calls);

        Account::factory()->create(['email' => 'alice@company.test']);
        $this->login()->assertStatus(207);
    }

    public function test_disallowed_domains_are_rejected(): void
    {
        config(['groupware.allowed_domains' => ['other.test']]);

        $this->login()->assertStatus(401);
        $this->assertSame(0, $this->imap->calls);
    }

    public function test_import_creates_accounts_and_is_idempotent(): void
    {
        $csv = tempnam(sys_get_temp_dir(), 'acc');
        file_put_contents($csv, "email,name\njohn.smith@company.test,John Smith\nJANE@company.test\nnot-an-email\n");

        $this->artisan('groupware:accounts:import', ['file' => $csv])
            ->expectsOutputToContain('Created 2 account(s)')
            ->assertSuccessful();

        $this->assertDatabaseHas('accounts', ['email' => 'jane@company.test', 'display_name' => 'Jane']);
        $this->assertDatabaseHas('principals', ['uri' => 'principals/john.smith@company.test', 'displayname' => 'John Smith']);
        $this->assertDatabaseCount('calendarinstances', 2);

        $this->artisan('groupware:accounts:import', ['file' => $csv])->expectsOutputToContain('Created 0 account(s)');
        $this->assertDatabaseCount('calendarinstances', 2);

        unlink($csv);
    }

    public function test_old_audit_entries_are_pruned(): void
    {
        AuthLog::create(['email' => 'a@company.test', 'result' => AuthLog::Success])->forceFill(['created_at' => now()->subDays(91)])->save();
        AuthLog::create(['email' => 'b@company.test', 'result' => AuthLog::Success]);

        $this->artisan('model:prune', ['--model' => [AuthLog::class]])->assertSuccessful();

        $this->assertDatabaseCount('auth_logs', 1);
    }

    public function test_password_spraying_from_one_ip_is_blocked(): void
    {
        config(['groupware.max_failed_mailboxes_per_ip' => 3]);

        foreach (['a', 'b', 'c'] as $name) {
            $this->login('guess', "{$name}@company.test")->assertStatus(401);
        }

        $this->login()->assertStatus(401);
        $this->assertSame(3, $this->imap->calls, 'The 4th mailbox is refused without asking IMAP');
    }

    public function test_one_stale_device_does_not_block_its_office_ip(): void
    {
        config(['groupware.max_failed_mailboxes_per_ip' => 3, 'groupware.max_failed_logins' => 100]);

        foreach (range(1, 10) as $attempt) {
            $this->login('old-password', 'bob@company.test')->assertStatus(401);
        }

        $this->login()->assertStatus(207);
    }
}
