<?php

namespace Tests\Feature;

use App\Dav\Provisioner;
use App\Services\Imap\ImapAuthenticator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\MakesDavRequests;
use Tests\Fakes\FakeImapAuthenticator;
use Tests\TestCase;

class CalendarSharingTest extends TestCase
{
    use MakesDavRequests, RefreshDatabase;

    private const ICS = "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//test//EN\r\nBEGIN:VEVENT\r\nUID:%s\r\nDTSTAMP:20261216T090000Z\r\nDTSTART:20261220T090000Z\r\nSUMMARY:%s\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n";

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->instance(ImapAuthenticator::class, new FakeImapAuthenticator([
            'alice@company.test' => 'pw', 'bob@company.test' => 'pw', 'carol@company.test' => 'pw',
        ]));

        foreach (['alice', 'bob', 'carol'] as $name) {
            app(Provisioner::class)->ensure("{$name}@company.test");
        }
    }

    private function putEvent(string $user, string $url, string $uid, string $summary = 'Meeting'): int
    {
        return $this->dav('PUT', $url, $user, 'pw', sprintf(self::ICS, $uid, $summary), ['Content-Type' => 'text/calendar'])->getStatusCode();
    }

    /**
     * Where a shared calendar appears in the sharee's calendar home.
     */
    private function sharedUrl(string $sharee, string $displayName): string
    {
        $uri = DB::table('calendarinstances')->where('principaluri', 'principals/'.$sharee)->where('displayname', $displayName)->value('uri');
        $this->assertNotNull($uri, "{$sharee} cannot see '{$displayName}'");

        return "/dav/calendars/{$sharee}/{$uri}/";
    }

    public function test_read_only_share_lets_colleague_see_but_not_change_events(): void
    {
        $this->assertSame(201, $this->putEvent('alice@company.test', '/dav/calendars/alice@company.test/personal/e1.ics', 'e1', 'Dentist'));

        $this->artisan('groupware:calendars:share', ['owner' => 'alice@company.test', 'sharees' => ['bob@company.test']])->assertSuccessful();
        $url = $this->sharedUrl('bob@company.test', 'Alice');

        $this->assertStringContainsString('SUMMARY:Dentist', $this->dav('GET', $url.'e1.ics', 'bob@company.test', 'pw')->assertOk()->getContent());
        $this->assertSame(403, $this->putEvent('bob@company.test', $url.'e2.ics', 'e2'));
        $this->dav('GET', '/dav/calendars/alice@company.test/personal/e1.ics', 'carol@company.test', 'pw')->assertStatus(403);
    }

    public function test_readwrite_share_lets_colleague_add_events_the_owner_sees(): void
    {
        $this->artisan('groupware:calendars:share', ['owner' => 'alice@company.test', 'sharees' => ['bob@company.test'], '--access' => 'readwrite'])->assertSuccessful();

        $this->assertSame(201, $this->putEvent('bob@company.test', $this->sharedUrl('bob@company.test', 'Alice').'by-bob.ics', 'by-bob', 'Added by Bob'));

        $this->assertStringContainsString('Added by Bob', $this->dav('GET', '/dav/calendars/alice@company.test/personal/by-bob.ics', 'alice@company.test', 'pw')->getContent());
    }

    public function test_unsharing_removes_access(): void
    {
        $this->artisan('groupware:calendars:share', ['owner' => 'alice@company.test', 'sharees' => ['bob@company.test']])->assertSuccessful();
        $url = $this->sharedUrl('bob@company.test', 'Alice');

        $this->artisan('groupware:calendars:share', ['owner' => 'alice@company.test', 'sharees' => ['bob@company.test'], '--remove' => true])->assertSuccessful();

        $this->assertDatabaseMissing('calendarinstances', ['principaluri' => 'principals/bob@company.test', 'displayname' => 'Alice']);
        $this->dav('PROPFIND', $url, 'bob@company.test', 'pw', headers: ['Depth' => '0'])->assertStatus(404);
    }

    public function test_team_calendar_is_shared_with_members_only(): void
    {
        $this->artisan('groupware:calendars:team', ['name' => 'Sales Team', 'members' => ['alice@company.test', 'bob@company.test']])->assertSuccessful();
        $this->artisan('groupware:calendars:team', ['name' => 'Sales Team', 'members' => ['alice@company.test']])->assertSuccessful();

        $this->assertDatabaseCount('calendars', 4);
        $this->assertSame(201, $this->putEvent('alice@company.test', $this->sharedUrl('alice@company.test', 'Sales Team').'kickoff.ics', 'kickoff', 'Kickoff'));
        $this->assertStringContainsString('Kickoff', $this->dav('GET', $this->sharedUrl('bob@company.test', 'Sales Team').'kickoff.ics', 'bob@company.test', 'pw')->getContent());
        $this->assertDatabaseMissing('calendarinstances', ['principaluri' => 'principals/carol@company.test', 'displayname' => 'Sales Team']);

        $this->artisan('groupware:calendars:list', ['email' => 'bob@company.test'])
            ->expectsOutputToContain('Sales Team')
            ->assertSuccessful();
    }

    public function test_sharing_rejects_unknown_calendar_and_accounts(): void
    {
        $this->artisan('groupware:calendars:share', ['owner' => 'alice@company.test', 'sharees' => ['bob@company.test'], '--calendar' => 'nope'])->assertFailed();
        $this->artisan('groupware:calendars:share', ['owner' => 'alice@company.test', 'sharees' => ['ghost@company.test']])->assertFailed();
        $this->artisan('groupware:calendars:share', ['owner' => 'alice@company.test', 'sharees' => ['bob@company.test'], '--access' => 'admin'])->assertFailed();
    }
}
