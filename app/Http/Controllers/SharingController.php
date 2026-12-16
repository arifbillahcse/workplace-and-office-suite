<?php

namespace App\Http\Controllers;

use App\Http\Requests\ShareCalendarRequest;
use App\Models\Account;
use App\Services\Calendars\CalendarSharing;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SharingController extends Controller
{
    public function index(Request $request, CalendarSharing $sharing): View
    {
        $account = $request->user();
        $calendars = collect($sharing->calendarsFor($account));

        return view('sharing.index', [
            'owned' => $calendars->where('access', 'owner')->map(fn (array $calendar) => $calendar + [
                'sharees' => $sharing->sharees($account->principalUri(), $calendar['uri']),
            ])->values(),
            'sharedWithMe' => $calendars->where('access', '!=', 'owner')->values(),
            'colleagues' => Account::where('is_active', true)->whereKeyNot($account->id)->orderBy('display_name')->get(['email', 'display_name']),
        ]);
    }

    public function store(ShareCalendarRequest $request, CalendarSharing $sharing): RedirectResponse
    {
        $account = $request->user();
        $sharee = Account::where('email', strtolower($request->validated('email')))->firstOrFail();

        $sharing->share($account->principalUri(), $request->validated('calendar'), $sharee, $request->validated('access'), $account->display_name);

        return back()->with('status', "Shared with {$sharee->display_name}.");
    }

    public function destroy(Request $request, CalendarSharing $sharing): RedirectResponse
    {
        $validated = $request->validate([
            'calendar' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email'],
        ]);

        $sharee = Account::where('email', strtolower($validated['email']))->firstOrFail();
        $sharing->unshare($request->user()->principalUri(), $validated['calendar'], $sharee);

        return back()->with('status', "Stopped sharing with {$sharee->display_name}.");
    }
}
