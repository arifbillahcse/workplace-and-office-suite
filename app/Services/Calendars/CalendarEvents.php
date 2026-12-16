<?php

namespace App\Services\Calendars;

use App\Dav\InternalDavClient;
use App\Models\Account;
use Carbon\CarbonImmutable;
use DateTimeZone;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Sabre\CalDAV\Backend\PDO as CalendarBackend;
use Sabre\VObject\Component\VCalendar;
use Sabre\VObject\Component\VEvent;
use Sabre\VObject\Reader;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

/**
 * Reads events for the web calendar, and writes them through the internal DAV client
 * so invitations, replies and cancellations are sent exactly as for synced devices.
 */
class CalendarEvents
{
    /**
     * Distinct colours for calendars that still have the default colour.
     */
    private const Palette = ['#2563eb', '#16a34a', '#d97706', '#9333ea', '#dc2626', '#0891b2', '#db2777', '#4d7c0f'];

    public const Statuses = ['ACCEPTED', 'TENTATIVE', 'DECLINED'];

    private ?CalendarBackend $backend = null;

    public function __construct(private CalendarSharing $sharing, private InternalDavClient $dav) {}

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
     * Events (recurrences expanded) overlapping the given range, in the calendar timezone.
     *
     * @return array<int, array<string, mixed>>
     */
    public function between(Account $account, CarbonImmutable $start, CarbonImmutable $end): array
    {
        $timezone = $this->timezone();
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
                    $master = $vcalendar->VEVENT;
                    $recurring = isset($master->RRULE);
                    $meta = $this->schedulingInfo($master, $account);
                    $expanded = $vcalendar->expand($start->toDateTime(), $end->toDateTime(), $timezone);
                } catch (Throwable) {
                    continue;
                }

