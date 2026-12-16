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
                    <span @class(['event', 'allday' => $event['all_day']])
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
                    <div class="field">
                        <label for="title">Title</label>
                        <input id="title" type="text" name="title" value="{{ old('title') }}" required maxlength="255">
                    </div>
                    <div class="row field">
                        <div>
                            <label for="calendar">Calendar</label>
                            <select id="calendar" name="calendar">
                                @foreach ($writable as $calendar)
                                    <option value="{{ $calendar['uri'] }}" @selected(old('calendar') === $calendar['uri'])>{{ $calendar['name'] }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label for="date">Date</label>
                            <input id="date" type="date" name="date" value="{{ old('date', now(config('groupware.timezone'))->toDateString()) }}" required>
                        </div>
                    </div>
                    <div class="row field">
                        <div><label for="start_time">Start</label><input id="start_time" type="time" name="start_time" value="{{ old('start_time', '09:00') }}"></div>
                        <div><label for="end_time">End</label><input id="end_time" type="time" name="end_time" value="{{ old('end_time', '10:00') }}"></div>
                        <div class="shrink">
                            <input type="hidden" name="all_day" value="0">
                            <label class="check"><input type="checkbox" name="all_day" value="1" @checked(old('all_day'))> All day</label>
                        </div>
                    </div>
                    <div class="field">
                        <label for="location">Location</label>
                        <input id="location" type="text" name="location" value="{{ old('location') }}" maxlength="255">
                    </div>
                    <div class="field">
                        <label for="description">Notes</label>
                        <textarea id="description" name="description" maxlength="5000">{{ old('description') }}</textarea>
                    </div>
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
                        <strong>{{ $event['title'] }}</strong><br>
                        <span class="muted">{{ $event['start']->format('D j M') }}{{ $event['all_day'] ? ' · all day' : ' · '.$event['start']->format('H:i').'–'.$event['end']->format('H:i') }}{{ $event['location'] ? ' · '.$event['location'] : '' }}{{ $event['recurring'] ? ' · repeats' : '' }}</span>
                    </span>
                    @if ($event['writable'] && ! $event['recurring'])
                        <form method="POST" action="{{ route('calendar.events.destroy') }}" onsubmit="return confirm('Delete this event?')">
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
</x-layouts.app>
