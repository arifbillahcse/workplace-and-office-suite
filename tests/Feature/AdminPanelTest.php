<?php

namespace Tests\Feature;

use App\Dav\Provisioner;
use App\Models\Account;
use App\Models\AuthLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class AdminPanelTest extends TestCase
{
    use RefreshDatabase;

    private Account $admin;

    private Account $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = app(Provisioner::class)->ensure('admin@company.test');
        $this->admin->update(['is_admin' => true]);
        $this->user = app(Provisioner::class)->ensure('user@company.test');
    }

    public function test_non_admins_cannot_open_admin_pages(): void
    {
        foreach ([route('admin.accounts.index'), route('admin.teams.index'), route('admin.logs'), route('admin.accounts.edit', $this->user)] as $url) {
            $this->actingAs($this->user)->get($url)->assertForbidden();
        }

        $this->actingAs($this->user)->put(route('admin.accounts.update', $this->admin), ['display_name' => 'x', 'is_admin' => 0])->assertForbidden();
        $this->actingAs($this->user)->get('/')->assertDontSee('Login log');
    }

    public function test_admin_edits_and_disables_an_account(): void
    {
        $this->actingAs($this->admin)->get(route('admin.accounts.index'))->assertOk()->assertSee('user@company.test');

        $this->actingAs($this->admin)->put(route('admin.accounts.update', $this->user), [
            'display_name' => 'User Name', 'department' => 'IT', 'job_title' => 'Engineer', 'phone' => '123',
            'in_directory' => '1', 'is_active' => '0', 'is_admin' => '0',
        ])->assertRedirect(route('admin.accounts.index'));

        $this->user->refresh();
        $this->assertSame('IT', $this->user->department);
        $this->assertFalse($this->user->is_active);
    }

    public function test_admin_cannot_lock_themselves_out(): void
    {
        $this->actingAs($this->admin)->put(route('admin.accounts.update', $this->admin), [
            'display_name' => 'Admin', 'in_directory' => '1', 'is_active' => '1', 'is_admin' => '0',
        ])->assertSessionHasErrors('is_active');

        $this->assertTrue($this->admin->refresh()->is_admin);
    }

    public function test_admin_imports_accounts_from_csv(): void
    {
        $file = UploadedFile::fake()->createWithContent('staff.csv', "email,name,department\nnew@company.test,New Person,Sales\nbad-line\n");

        $this->actingAs($this->admin)->post(route('admin.accounts.import'), ['file' => $file])
            ->assertSessionHas('status', fn (string $status) => str_contains($status, 'Created 1 account(s)') && str_contains($status, 'bad-line'));

        $this->assertDatabaseHas('accounts', ['email' => 'new@company.test', 'department' => 'Sales']);
    }

    public function test_admin_manages_team_calendars(): void
    {
        $this->actingAs($this->admin)->post(route('admin.teams.store'), ['name' => 'Sales Team'])->assertSessionHas('status');
        $this->actingAs($this->admin)->post(route('admin.teams.members.store', 'sales-team'), ['email' => 'user@company.test', 'access' => 'readwrite'])->assertSessionHas('status');

        $this->actingAs($this->admin)->get(route('admin.teams.index'))->assertSee('Sales Team')->assertSee('user@company.test');
        $this->assertDatabaseHas('calendarinstances', ['principaluri' => $this->user->principalUri(), 'displayname' => 'Sales Team', 'access' => 3]);

        $this->actingAs($this->admin)->delete(route('admin.teams.members.destroy', 'sales-team'), ['email' => 'user@company.test'])->assertSessionHas('status');
        $this->assertDatabaseMissing('calendarinstances', ['principaluri' => $this->user->principalUri(), 'displayname' => 'Sales Team']);

        $this->actingAs($this->admin)->post(route('admin.teams.members.store', 'no-such-team'), ['email' => 'user@company.test', 'access' => 'read'])->assertNotFound();
    }

    public function test_admin_filters_the_login_log(): void
    {
        AuthLog::create(['email' => 'user@company.test', 'ip' => '1.2.3.4', 'result' => AuthLog::Failed]);
        AuthLog::create(['email' => 'other@company.test', 'ip' => '5.6.7.8', 'result' => AuthLog::Success]);

        $this->actingAs($this->admin)->get(route('admin.logs', ['result' => 'failed']))
            ->assertOk()->assertSee('user@company.test')->assertDontSee('other@company.test');
    }

    public function test_admin_command_grants_access(): void
    {
        $this->artisan('groupware:accounts:admin', ['email' => 'user@company.test'])->assertSuccessful();
        $this->assertTrue($this->user->refresh()->is_admin);

        $this->artisan('groupware:accounts:admin', ['email' => 'user@company.test', '--revoke' => true])->assertSuccessful();
        $this->assertFalse($this->user->refresh()->is_admin);
    }
}
