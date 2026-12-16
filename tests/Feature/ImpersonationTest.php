<?php

namespace Tests\Feature;

use App\Dav\Provisioner;
use App\Models\Account;
use App\Models\AuthLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ImpersonationTest extends TestCase
{
    use RefreshDatabase;

    private Account $admin;

    private Account $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = app(Provisioner::class)->ensure('admin@company.test');
        $this->admin->update(['is_admin' => true]);
        $this->user = app(Provisioner::class)->ensure('user@company.test', 'Una User');
    }

    public function test_admin_opens_an_account_and_returns(): void
    {
        $this->actingAs($this->admin)->get('/')->assertSee('switch-accounts')->assertSee('user@company.test');

        $this->actingAs($this->admin)->post(route('admin.impersonate'), ['email' => 'USER@company.test'])->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($this->user);
        $this->assertDatabaseHas('auth_logs', ['email' => 'user@company.test', 'result' => AuthLog::Impersonated, 'actor' => 'admin@company.test']);

        $this->get(route('calendar.index'))->assertOk()->assertSee('You are viewing the portal as')->assertDontSee('switch-accounts');

        $this->delete(route('impersonate.stop'))->assertRedirect(route('admin.accounts.index'));
        $this->assertAuthenticatedAs($this->admin);
        $this->get(route('admin.accounts.index'))->assertOk()->assertDontSee('You are viewing the portal as');
    }

    public function test_admin_rights_are_suspended_while_viewing_as_another_admin(): void
    {
        $otherAdmin = app(Provisioner::class)->ensure('boss@company.test');
        $otherAdmin->update(['is_admin' => true]);

        $this->actingAs($this->admin)->post(route('admin.impersonate'), ['email' => 'boss@company.test']);

        $this->assertAuthenticatedAs($otherAdmin);
        $this->get(route('admin.accounts.index'))->assertForbidden();
        $this->post(route('admin.impersonate'), ['email' => 'user@company.test'])->assertForbidden();
    }

    public function test_only_admins_can_open_active_accounts_other_than_their_own(): void
    {
        $this->actingAs($this->user)->post(route('admin.impersonate'), ['email' => 'admin@company.test'])->assertForbidden();
        $this->actingAs($this->user)->get('/')->assertDontSee('switch-accounts');

        $this->user->disable();
        $this->actingAs($this->admin)->post(route('admin.impersonate'), ['email' => 'user@company.test'])->assertSessionHasErrors('email');
        $this->actingAs($this->admin)->post(route('admin.impersonate'), ['email' => 'admin@company.test'])->assertSessionHasErrors('email');
        $this->assertAuthenticatedAs($this->admin);
    }

    public function test_returning_fails_closed_if_the_admin_lost_their_rights(): void
    {
        $this->actingAs($this->admin)->post(route('admin.impersonate'), ['email' => 'user@company.test']);
        $this->admin->update(['is_admin' => false]);

        $this->delete(route('impersonate.stop'))->assertRedirect(route('login'));
        $this->assertGuest();
    }
}
