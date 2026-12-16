<x-layouts.app title="Calendar">
    <div class="cal-head">
        <h1>{{ $month->format('F Y') }}</h1>
        <a class="btn secondary" href="{{ route('calendar.index', ['month' => $month->subMonth()->format('Y-m')]) }}">&larr; Previous</a>
        <a class="btn secondary" href="{{ route('calendar.index') }}">Today</a>
        <a class="btn secondary" href="{{ route('calendar.index', ['month' => $month->addMonth()->format('Y-m')]) }}">Next &rarr;</a>
    </div>

    <div class="legend">
        @foreach ($calendars as $calendar)
            <span><span class="dot" style="background: {{ $calendar['color'] }}"></span>{{ $calendar['name'] }}@if ($calendar['access'] !== 'owner') <span class="muted">({{ $calendar['access'] === 'read' ? 'view only' : 'shared' }})</span>@endif</span>
        @endforeach
    </div>

    <div class="month">
        @foreach (['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $dow)
            <div class="dow">{{ $dow }}</div>
        @endforeach
        @for ($day = $gridStart; $day < $gridEnd; $day = $day->addDay())
            <div @class(['day', 'other' => ! $day->isSameMonth($month), 'today' => $day->isToday()])>
                <span class="num">{{ $day->day }}</span>
                @foreach ($byDay[$day->toDateString()] ?? [] as $event)
                    <span @class(['event', 'allday' => $event['all_day'], 'cancelled' => $event['cancelled']])
                          style="border-color: {{ $event['color'] }};{{ $event['all_day'] ? ' background: '.$event['color'].';' : '' }}"
                          title="{{ $event['title'] }}{{ $event['location'] ? ' · '.$event['location'] : '' }} ({{ $event['calendar_name'] }})">
                        @unless ($event['all_day']){{ $event['start']->format('H:i') }} @endunless{{ $event['title'] }}
                    </span>
                @endforeach
            </div>
        @endfor
    </div>

    <div class="grid-2" style="margin-top: 1rem">
        <div class="card">
            <h2 style="margin-top: 0">Add event</h2>
            @php($writable = collect($calendars)->where('writable', true))
            @if ($writable->isEmpty())
                <p class="muted">You have no calendar you can add events to.</p>
            @else
                <form method="POST" action="{{ route('calendar.events.store') }}">
                    @csrf
                    <x-event-fields :calendars="$writable" :reminders="$reminders" />
                    <button class="btn" type="submit">Add event</button>
                </form>
            @endif
        </div>

        <div class="card">
            <h2 style="margin-top: 0">Events this month</h2>
            @php($listed = collect($byDay)->flatten(1)->unique(fn ($event) => $event['calendar_uri'].$event['object_uri'].$event['start'])->filter(fn ($event) => $event['start']->isSameMonth($month) || $event['end']->isSameMonth($month))->sortBy('start'))
            @forelse ($listed as $event)
                <div style="display: flex; gap: .5rem; align-items: baseline; padding: .35rem 0; border-bottom: 1px solid var(--line)">
                    <span class="dot" style="background: {{ $event['color'] }}"></span>
                    <span style="flex: 1">
                        <strong @class(['cancelled' => $event['cancelled']])>{{ $event['title'] }}</strong>@if ($event['cancelled']) <span class="badge off">Cancelled</span>@endif<br>
                        <span class="muted">{{ $event['start']->format('D j M') }}{{ $event['all_day'] ? ' · all day' : ' · '.$event['start']->format('H:i').'–'.$event['end']->format('H:i') }}{{ $event['location'] ? ' · '.$event['location'] : '' }}{{ $event['recurring'] ? ' · repeats' : '' }}{{ $event['attendee_count'] && ! $event['is_invitation'] ? ' · '.($event['attendee_count'] - 1).' invited' : '' }}{{ $event['is_invitation'] ? ' · from '.$event['organizer'] : '' }}</span>
                    </span>
                    @if ($event['is_invitation'] && ! $event['cancelled'])
                        <span @class(['badge', 'ok' => $event['my_status'] === 'ACCEPTED', 'off' => $event['my_status'] === 'DECLINED'])>{{ ['NEEDS-ACTION' => 'Invited', 'ACCEPTED' => 'Going', 'DECLINED' => 'Declined', 'TENTATIVE' => 'Maybe'][$event['my_status']] ?? $event['my_status'] }}</span>
                        <a class="btn secondary small" href="{{ route('calendar.events.edit', [$event['calendar_uri'], $event['object_uri']]) }}">Respond</a>
                    @elseif ($event['writable'])
                        <a class="btn secondary small" href="{{ route('calendar.events.edit', [$event['calendar_uri'], $event['object_uri']]) }}">Edit</a>
                    @endif
                    @if ($event['writable'])
                        <form method="POST" action="{{ route('calendar.events.destroy') }}" onsubmit="return confirm({{ Js::from($event['recurring'] ? 'Delete ALL occurrences of this repeating event?' : ($event['is_invitation'] ? 'Remove this event and decline the invitation?' : ($event['attendee_count'] ? 'Delete this event and send a cancellation to everyone invited?' : 'Delete this event?'))) }})">
                            @csrf
                            @method('DELETE')
                            <input type="hidden" name="calendar" value="{{ $event['calendar_uri'] }}">
                            <input type="hidden" name="object" value="{{ $event['object_uri'] }}">
                            <input type="hidden" name="month" value="{{ $month->format('Y-m') }}">
                            <button class="btn danger small" type="submit">Delete</button>
                        </form>
                    @endif
                </div>
            @empty
                <p class="muted">No events.</p>
            @endforelse
        </div>
    </div>
    <datalist id="invitees">
        @foreach ($colleagues as $colleague)
            <option value="{{ $colleague->email }}">{{ $colleague->display_name }}</option>
        @endforeach
    </datalist>
</x-layouts.app>
