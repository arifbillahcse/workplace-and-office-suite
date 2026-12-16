<?php

namespace Tests\Feature;

use App\Services\Imap\ImapAuthenticator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesDavRequests;
use Tests\Fakes\FakeImapAuthenticator;
use Tests\TestCase;

class DavSyncTest extends TestCase
{
    use MakesDavRequests, RefreshDatabase;

    private const USER = 'alice@company.test';

    private const PASS = 's3cret';

    private FakeImapAuthenticator $imap;

    protected function setUp(): void
    {
        parent::setUp();

        $this->imap = new FakeImapAuthenticator([self::USER => self::PASS]);
        $this->app->instance(ImapAuthenticator::class, $this->imap);
    }

    public function test_wrong_password_is_rejected(): void
    {
        $this->dav('PROPFIND', '/dav/', self::USER, 'wrong', headers: ['Depth' => '0'])->assertStatus(401);
        $this->assertDatabaseCount('principals', 0);
    }

    public function test_first_login_provisions_calendar_and_addressbook(): void
    {
        $this->dav('PROPFIND', '/dav/calendars/'.self::USER.'/', self::USER, self::PASS, headers: ['Depth' => '1'])->assertStatus(207);

        $this->assertDatabaseHas('accounts', ['email' => self::USER, 'display_name' => 'Alice']);
        $this->assertDatabaseHas('principals', ['uri' => 'principals/'.self::USER]);
        $this->assertDatabaseHas('calendarinstances', ['uri' => 'personal']);
        $this->assertDatabaseHas('addressbooks', ['uri' => 'contacts']);
    }

    public function test_successful_login_is_cached(): void
    {
        $this->dav('PROPFIND', '/dav/', self::USER, self::PASS, headers: ['Depth' => '0'])->assertStatus(207);
        $this->dav('PROPFIND', '/dav/', self::USER, self::PASS, headers: ['Depth' => '0'])->assertStatus(207);

        $this->assertSame(1, $this->imap->calls);
    }

    public function test_event_round_trip(): void
    {
        $ics = "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//test//EN\r\nBEGIN:VEVENT\r\nUID:evt-1\r\nDTSTAMP:20261216T090000Z\r\nDTSTART:20261220T090000Z\r\nDTEND:20261220T100000Z\r\nSUMMARY:Team meeting\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n";
        $url = '/dav/calendars/'.self::USER.'/personal/evt-1.ics';

        $this->dav('PUT', $url, self::USER, self::PASS, $ics, ['Content-Type' => 'text/calendar'])->assertStatus(201);

        $this->assertStringContainsString('SUMMARY:Team meeting', $this->dav('GET', $url, self::USER, self::PASS)->assertOk()->getContent());
    }

    public function test_contact_round_trip(): void
    {
        $vcf = "BEGIN:VCARD\r\nVERSION:3.0\r\nUID:c-1\r\nFN:Bob Smith\r\nEMAIL:bob@company.test\r\nEND:VCARD\r\n";
        $url = '/dav/addressbooks/'.self::USER.'/contacts/c-1.vcf';

        $this->dav('PUT', $url, self::USER, self::PASS, $vcf, ['Content-Type' => 'text/vcard'])->assertStatus(201);

        $this->assertStringContainsString('FN:Bob Smith', $this->dav('GET', $url, self::USER, self::PASS)->assertOk()->getContent());
    }

    public function test_user_cannot_access_another_users_calendar(): void
    {
        $this->imap = new FakeImapAuthenticator([self::USER => self::PASS, 'bob@company.test' => 'pw']);
        $this->app->instance(ImapAuthenticator::class, $this->imap);

        $ics = "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//test//EN\r\nBEGIN:VEVENT\r\nUID:private-1\r\nDTSTAMP:20261216T090000Z\r\nDTSTART:20261220T090000Z\r\nSUMMARY:Private\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n";
        $bobCalendar = '/dav/calendars/bob@company.test/personal/';
        $this->dav('PUT', $bobCalendar.'private-1.ics', 'bob@company.test', 'pw', $ics, ['Content-Type' => 'text/calendar'])->assertStatus(201);

        $this->dav('GET', $bobCalendar.'private-1.ics', self::USER, self::PASS)->assertStatus(403);
        $this->dav('PUT', $bobCalendar.'evil.ics', self::USER, self::PASS, $ics, ['Content-Type' => 'text/calendar'])->assertStatus(403);
        $this->assertStringNotContainsString('private-1.ics', $this->dav('PROPFIND', $bobCalendar, self::USER, self::PASS, headers: ['Depth' => '1'])->getContent());
    }

    public function test_well_known_redirects(): void
    {
        $this->get('/.well-known/caldav')->assertRedirect('/dav/');
        $this->get('/.well-known/carddav')->assertRedirect('/dav/');
    }

    public function test_server_version_is_not_disclosed(): void
    {
        $response = $this->dav('PROPFIND', '/dav/', self::USER, self::PASS, headers: ['Depth' => '0']);

        $this->assertFalse($response->headers->has('X-Sabre-Version'));
    }
}
