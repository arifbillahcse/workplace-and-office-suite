<?php

namespace Tests\Feature;

use App\Services\Imap\ImapAuthenticator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Fakes\FakeImapAuthenticator;
use Tests\TestCase;

class HealthCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_passes_when_services_respond(): void
    {
        $this->app->instance(ImapAuthenticator::class, new FakeImapAuthenticator);

        $this->artisan('groupware:health')->expectsOutputToContain('reachable')->assertSuccessful();
    }

    public function test_fails_when_imap_is_down(): void
    {
        $imap = new FakeImapAuthenticator;
        $imap->down = true;
        $this->app->instance(ImapAuthenticator::class, $imap);

        $this->artisan('groupware:health')->expectsOutputToContain('FAIL IMAP connect failed')->assertFailed();
    }

    public function test_warns_about_unsafe_production_settings(): void
    {
        $this->app->instance(ImapAuthenticator::class, new FakeImapAuthenticator);
        config(['app.debug' => true]);

        $this->artisan('groupware:health')->expectsOutputToContain('APP_DEBUG is on')->assertSuccessful();
    }
}
