<?php

namespace Tests\Feature;

use App\Dav\Provisioner;
use App\Mail\CalendarInvitation;
use App\Models\Account;
use App\Services\Imap\ImapAuthenticator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\MakesDavRequests;
use Tests\Fakes\FakeImapAuthenticator;
use Tests\TestCase;

class InvitationsTest extends TestCase
{
    use MakesDavRequests, RefreshDatabase;

    private Account $alice;

    private Account $bob;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        config(['groupware.timezone' => 'UTC', 'groupware.invitations.from_address' => 'calendar@company.test']);
        $this->app->instance(ImapAuthenticator::class, new FakeImapAuthenticator(['alice@company.test' => 'pw']));

        $this->alice = app(Provisioner::class)->ensure('alice@company.test', 'Alice Jones');
        $this->bob = app(Provisioner::class)->ensure('bob@company.test', 'Bob Smith');
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function createMeeting(array $overrides = []): string
    {
        $this->actingAs($this->alice)->post(route('calendar.events.store'), $overrides + [
            'calendar' => 'personal', 'title' => 'Project review', 'date' => '2026-12-20', 'all_day' => '0',
            'start_time' => '10:00', 'end_time' => '11:00', 'attendees_text' => 'bob@company.test, client@example.com',
        ])->assertSessionHasNoErrors();

        return DB::table('calendarobjects')->where('calendarid', $this->calendarId($this->alice))->value('uri');
    }

    private function calendarId(Account $account): int
    {
        return (int) DB::table('calendarinstances')->where('principaluri', $account->principalUri())->where('uri', 'personal')->value('calendarid');
    }

    /**
     * The account's copy of the meeting, with iCalendar line folding undone.
     */
    private function copyOf(Account $account): ?object
    {
        $object = DB::table('calendarobjects')->where('calendarid', $this->calendarId($account))->first();

        if ($object) {
            $object->calendardata = str_replace("\r\n ", '', $object->calendardata);
        }

        return $object;
    }

    public function test_colleagues_get_the_invitation_in_their_calendar_and_outsiders_by_email(): void
    {
        $this->createMeeting();

        $bobCopy = $this->copyOf($this->bob);
        $this->assertNotNull($bobCopy, 'Bob should have the meeting in his calendar');
        $this->assertStringContainsString('SUMMARY:Project review', $bobCopy->calendardata);
        $this->assertMatchesRegularExpression('/PARTSTAT=NEEDS-ACTION[^\r\n]*:mailto:bob@company.test/', $bobCopy->calendardata);

        Mail::assertQueued(CalendarInvitation::class, fn (CalendarInvitation $mail) => $mail->hasTo('client@example.com')
            && $mail->method === 'REQUEST'
            && $mail->senderEmail === 'alice@company.test'
            && str_contains($mail->ics, 'METHOD:REQUEST'));
        Mail::assertNotQueued(CalendarInvitation::class, fn (CalendarInvitation $mail) => $mail->hasTo('bob@company.test'));
    }

    public function test_invitation_email_is_sent_from_the_system_address_with_reply_to_the_organizer(): void
    {
        $mail = new CalendarInvitation('REQUEST', 'Project review', 'alice@company.test', 'Alice Jones', "BEGIN:VCALENDAR\r\nEND:VCALENDAR\r\n");

        $mail->assertFrom('calendar@company.test');
        $mail->assertHasReplyTo('alice@company.test');
        $mail->assertHasSubject('Invitation: Project review');
        $mail->assertSeeInText('Alice Jones has invited you');
        $this->assertSame('text/calendar; charset=UTF-8; method=REQUEST', $mail->attachments()[0]->mime);
    }

    public function test_colleague_accepts_and_the_organizer_sees_it(): void
    {
        $this->createMeeting();
        $bobUri = $this->copyOf($this->bob)->uri;

        $this->actingAs($this->bob)->get(route('calendar.events.edit', ['personal', $bobUri]))->assertOk()->assertSee('Organized by alice@company.test');
        $this->actingAs($this->bob)->post(route('calendar.events.respond', ['personal', $bobUri]), ['status' => 'ACCEPTED'])->assertSessionHas('status');

        $this->assertMatchesRegularExpression('/PARTSTAT=ACCEPTED[^\r\n]*:mailto:bob@company.test/', $this->copyOf($this->alice)->calendardata);
    }