                foreach ($expanded->VEVENT ?? [] as $vevent) {
                    [$eventStart, $eventEnd, $allDay] = $this->times($vevent, $timezone);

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
                        'cancelled' => strtoupper((string) ($vevent->STATUS ?? '')) === 'CANCELLED',
                    ] + $meta;
                }
            }
        }

        usort($events, fn (array $a, array $b) => [$b['all_day'], $a['start']] <=> [$a['all_day'], $b['start']]);

        return $events;
    }

    /**
     * One event, ready for the edit form.
     *
     * @return array<string, mixed>
     */
    public function find(Account $account, string $calendarUri, string $objectUri): array
    {
        $calendar = $this->visibleCalendar($account, $calendarUri);
        $vcalendar = $this->load($calendar, $objectUri);
        $vevent = $vcalendar->VEVENT;
        [$start, $end, $allDay] = $this->times($vevent, $this->timezone());

        $alarm = $vevent->VALARM ?? null;
        $reminder = null;

        if ($alarm && isset($alarm->TRIGGER) && preg_match('/^-PT?(?:(\d+)D)?T?(?:(\d+)H)?(?:(\d+)M)?$/', (string) $alarm->TRIGGER, $m)) {
            $reminder = ((int) ($m[1] ?? 0)) * 1440 + ((int) ($m[2] ?? 0)) * 60 + (int) ($m[3] ?? 0);
        }

        return [
            'calendar' => $calendar,
            'object_uri' => $objectUri,
            'title' => (string) ($vevent->SUMMARY ?? ''),
            'date' => $start->toDateString(),
            'all_day' => $allDay,
            'start_time' => $allDay ? '09:00' : $start->format('H:i'),
            'end_time' => $allDay ? '10:00' : $end->format('H:i'),
            'location' => (string) ($vevent->LOCATION ?? ''),
            'description' => (string) ($vevent->DESCRIPTION ?? ''),
            'reminder' => $reminder,
            'recurring' => isset($vevent->RRULE),
            'attendees' => collect($vevent->ATTENDEE ?? [])->map(fn ($attendee) => [
                'email' => $this->email((string) $attendee),
                'name' => (string) ($attendee['CN'] ?? ''),
                'status' => strtoupper((string) ($attendee['PARTSTAT'] ?? 'NEEDS-ACTION')),
            ])->reject(fn (array $attendee) => $attendee['email'] === $this->organizerEmail($vevent))->values()->all(),
        ] + $this->schedulingInfo($vevent, $account);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(Account $account, string $calendarUri, array $data): string
    {
        $this->writableCalendar($account, $calendarUri);

        $uid = (string) Str::uuid();
        $vcalendar = new VCalendar;
        $vevent = $vcalendar->add('VEVENT', ['UID' => $uid]);
        $this->applyDetails($vevent, $account, $data, lockTimes: false);

        $objectUri = $uid.'.ics';
        $this->put($account, $calendarUri, $objectUri, $vcalendar->serialize(), ['If-None-Match' => '*']);

        return $objectUri;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Account $account, string $calendarUri, string $objectUri, array $data): void
    {
        $calendar = $this->writableCalendar($account, $calendarUri);
        $vcalendar = $this->load($calendar, $objectUri);
        $master = $vcalendar->VEVENT;

        if ($this->schedulingInfo($master, $account)['is_invitation']) {
            throw new AuthorizationException('Only the organizer can change this event. You can reply to it instead.');
        }

        $this->applyDetails($master, $account, $data, lockTimes: isset($master->RRULE));
        $master->SEQUENCE = ((int) (string) ($master->SEQUENCE ?? 0)) + 1;

        $this->put($account, $calendarUri, $objectUri, $vcalendar->serialize());
    }

    public function delete(Account $account, string $calendarUri, string $objectUri): void
    {
        $calendar = $this->writableCalendar($account, $calendarUri);
        $this->load($calendar, $objectUri);

        $this->send($account, 'DELETE', $calendarUri, $objectUri);
    }

    /**
     * Accept, decline or tentatively accept an invitation; the organizer is told automatically.
     */
    public function respond(Account $account, string $calendarUri, string $objectUri, string $status): void
    {
        $calendar = $this->visibleCalendar($account, $calendarUri);
        $vcalendar = $this->load($calendar, $objectUri);
        $found = false;

        foreach ($vcalendar->VEVENT as $vevent) {
            foreach ($vevent->ATTENDEE ?? [] as $attendee) {
                if ($this->email((string) $attendee) === $account->email) {
                    $attendee['PARTSTAT'] = $status;
                    unset($attendee['RSVP']);
                    $found = true;
                }
            }
        }

        if (! $found) {
            throw new AuthorizationException('You are not invited to this event.');
        }

        $this->put($account, $calendarUri, $objectUri, $vcalendar->serialize());
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function applyDetails(VEvent $vevent, Account $account, array $data, bool $lockTimes): void
    {
        $vevent->SUMMARY = $data['title'];
        $vevent->DTSTAMP = new \DateTime('now', new DateTimeZone('UTC'));

        if (! $lockTimes) {
            unset($vevent->DTSTART, $vevent->DTEND, $vevent->DURATION);

            if (! empty($data['all_day'])) {
                $day = CarbonImmutable::parse($data['date']);
                $vevent->add('DTSTART', $day->toDateTime(), ['VALUE' => 'DATE']);
                $vevent->add('DTEND', $day->addDay()->toDateTime(), ['VALUE' => 'DATE']);
            } else {
                $timezone = config('groupware.timezone');
                $vevent->add('DTSTART', CarbonImmutable::parse($data['date'].' '.$data['start_time'], $timezone)->utc()->toDateTime());
                $vevent->add('DTEND', CarbonImmutable::parse($data['date'].' '.$data['end_time'], $timezone)->utc()->toDateTime());
            }
        }

        foreach (['LOCATION' => 'location', 'DESCRIPTION' => 'description'] as $property => $field) {
            unset($vevent->{$property});

            if (! empty($data[$field])) {
                $vevent->add($property, $data[$field]);
            }
        }

        unset($vevent->VALARM);

        if (! empty($data['reminder'])) {
            $vevent->add('VALARM', [
                'ACTION' => 'DISPLAY',
                'DESCRIPTION' => $data['title'],
                'TRIGGER' => '-PT'.(int) $data['reminder'].'M',
            ]);
        }

        $this->applyAttendees($vevent, $account, $data['attendees'] ?? []);
    }

    /**
     * @param  array<int, string>  $emails
     */
    private function applyAttendees(VEvent $vevent, Account $account, array $emails): void
    {
        $previous = collect($vevent->ATTENDEE ?? [])->mapWithKeys(fn ($attendee) => [
            $this->email((string) $attendee) => strtoupper((string) ($attendee['PARTSTAT'] ?? 'NEEDS-ACTION')),
        ]);

        unset($vevent->ORGANIZER, $vevent->ATTENDEE);

        $emails = collect($emails)->map(fn ($email) => strtolower(trim($email)))->filter()->reject(fn ($email) => $email === $account->email)->unique();

        if ($emails->isEmpty()) {
            return;
        }

        $names = Account::whereIn('email', $emails)->pluck('display_name', 'email');

        $vevent->add('ORGANIZER', 'mailto:'.$account->email, ['CN' => $account->display_name]);
        $vevent->add('ATTENDEE', 'mailto:'.$account->email, ['CN' => $account->display_name, 'PARTSTAT' => 'ACCEPTED', 'ROLE' => 'CHAIR']);

        foreach ($emails as $email) {
            $vevent->add('ATTENDEE', 'mailto:'.$email, array_filter([
                'CN' => $names[$email] ?? null,
                'PARTSTAT' => $previous[$email] ?? 'NEEDS-ACTION',
                'ROLE' => 'REQ-PARTICIPANT',
                'RSVP' => ($previous[$email] ?? 'NEEDS-ACTION') === 'NEEDS-ACTION' ? 'TRUE' : null,
            ]));
        }
    }

    /**
     * @return array{organizer: ?string, is_invitation: bool, my_status: ?string, attendee_count: int}
     */
    private function schedulingInfo(VEvent $vevent, Account $account): array
    {
        $organizer = $this->organizerEmail($vevent);
        $myStatus = null;

        foreach ($vevent->ATTENDEE ?? [] as $attendee) {
            if ($this->email((string) $attendee) === $account->email) {
                $myStatus = strtoupper((string) ($attendee['PARTSTAT'] ?? 'NEEDS-ACTION'));
            }
        }

        return [
            'organizer' => $organizer,
            'is_invitation' => $organizer !== null && $organizer !== $account->email && $myStatus !== null,
            'my_status' => $myStatus,
            'attendee_count' => count($vevent->ATTENDEE ?? []),
        ];
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable, 2: bool}
     */
    private function times(VEvent $vevent, DateTimeZone $timezone): array
    {
        $allDay = ! $vevent->DTSTART->hasTime();
        $start = CarbonImmutable::instance($vevent->DTSTART->getDateTime($timezone))->setTimezone($timezone);
        $end = isset($vevent->DTEND)
            ? CarbonImmutable::instance($vevent->DTEND->getDateTime($timezone))->setTimezone($timezone)
            : ($allDay ? $start->addDay() : $start);

        return [$start, $end, $allDay];
    }

    private function organizerEmail(VEvent $vevent): ?string
    {
        return isset($vevent->ORGANIZER) ? $this->email((string) $vevent->ORGANIZER) : null;
    }

    private function email(string $uri): string
    {
        return strtolower(preg_replace('/^mailto:/i', '', trim($uri)));
    }

    /**
     * @param  array<string, mixed>  $calendar
     */
    private function load(array $calendar, string $objectUri): VCalendar
    {
        $object = $this->backend()->getCalendarObject($calendar['id'], $objectUri);

        if (! $object) {
            throw new NotFoundHttpException('Event not found.');
        }

        return Reader::read($object['calendardata']);
    }

    /**
     * @param  array<string, string>  $headers
     */
    private function put(Account $account, string $calendarUri, string $objectUri, string $ics, array $headers = []): void
    {
        $this->send($account, 'PUT', $calendarUri, $objectUri, $ics, $headers + ['Content-Type' => 'text/calendar; charset=utf-8']);
    }

    /**
     * @param  array<string, string>  $headers
     */
    private function send(Account $account, string $method, string $calendarUri, string $objectUri, string $body = '', array $headers = []): void
    {
        $response = $this->dav->request($account, $method, $this->dav->calendarObjectPath($account, $calendarUri, $objectUri), $body, $headers);

        if ($response['status'] === 403) {
            throw new AuthorizationException('You cannot change this calendar.');
        }

        if ($response['status'] >= 300) {
            throw new RuntimeException("Calendar server returned {$response['status']}: ".strip_tags($response['body']));
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function visibleCalendar(Account $account, string $calendarUri): array
    {
        return collect($this->calendars($account))->firstWhere('uri', $calendarUri)
            ?? throw new NotFoundHttpException('Calendar not found.');
    }

    /**
     * @return array<string, mixed>
     */
    private function writableCalendar(Account $account, string $calendarUri): array
    {
        $calendar = $this->visibleCalendar($account, $calendarUri);

        if (! $calendar['writable']) {
            throw new AuthorizationException('You cannot change this calendar.');
        }

        return $calendar;
    }

    private function timezone(): DateTimeZone
    {
        return new DateTimeZone(config('groupware.timezone'));
    }

    private function backend(): CalendarBackend
    {
        return $this->backend ??= new CalendarBackend(DB::connection()->getPdo());
    }
}
