<?php

namespace Tests\Feature;

use App\Services\Imap\ImapAuthenticator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DavSyncTest extends TestCase
{
    use RefreshDatabase;

    private const USER = 'alice@company.test';

    private const PASS = 's3cret';

    protected function setUp(): void
    {
        parent::setUp();

        // Fake cPanel IMAP: only alice/s3cret is valid.
        $this->app->instance(ImapAuthenticator::class, new class('fake') extends ImapAuthenticator
        {
            public int $calls = 0;

            public function check(string $username, string $password): bool
            {
                $this->calls++;

                return $username === 'alice@company.test' && $password === 's3cret';
            }
        });
    }

    private function dav(string $method, string $uri, string $body = '', array $headers = [], ?string $pass = self::PASS)
    {
        $server = ['HTTP_AUTHORIZATION' => 'Basic '.base64_encode(self::USER.':'.$pass)];
        foreach ($headers as $k => $v) {
            $server['HTTP_'.strtoupper(str_replace('-', '_', $k))] = $v;
            if (strtolower($k) === 'content-type') {
                $server['CONTENT_TYPE'] = $v;
            }
        }

        return $this->call($method, $uri, [], [], [], $server, $body);
    }

    public function test_wrong_password_is_rejected(): void
    {
        $this->dav('PROPFIND', '/dav/', pass: 'wrong', headers: ['Depth' => '0'])->assertStatus(401);
        $this->assertDatabaseCount('principals', 0);
    }

    public function test_first_login_provisions_calendar_and_addressbook(): void
    {
        $this->dav('PROPFIND', '/dav/calendars/'.self::USER.'/', headers: ['Depth' => '1'])->assertStatus(207);

        $this->assertDatabaseHas('principals', ['uri' => 'principals/'.self::USER]);
        $this->assertDatabaseHas('calendarinstances', ['uri' => 'personal']);
        $this->assertDatabaseHas('addressbooks', ['uri' => 'contacts']);
    }

    public function test_successful_login_is_cached(): void
    {
        $this->dav('PROPFIND', '/dav/', headers: ['Depth' => '0'])->assertStatus(207);
        $this->dav('PROPFIND', '/dav/', headers: ['Depth' => '0'])->assertStatus(207);

        $this->assertSame(1, app(ImapAuthenticator::class)->calls);
    }

    public function test_event_round_trip(): void
    {
        $ics = "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//test//EN\r\nBEGIN:VEVENT\r\nUID:evt-1\r\nDTSTAMP:20261216T090000Z\r\nDTSTART:20261220T090000Z\r\nDTEND:20261220T100000Z\r\nSUMMARY:Team meeting\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n";
        $url = '/dav/calendars/'.self::USER.'/personal/evt-1.ics';

        $this->dav('PUT', $url, $ics, ['Content-Type' => 'text/calendar'])->assertStatus(201);

        $res = $this->dav('GET', $url)->assertOk();
        $this->assertStringContainsString('SUMMARY:Team meeting', $res->getContent());
    }

    public function test_contact_round_trip(): void
    {
        $vcf = "BEGIN:VCARD\r\nVERSION:3.0\r\nUID:c-1\r\nFN:Bob Smith\r\nEMAIL:bob@company.test\r\nEND:VCARD\r\n";
        $url = '/dav/addressbooks/'.self::USER.'/contacts/c-1.vcf';

        $this->dav('PUT', $url, $vcf, ['Content-Type' => 'text/vcard'])->assertStatus(201);

        $res = $this->dav('GET', $url)->assertOk();
        $this->assertStringContainsString('FN:Bob Smith', $res->getContent());
    }

    public function test_well_known_redirects(): void
    {
        $this->get('/.well-known/caldav')->assertRedirect('/dav/');
        $this->get('/.well-known/carddav')->assertRedirect('/dav/');
    }
}