    public function test_invitees_cannot_edit_the_organizers_event(): void
    {
        $this->createMeeting();
        $bobUri = $this->copyOf($this->bob)->uri;

        $this->actingAs($this->bob)->put(route('calendar.events.update', ['personal', $bobUri]), [
            'calendar' => 'personal', 'title' => 'Hijacked', 'date' => '2026-12-20', 'all_day' => '1',
        ])->assertForbidden();
    }

    public function test_organizer_changes_reach_guests_and_deleting_cancels(): void
    {
        $uri = $this->createMeeting();

        $this->actingAs($this->alice)->put(route('calendar.events.update', ['personal', $uri]), [
            'calendar' => 'personal', 'title' => 'Project review (moved)', 'date' => '2026-12-21', 'all_day' => '0',
            'start_time' => '14:00', 'end_time' => '15:00', 'attendees_text' => 'bob@company.test, client@example.com',
        ])->assertSessionHasNoErrors();

        $this->assertStringContainsString('Project review (moved)', $this->copyOf($this->bob)->calendardata);
        $this->assertStringContainsString('DTSTART:20261221T140000Z', $this->copyOf($this->bob)->calendardata);

        $this->actingAs($this->alice)->delete(route('calendar.events.destroy'), ['calendar' => 'personal', 'object' => $uri])->assertRedirect();

        $this->assertStringContainsString('STATUS:CANCELLED', $this->copyOf($this->bob)?->calendardata ?? '', 'Bob keeps the event, marked cancelled');
        Mail::assertQueued(CalendarInvitation::class, fn (CalendarInvitation $mail) => $mail->hasTo('client@example.com') && $mail->method === 'CANCEL');
    }

    public function test_reminder_is_saved_and_shown_when_editing(): void
    {
        $uri = $this->createMeeting(['attendees_text' => '', 'reminder' => '30']);

        $this->assertStringContainsString('TRIGGER:-PT30M', $this->copyOf($this->alice)->calendardata);
        $this->actingAs($this->alice)->get(route('calendar.events.edit', ['personal', $uri]))
            ->assertOk()->assertSee('<option value="30" selected>', false);
    }

    public function test_invitations_from_phones_are_emailed_too(): void
    {
        $ics = "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//test//EN\r\nBEGIN:VEVENT\r\nUID:phone-1\r\nDTSTAMP:20261216T090000Z\r\nDTSTART:20261220T090000Z\r\nDTEND:20261220T100000Z\r\nSUMMARY:From iPhone\r\nORGANIZER:mailto:alice@company.test\r\nATTENDEE;PARTSTAT=ACCEPTED:mailto:alice@company.test\r\nATTENDEE;RSVP=TRUE:mailto:guest@example.com\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n";

        $this->dav('PUT', '/dav/calendars/alice@company.test/personal/phone-1.ics', 'alice@company.test', 'pw', $ics, ['Content-Type' => 'text/calendar'])->assertStatus(201);

        Mail::assertQueued(CalendarInvitation::class, fn (CalendarInvitation $mail) => $mail->hasTo('guest@example.com') && $mail->summary === 'From iPhone');
    }

    public function test_emails_can_be_switched_off(): void
    {
        config(['groupware.invitations.email_enabled' => false]);

        $this->createMeeting();

        Mail::assertNothingQueued();
        $this->assertNotNull($this->copyOf($this->bob));
    }

    public function test_invalid_attendee_addresses_are_rejected(): void
    {
        $this->actingAs($this->alice)->post(route('calendar.events.store'), [
            'calendar' => 'personal', 'title' => 'x', 'date' => '2026-12-20', 'all_day' => '1', 'attendees_text' => 'bob@company.test, not-an-email',
        ])->assertSessionHasErrors('attendees.1');
    }
}
