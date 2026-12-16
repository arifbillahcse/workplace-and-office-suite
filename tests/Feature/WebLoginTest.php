<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Services\Imap\ImapAuthenticator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Fakes\FakeImapAuthenticator;
use Tests\TestCase;

class WebLoginTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->instance(ImapAuthenticator::class, new FakeImapAuthenticator(['alice@company.test' => 'pw']));
    }

    public function test_guests_are_sent_to_login(): void
    {
        $this->get('/')->assertRedirect(route('login'));
        $this->get(route('login'))->assertOk()->assertSee('Log in');
    }

    public function test_mailbox_credentials_log_in_and_provision_the_account(): void
    {
        $this->post(route('login.store'), ['email' => 'Alice@company.test', 'password' => 'pw'])->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs(Account::firstWhere('email', 'alice@company.test'));
        $this->get('/')->assertOk()->assertSee('/dav/', false);
    }

    public function test_wrong_password_is_rejected(): void
    {
        $this->from(route('login'))->post(route('login.store'), ['email' => 'alice@company.test', 'password' => 'bad'])
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors(['email' => 'Email or password is incorrect.']);

        $this->assertGuest();
    }

    public function test_disabled_account_is_logged_out_on_next_request(): void
    {
        $account = Account::factory()->create();
        $this->actingAs($account)->get('/')->assertOk();

        $account->disable();

        $this->get('/')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_logout(): void
    {
        $this->actingAs(Account::factory()->create())->post(route('logout'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_pages_send_security_headers(): void
    {
        $response = $this->get(route('login'));

        $this->assertStringContainsString("script-src 'self'", $response->headers->get('Content-Security-Policy'));
        $this->assertStringContainsString("frame-ancestors 'none'", $response->headers->get('Content-Security-Policy'));
        $response->assertHeader('X-Frame-Options', 'DENY')->assertHeader('X-Content-Type-Options', 'nosniff');
    }
}
