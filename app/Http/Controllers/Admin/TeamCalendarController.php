<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\TeamMemberRequest;
use App\Models\Account;
use App\Services\Calendars\CalendarSharing;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TeamCalendarController extends Controller
{
    public function index(CalendarSharing $sharing): View
    {
        return view('admin.teams.index', [
            'teams' => $sharing->teamCalendars(),
            'accounts' => Account::where('is_active', true)->orderBy('display_name')->get(['email', 'display_name']),
        ]);
    }

    public function store(Request $request, CalendarSharing $sharing): RedirectResponse
    {
        $validated = $request->validate(['name' => ['required', 'string', 'max:100', 'regex:/[A-Za-z0-9]/']]);

        $sharing->ensureTeamCalendar($validated['name']);

        return back()->with('status', "Team calendar \"{$validated['name']}\" is ready. Add members below.");
    }

    public function addMember(TeamMemberRequest $request, string $team, CalendarSharing $sharing): RedirectResponse
    {
        $member = Account::where('email', strtolower($request->validated('email')))->firstOrFail();

        $sharing->share(CalendarSharing::TeamPrincipalUri, $team, $member, $request->validated('access'));

        return back()->with('status', "{$member->display_name} added.");
    }

    public function removeMember(Request $request, string $team, CalendarSharing $sharing): RedirectResponse
    {
        $member = Account::where('email', strtolower((string) $request->input('email')))->firstOrFail();

        $sharing->unshare(CalendarSharing::TeamPrincipalUri, $team, $member);

        return back()->with('status', "{$member->display_name} removed.");
    }
}
