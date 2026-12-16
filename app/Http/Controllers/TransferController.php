<?php

namespace App\Http\Controllers;

use App\Services\Calendars\CalendarEvents;
use App\Services\Transfer\DataTransfer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class TransferController extends Controller
{
    public function index(Request $request, CalendarEvents $events): View
    {
        return view('transfer.index', ['calendars' => $events->calendars($request->user())]);
    }

    public function exportCalendar(Request $request, string $calendar, DataTransfer $transfer): Response
    {
        return $this->download($transfer->exportCalendar($request->user(), $calendar), Str::slug($calendar).'.ics', 'text/calendar');
    }

    public function importCalendar(Request $request, DataTransfer $transfer): RedirectResponse
    {
        $validated = $request->validate([
            'calendar' => ['required', 'string', 'max:255'],
            'file' => ['required', 'file', 'max:'.config('groupware.import_max_kb')],
        ]);

        $result = $transfer->importCalendar($request->user(), $validated['calendar'], $request->file('file')->getRealPath());

        return back()->with('status', "Calendar import: {$result['imported']} added, {$result['updated']} updated, {$result['failed']} skipped.");
    }

    public function exportContacts(Request $request, DataTransfer $transfer): Response
    {
        return $this->download($transfer->exportContacts($request->user()), 'contacts.vcf', 'text/vcard');
    }

    public function exportDirectory(DataTransfer $transfer): Response
    {
        return $this->download($transfer->exportDirectory(), 'company-directory.vcf', 'text/vcard');
    }

    public function importContacts(Request $request, DataTransfer $transfer): RedirectResponse
    {
        $validated = $request->validate([
            'file' => ['required', 'file', 'max:'.config('groupware.import_max_kb')],
        ]);

        $result = $transfer->importContacts($request->user(), $request->file('file')->getRealPath());

        return back()->with('status', "Contacts import: {$result['imported']} added, {$result['updated']} updated, {$result['failed']} skipped.");
    }

    private function download(string $content, string $filename, string $mime): Response
    {
        return response($content, 200, [
            'Content-Type' => $mime.'; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }
}
