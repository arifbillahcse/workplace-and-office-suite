@php($statusLabel = fn (string $status) => ['ACCEPTED' => 'going', 'DECLINED' => 'not going', 'TENTATIVE' => 'maybe'][$status] ?? 'awaiting reply')
<x-layouts.app :title="$event['title']">
    <p><a href="{{ route('calendar.index', ['month' => substr($event['date'], 0, 7)]) }}">&larr; Back to calendar</a></p>

    @if ($event['is_invitation'])
        <div class="card" style="max-width: 640px">
            <h1>{{ $event['title'] }}</h1>
            <p>
                {{ \Carbon\CarbonImmutable::parse($event['date'])->format('l j F Y') }}
                · {{ $event['all_day'] ? 'All day' : $event['start_time'].'–'.$event['end_time'] }}
                @if ($event['location']) · {{ $event['location'] }}@endif
            </p>
            <p class="muted">Organized by {{ $event['organizer'] }} · {{ $event['calendar']['name'] }}</p>
            @if ($event['description'])<p style="white-space: pre-line">{{ $event['description'] }}</p>@endif

            <h2>Guests</h2>
            <ul>
                @foreach ($event['attendees'] as $attendee)
                    <li>{{ $attendee['name'] ?: $attendee['email'] }} <span class="muted">· {{ $statusLabel($attendee['status']) }}</span></li>
                @endforeach
            </ul>

            <h2>Your reply</h2>
            <form method="POST" action="{{ route('calendar.events.respond', [$event['calendar']['uri'], $event['object_uri']]) }}" class="row">
                @csrf
                @foreach ($statuses as $status => $label)
                    <div class="shrink">
                        <button type="submit" name="status" value="{{ $status }}" @class(['btn', 'secondary' => $event['my_status'] !== $status])>{{ $label }}</button>
                    </div>
                @endforeach
            </form>
        </div>
    @else
        <div class="card" style="max-width: 720px">
            <h1>Edit event</h1>
            <p class="muted">{{ $event['calendar']['name'] }}@if ($event['attendee_count']) · guests are notified of changes @endif</p>

            @if (count($event['attendees']))
                <p>
                    @foreach ($event['attendees'] as $attendee)
                        <span @class(['badge', 'ok' => $attendee['status'] === 'ACCEPTED', 'off' => $attendee['status'] === 'DECLINED'])>{{ $attendee['name'] ?: $attendee['email'] }}: {{ $statusLabel($attendee['status']) }}</span>
                    @endforeach
                </p>
            @endif

            <form method="POST" action="{{ route('calendar.events.update', [$event['calendar']['uri'], $event['object_uri']]) }}">
                @csrf
                @method('PUT')
                <input type="hidden" name="calendar" value="{{ $event['calendar']['uri'] }}">
                <x-event-fields :event="$event" :reminders="$reminders" :lock-times="$event['recurring']" />
                <button class="btn" type="submit">Save</button>
            </form>
        </div>
    @endif

    <datalist id="invitees">
        @foreach ($colleagues as $colleague)
            <option value="{{ $colleague->email }}">{{ $colleague->display_name }}</option>
        @endforeach
    </datalist>
</x-layouts.app>
