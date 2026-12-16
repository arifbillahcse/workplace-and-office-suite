<?php

namespace Tests\Feature;

use App\Dav\Provisioner;
use App\Models\Account;
use App\Services\Calendars\CalendarSharing;
use App\Services\Imap\ImapAuthenticator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\MakesDavRequests;
use Tests\Fakes\FakeImapAuthenticator;
use Tests\TestCase;

class WebCalendarTest extends TestCase
{
    use MakesDavRequests, RefreshDatabase;

    private Account $alice;

    protected function setUp(): void
    {
        parent::setUp();

        config(['groupware.timezone' => 'Asia/Dhaka']);
        $this->app->instance(ImapAuthenticator::class, new FakeImapAuthenticator(['alice@company.test' => 'pw', 'bob@company.test' => 'pw']));
        $this->alice = app(Provisioner::class)->ensure('alice@company.test');
    }

    public function test_event_added_on_the_web_syncs_to_devices(): void
    {
        $this->actingAs($this->alice)->post(route('calendar.events.store'), [
            'calendar' => 'personal', 'title' => 'Board meeting', 'date' => '2026-12-20',
            'all_day' => '0', 'start_time' => '10:00', 'end_time' => '11:30', 'location' => 'Room 2',
        ])->assertRedirect(route('calendar.index', ['month' => '2026-12']));

        $uri = DB::table('calendarobjects')->value('uri');
        $ics = $this->dav('GET', "/dav/calendars/alice@company.test/personal/{$uri}", 'alice@company.test', 'pw')->assertOk()->getContent();

        $this->assertStringContainsString('SUMMARY:Board meeting', $ics);
        $this->assertStringContainsString('DTSTART:20261220T040000Z', $ics, '10:00 Dhaka is 04:00 UTC');
        $this->assertStringContainsString('LOCATION:Room 2', $ics);
    }

    public function test_month_view_shows_events_from_devices_including_recurrences(): void
    {
        $ics = "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//test//EN\r\nBEGIN:VEVENT\r\nUID:weekly\r\nDTSTAMP:20261201T000000Z\r\nDTSTART:20261201T030000Z\r\nDTEND:20261201T040000Z\r\nRRULE:FREQ=WEEKLY;COUNT=10\r\nSUMMARY:Weekly standup\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n";
        $this->dav('PUT', '/dav/calendars/alice@company.test/personal/weekly.ics', 'alice@company.test', 'pw', $ics, ['Content-Type' => 'text/calendar'])->assertStatus(201);

        $page = $this->actingAs($this->alice)->get(route('calendar.index', ['month' => '2026-12']))->assertOk();

        $page->assertSee('December 2026');
        $this->assertSame(5, substr_count($page->getContent(), '09:00 Weekly standup'), '5 Tuesdays in Dec 2026, shown at 09:00 Dhaka time');
    }

    public function test_all_day_event(): void
    {
        $this->actingAs($this->alice)->post(route('calendar.events.store'), [
            'calendar' => 'personal', 'title' => 'Victory Day', 'date' => '2026-12-16', 'all_day' => '1',
        ])->assertSessionHasNoErrors();

        $this->assertStringContainsString('DTSTART;VALUE=DATE:20261216', DB::table('calendarobjects')->value('calendardata'));
    }

    public function test_end_time_must_be_after_start(): void
    {
        $this->actingAs($this->alice)->post(route('calendar.events.store'), [
            'calendar' => 'personal', 'title' => 'x', 'date' => '2026-12-20', 'all_day' => '0', 'start_time' => '11:00', 'end_time' => '10:00',
        ])->assertSessionHasErrors('end_time');
    }

    public function test_events_can_be_deleted_but_not_in_view_only_calendars(): void
    {
        $bob = app(Provisioner::class)->ensure('bob@company.test');
        $this->actingAs($this->alice)->post(route('calendar.events.store'), ['calendar' => 'personal', 'title' => 'Mine', 'date' => '2026-12-20', 'all_day' => '1']);
        $uri = DB::table('calendarobjects')->value('uri');

        app(CalendarSharing::class)->share($this->alice->principalUri(), 'personal', $bob, 'read');
        $sharedUri = DB::table('calendarinstances')->where('principaluri', $bob->principalUri())->where('access', 2)->value('uri');

        $this->actingAs($bob)->post(route('calendar.events.store'), ['calendar' => $sharedUri, 'title' => 'Nope', 'date' => '2026-12-20', 'all_day' => '1'])->assertForbidden();
        $this->actingAs($bob)->delete(route('calendar.events.destroy'), ['calendar' => $sharedUri, 'object' => $uri])->assertForbidden();

        $this->actingAs($this->alice)->delete(route('calendar.events.destroy'), ['calendar' => 'personal', 'object' => $uri])->assertRedirect();
        $this->assertDatabaseCount('calendarobjects', 0);
    }
}
