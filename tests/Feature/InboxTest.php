<?php

namespace Tests\Feature;

use App\Dav\Provisioner;
use App\Models\Account;
use App\Services\Imap\ImapAuthenticator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Fakes\FakeImapAuthenticator;
use Tests\TestCase;

class InboxTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->instance(ImapAuthenticator::class, new FakeImapAuthenticator(['alice@company.test' => 'secret-pw']));
        $this->inbox->password = 'secret-pw';
        $this->inbox->messages = [
            7 => "From: Bob Smith <bob@company.test>\r\nSubject: Quarterly figures\r\nDate: Wed, 16 Dec 2026 09:30:00 +0000\r\n\r\nThe numbers are attached.\r\n",
            8 => "From: Mallory <m@evil.test>\r\nSubject: Click me\r\nDate: Wed, 16 Dec 2026 10:00:00 +0000\r\nContent-Type: text/html\r\n\r\n<p>Hello</p><script>alert(1)</script><img src=\"https://tracker.test/p.gif\">\r\n",
        ];
        $this->inbox->unseen = [8];
    }

    private function logIn(): void
    {
        $this->post(route('login.store'), ['email' => 'alice@company.test', 'password' => 'secret-pw'])->assertRedirect(route('dashboard'));
    }

    public function test_inbox_lists_newest_messages_after_login(): void
    {
        $this->logIn();

        $this->get('/')->assertOk()->assertSee('1 unread message');
        $this->get(route('inbox.index'))->assertOk()
            ->assertSeeInOrder(['Click me', 'Quarterly figures'])
            ->assertSee('Bob Smith')
            ->assertSee('The numbers are attached.')
            ->assertSee(config('groupware.inbox.webmail_url'));
    }

    public function test_password_is_kept_encrypted_in_the_session_only(): void
    {
        $this->logIn();

        $this->assertStringNotContainsString('secret-pw', json_encode(session()->all()));
        $this->assertStringNotContainsString('secret-pw', json_encode(Account::firstWhere('email', 'alice@company.test')->getAttributes()));

        $this->post(route('logout'));
        $this->assertNull(session('mail_credential'));
    }

    public function test_html_message_is_shown_in_a_sandboxed_frame(): void
    {
        $this->logIn();

        $response = $this->get(route('inbox.show', 8))->assertOk();
        $response->assertSee('sandbox="allow-popups allow-popups-to-escape-sandbox"', false);
        $response->assertDontSee('<script>alert(1)</script>', false);
        $this->assertStringNotContainsString('allow-scripts', $response->getContent());

        $this->get(route('inbox.show', ['uid' => 8, 'view' => 'text']))->assertOk()->assertSee('Hello')->assertDontSee('<iframe', false);
        $this->get(route('inbox.show', 99))->assertNotFound();
    }

    public function test_changed_password_and_server_outage_are_explained(): void
    {
        $this->logIn();

        $this->inbox->down = true;
        $this->get(route('inbox.index'))->assertOk()->assertSee('The mail server did not answer');
        $this->get('/')->assertOk()->assertDontSee('unread');

        $this->inbox->down = false;
        $this->inbox->password = 'changed-elsewhere';
        $this->get(route('inbox.index'))->assertOk()->assertSee('Sign in again to see your mail');
        $this->assertNull(session('mail_credential'));
    }

    public function test_inbox_is_not_available_when_logged_in_without_a_password_or_viewing_as_someone_else(): void
    {
        $alice = Account::firstWhere('email', 'alice@company.test') ?? app(Provisioner::class)->ensure('alice@company.test');
        $this->actingAs($alice)->get(route('inbox.index'))->assertOk()->assertSee('Sign in again to see your mail');

        $admin = app(Provisioner::class)->ensure('admin@company.test');
        $admin->update(['is_admin' => true]);
        $this->actingAs($admin)->post(route('admin.impersonate'), ['email' => 'alice@company.test']);

        $this->get(route('inbox.index'))->assertOk()->assertSee('Not available while viewing another account');
        $this->assertSame([], $this->inbox->calls);
    }
}
