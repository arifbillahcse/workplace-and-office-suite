<?php

namespace Tests\Feature;

use App\Dav\Provisioner;
use App\Models\Account;
use App\Services\Calendars\CalendarSharing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ImportExportTest extends TestCase
{
    use RefreshDatabase;

    private const ICS = "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//Old App//EN\r\n"
        ."BEGIN:VEVENT\r\nUID:old-1\r\nDTSTAMP:20260101T000000Z\r\nDTSTART:20260105T090000Z\r\nDTEND:20260105T100000Z\r\nSUMMARY:Old meeting\r\n"
        ."ORGANIZER:mailto:alice@company.test\r\nATTENDEE:mailto:someone@example.com\r\nEND:VEVENT\r\n"
        ."BEGIN:VEVENT\r\nUID:old-2\r\nDTSTAMP:20260101T000000Z\r\nDTSTART;VALUE=DATE:20260110\r\nSUMMARY:Holiday\r\nEND:VEVENT\r\n"
        ."END:VCALENDAR\r\n";

    private Account $alice;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        $this->alice = app(Provisioner::class)->ensure('alice@company.test');
    }

    public function test_calendar_import_is_idempotent_and_sends_no_invitations(): void
    {
        $upload = fn () => UploadedFile::fake()->createWithContent('old.ics', self::ICS);

        $this->actingAs($this->alice)->post(route('transfer.calendar.import'), ['calendar' => 'personal', 'file' => $upload()])
            ->assertSessionHas('status', 'Calendar import: 2 added, 0 updated, 0 skipped.');
        $this->actingAs($this->alice)->post(route('transfer.calendar.import'), ['calendar' => 'personal', 'file' => $upload()])
            ->assertSessionHas('status', 'Calendar import: 0 added, 2 updated, 0 skipped.');

        $this->assertDatabaseCount('calendarobjects', 2);
        Mail::assertNothingQueued();
    }

    public function test_calendar_export_contains_all_events(): void
    {
        $this->actingAs($this->alice)->post(route('transfer.calendar.import'), ['calendar' => 'personal', 'file' => UploadedFile::fake()->createWithContent('old.ics', self::ICS)]);

        $response = $this->actingAs($this->alice)->get(route('transfer.calendar.export', 'personal'))->assertOk();

        $this->assertStringContainsString('attachment; filename="personal.ics"', $response->headers->get('Content-Disposition'));
        $this->assertSame(1, substr_count($response->getContent(), 'BEGIN:VCALENDAR'));
        $this->assertStringContainsString('SUMMARY:Old meeting', $response->getContent());
        $this->assertStringContainsString('SUMMARY:Holiday', $response->getContent());
    }

    public function test_cannot_import_into_a_view_only_calendar(): void
    {
        $bob = app(Provisioner::class)->ensure('bob@company.test');
        app(CalendarSharing::class)->share($this->alice->principalUri(), 'personal', $bob, 'read');
        $sharedUri = DB::table('calendarinstances')->where('principaluri', $bob->principalUri())->where('access', 2)->value('uri');

        $this->actingAs($bob)->post(route('transfer.calendar.import'), ['calendar' => $sharedUri, 'file' => UploadedFile::fake()->createWithContent('x.ics', self::ICS)])
            ->assertForbidden();
        $this->assertDatabaseCount('calendarobjects', 0);
    }

    public function test_contacts_import_and_export(): void
    {
        $vcf = "BEGIN:VCARD\r\nVERSION:3.0\r\nUID:c-1\r\nFN:Karim Hasan\r\nEMAIL:karim@example.com\r\nEND:VCARD\r\n"
            ."BEGIN:VCARD\r\nVERSION:3.0\r\nFN:No Uid Person\r\nTEL:+8801700000000\r\nEND:VCARD\r\n"
            ."BEGIN:VCARD\r\nVERSION:3.0\r\nUID:c-3\r\nEMAIL:nameless@example.com\r\nEND:VCARD\r\n";

        $this->actingAs($this->alice)->post(route('transfer.contacts.import'), ['file' => UploadedFile::fake()->createWithContent('contacts.vcf', $vcf)])
            ->assertSessionHas('status', 'Contacts import: 2 added, 0 updated, 1 skipped.');

        $export = $this->actingAs($this->alice)->get(route('transfer.contacts.export'))->assertOk()->getContent();
        $this->assertStringContainsString('FN:Karim Hasan', $export);
        $this->assertStringContainsString('FN:No Uid Person', $export);
        $this->assertSame(2, substr_count($export, 'BEGIN:VCARD'));
    }

    public function test_directory_export(): void
    {
        app(Provisioner::class)->ensure('bob@company.test', 'Bob Smith');

        $this->actingAs($this->alice)->get(route('transfer.directory.export'))->assertOk()->assertSee('FN:Bob Smith', false);
    }
}
