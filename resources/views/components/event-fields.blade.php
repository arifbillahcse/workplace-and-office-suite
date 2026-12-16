@props(['event' => [], 'calendars' => null, 'reminders', 'lockTimes' => false])
@php($value = fn (string $field, $default = null) => old($field, $event[$field] ?? $default))
<div class="field">
    <label for="title">Title</label>
    <input id="title" type="text" name="title" value="{{ $value('title') }}" required maxlength="255">
</div>
<div class="row field">
    @if ($calendars)
        <div>
            <label for="calendar">Calendar</label>
            <select id="calendar" name="calendar">
                @foreach ($calendars as $calendar)
                    <option value="{{ $calendar['uri'] }}" @selected(old('calendar') === $calendar['uri'])>{{ $calendar['name'] }}</option>
                @endforeach
            </select>
        </div>
    @endif
    <div>
        <label for="date">Date</label>
        <input id="date" type="date" name="date" value="{{ $value('date', now(config('groupware.timezone'))->toDateString()) }}" required @readonly($lockTimes)>
    </div>
</div>
@if ($lockTimes)
    <p class="muted">This is a repeating event. Change its date, time or repeat rule on your phone or computer; here you can change everything else.</p>
    <input type="hidden" name="all_day" value="{{ $value('all_day') ? 1 : 0 }}">
    <input type="hidden" name="start_time" value="{{ $value('start_time') }}">
    <input type="hidden" name="end_time" value="{{ $value('end_time') }}">
@else
    <div class="row field">
        <div><label for="start_time">Start</label><input id="start_time" type="time" name="start_time" value="{{ $value('start_time', '09:00') }}"></div>
        <div><label for="end_time">End</label><input id="end_time" type="time" name="end_time" value="{{ $value('end_time', '10:00') }}"></div>
        <div class="shrink">
            <input type="hidden" name="all_day" value="0">
            <label class="check"><input type="checkbox" name="all_day" value="1" @checked($value('all_day'))> All day</label>
        </div>
    </div>
@endif
<div class="row field">
    <div>
        <label for="location">Location</label>
        <input id="location" type="text" name="location" value="{{ $value('location') }}" maxlength="255">
    </div>
    <div class="shrink">
        <label for="reminder">Reminder</label>
        <select id="reminder" name="reminder">
            <option value="">None</option>
            @foreach ($reminders as $minutes => $label)
                <option value="{{ $minutes }}" @selected((string) $value('reminder') === (string) $minutes)>{{ $label }}</option>
            @endforeach
        </select>
    </div>
</div>
<div class="field">
    <label for="attendees_text">Invite people</label>
    <input id="attendees_text" type="text" name="attendees_text" list="invitees" value="{{ old('attendees_text', collect($event['attendees'] ?? [])->pluck('email')->implode(', ')) }}" placeholder="colleague@company.com, client@example.com">
    <span class="muted">Separate addresses with commas. Colleagues get it in their calendar; others get an email invitation.</span>
</div>
<div class="field">
    <label for="description">Notes</label>
    <textarea id="description" name="description" maxlength="5000">{{ $value('description') }}</textarea>
</div>
