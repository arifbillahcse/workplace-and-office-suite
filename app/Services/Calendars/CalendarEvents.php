<?php

namespace App\Services\Calendars;

use App\Models\Account;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Sabre\CalDAV\Backend\PDO as CalendarBackend;
use Sabre\VObject\Component\VCalendar;
use Sabre\VObject\Reader;
use Throwable;

/**
 * Reads and writes events for the web calendar through sabre's backend,
 * so changes made on the web reach synced devices like any other change.
 */
class CalendarEvents
{
    /**
     * Distinct colours for calendars that still have the default colour.
     */
    private const Palette = ['#2563eb', '#16a34a', '#d97706', '#9333ea', '#dc2626', '#0891b2', '#db2777', '#4d7c0f'];

    private ?CalendarBackend $backend = null;

    public function __construct(private CalendarSharing $sharing) {}

    /**
     * @return array<int, array{id: array{0: int, 1: int}, name: string, uri: string, access: string, owner: string, color: string, writable: bool}>
     */
    public function calendars(Account $account): array
    {
        $calendars = collect($this->sharing->calendarsFor($account))
            ->sortBy(fn (array $calendar) => [$calendar['access'] === 'owner' ? 0 : 1, $calendar['name']])
            ->values();

        return $calendars->map(function (array $calendar, int $index) {
            if (strtolower(substr($calendar['color'], 0, 7)) === self::Palette[0]) {
                $calendar['color'] = self::Palette[$index % count(self::Palette)];
            }

            return $calendar;
        })->all();
    }

    /**
     * Events (recurrences expanded) overlapping the given range, in the app timezone.
     *
     * @return array<int, array{title: string, start: CarbonImmutable, end: CarbonImmutable, all_day: bool, location: ?string, calendar_uri: string, calendar_name: string, color: string, object_uri: string, writable: bool, recurring: bool}>
     */
    public function between(Account $account, CarbonImmutable $start, CarbonImmutable $end): array
    {
        $timezone = new \DateTimeZone(config('groupware.timezone'));
        $events = [];

        foreach ($this->calendars($account) as $calendar) {
            $uris = $this->backend()->calendarQuery($calendar['id'], [
                'name' => 'VCALENDAR',
                'comp-filters' => [[
                    'name' => 'VEVENT',
                    'comp-filters' => [],
                    'prop-filters' => [],
                    'is-not-defined' => false,
                    'time-range' => ['start' => $start->toDateTime(), 'end' => $end->toDateTime()],
                ]],
                'prop-filters' => [],
                'is-not-defined' => false,
                'time-range' => null,
            ]);

            foreach ($this->backend()->getMultipleCalendarObjects($calendar['id'], $uris) as $object) {
                try {
                    $vcalendar = Reader::read($object['calendardata']);
                    $recurring = isset($vcalendar->VEVENT->RRULE);
                    $vcalendar = $vcalendar->expand($start->toDateTime(), $end->toDateTime(), $timezone);
                } catch (Throwable) {
                    continue;
                }

                foreach ($vcalendar->VEVENT ?? [] as $vevent) {
                    $allDay = ! $vevent->DTSTART->hasTime();
                    $eventStart = CarbonImmutable::instance($vevent->DTSTART->getDateTime($timezone))->setTimezone($timezone);
                    $eventEnd = isset($vevent->DTEND)
                        ? CarbonImmutable::instance($vevent->DTEND->getDateTime($timezone))->setTimezone($timezone)
                        : ($allDay ? $eventStart->addDay() : $eventStart);

                    $events[] = [
                        'title' => (string) ($vevent->SUMMARY ?? '(no title)'),
                        'start' => $eventStart,
                        'end' => $eventEnd,
                        'all_day' => $allDay,
                        'location' => isset($vevent->LOCATION) ? (string) $vevent->LOCATION : null,
                        'calendar_uri' => $calendar['uri'],
                        'calendar_name' => $calendar['name'],
                        'color' => $calendar['color'],
                        'object_uri' => $object['uri'],
                        'writable' => $calendar['writable'],
                        'recurring' => $recurring,
                    ];
                }
            }
        }

        usort($events, fn (array $a, array $b) => [$b['all_day'], $a['start']] <=> [$a['all_day'], $b['start']]);

        return $events;
    }

    /**
     * @param  array{title: string, date: string, all_day?: bool, start_time?: ?string, end_time?: ?string, location?: ?string, description?: ?string}  $data
     */
    public function create(Account $account, string $calendarUri, array $data): string
    {
        $calendar = $this->writableCalendar($account, $calendarUri);
        $timezone = config('groupware.timezone');
        $uid = (string) Str::uuid();

        $vcalendar = new VCalendar;
        $vevent = $vcalendar->add('VEVENT', [
            'UID' => $uid,
            'SUMMARY' => $data['title'],
            'DTSTAMP' => new \DateTime('now', new \DateTimeZone('UTC')),
        ]);

        if (! empty($data['all_day'])) {
            $day = CarbonImmutable::parse($data['date']);
            $vevent->add('DTSTART', $day->toDateTime(), ['VALUE' => 'DATE']);
            $vevent->add('DTEND', $day->addDay()->toDateTime(), ['VALUE' => 'DATE']);
        } else {
            $start = CarbonImmutable::parse($data['date'].' '.$data['start_time'], $timezone);
            $end = CarbonImmutable::parse($data['date'].' '.$data['end_time'], $timezone);
            $vevent->add('DTSTART', $start->utc()->toDateTime());
            $vevent->add('DTEND', $end->utc()->toDateTime());
        }

        if (! empty($data['location'])) {
            $vevent->add('LOCATION', $data['location']);
        }

        if (! empty($data['description'])) {
            $vevent->add('DESCRIPTION', $data['description']);
        }

        $objectUri = $uid.'.ics';
        $this->backend()->createCalendarObject($calendar['id'], $objectUri, $vcalendar->serialize());

        return $objectUri;
    }

    public function delete(Account $account, string $calendarUri, string $objectUri): void
    {
        $calendar = $this->writableCalendar($account, $calendarUri);

        if (! $this->backend()->getCalendarObject($calendar['id'], $objectUri)) {
            throw new AuthorizationException('Event not found');
        }

        $this->backend()->deleteCalendarObject($calendar['id'], $objectUri);
    }

    /**
     * @return array<string, mixed>
     */
    private function writableCalendar(Account $account, string $calendarUri): array
    {
        $calendar = collect($this->calendars($account))->firstWhere('uri', $calendarUri);

        if (! $calendar || ! $calendar['writable']) {
            throw new AuthorizationException('You cannot change this calendar');
        }

        return $calendar;
    }

    private function backend(): CalendarBackend
    {
        return $this->backend ??= new CalendarBackend(DB::connection()->getPdo());
    }
}
