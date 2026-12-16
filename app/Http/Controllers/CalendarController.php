<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreEventRequest;
use App\Models\Account;
use App\Services\Calendars\CalendarEvents;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class CalendarController extends Controller
{
    public function index(Request $request, CalendarEvents $events): View
    {
        $timezone = config('groupware.timezone');
        $month = preg_match('/^\d{4}-\d{2}$/', (string) $request->query('month'))
            ? CarbonImmutable::createFromFormat('!Y-m', $request->query('month'), $timezone)
            : CarbonImmutable::now($timezone)->startOfMonth();

        $gridStart = $month->startOfMonth()->startOfWeek(CarbonImmutable::MONDAY);
        $gridEnd = $month->endOfMonth()->endOfWeek(CarbonImmutable::SUNDAY)->addDay()->startOfDay();

        $byDay = [];
        foreach ($events->between($request->user(), $gridStart, $gridEnd) as $event) {
            $lastDay = $event['all_day'] ? $event['end']->subDay() : $event['start'];

            for ($day = $event['start']->startOfDay(); $day <= $lastDay; $day = $day->addDay()) {
                $byDay[$day->toDateString()][] = $event;
            }
        }

        return view('calendar.index', [
            'month' => $month,
            'gridStart' => $gridStart,
            'gridEnd' => $gridEnd,
            'byDay' => $byDay,
            'calendars' => $events->calendars($request->user()),
            'reminders' => StoreEventRequest::Reminders,
            'colleagues' => $this->colleagues(),
        ]);
    }

    public function store(StoreEventRequest $request, CalendarEvents $events): RedirectResponse
    {
        $events->create($request->user(), $request->validated('calendar'), $request->validated());

        return redirect()->route('calendar.index', ['month' => substr($request->validated('date'), 0, 7)])
            ->with('status', $request->validated('attendees') ? 'Event added and invitations sent.' : 'Event added.');
    }

    public function edit(Request $request, string $calendar, string $object, CalendarEvents $events): View
    {
        return view('calendar.edit', [
            'event' => $events->find($request->user(), $calendar, $object),
            'reminders' => StoreEventRequest::Reminders,
            'colleagues' => $this->colleagues(),
            'statuses' => ['ACCEPTED' => 'Going', 'TENTATIVE' => 'Maybe', 'DECLINED' => 'Not going'],
        ]);
    }

    public function update(StoreEventRequest $request, string $calendar, string $object, CalendarEvents $events): RedirectResponse
    {
        $events->update($request->user(), $calendar, $object, $request->validated());

        return redirect()->route('calendar.index', ['month' => substr($request->validated('date'), 0, 7)])
            ->with('status', 'Event updated.');
    }

    public function respond(Request $request, string $calendar, string $object, CalendarEvents $events): RedirectResponse
    {
        $validated = $request->validate(['status' => ['required', Rule::in(CalendarEvents::Statuses)]]);

        $events->respond($request->user(), $calendar, $object, $validated['status']);

        return back()->with('status', 'Reply sent to the organizer.');
    }

    public function destroy(Request $request, CalendarEvents $events): RedirectResponse
    {
        $validated = $request->validate([
            'calendar' => ['required', 'string', 'max:255'],
            'object' => ['required', 'string', 'max:255'],
            'month' => ['nullable', 'date_format:Y-m'],
        ]);

        $events->delete($request->user(), $validated['calendar'], $validated['object']);

        return redirect()->route('calendar.index', ['month' => $validated['month'] ?? null])->with('status', 'Event deleted.');
    }

    /**
     * Colleagues offered as suggestions in the "Invite people" field.
     *
     * @return Collection<int, Account>
     */
    private function colleagues(): Collection
    {
        return Account::where('is_active', true)->orderBy('display_name')->get(['email', 'display_name']);
    }
}
