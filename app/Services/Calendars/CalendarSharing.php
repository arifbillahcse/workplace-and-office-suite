<?php

namespace App\Services\Calendars;

use App\Exceptions\CalendarNotFoundException;
use App\Models\Account;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Sabre\CalDAV\Backend\PDO as CalendarBackend;
use Sabre\DAV\Sharing\Plugin as Sharing;
use Sabre\DAV\Xml\Element\Sharee;

/**
 * Shares calendars between accounts, and manages team calendars.
 * Uses sabre's own sharing tables, so shares made here and from Apple clients are the same thing.
 */
class CalendarSharing
{
    public const TeamPrincipalUri = 'principals/system/teams';

    public const Access = ['read' => Sharing::ACCESS_READ, 'readwrite' => Sharing::ACCESS_READWRITE];

    private ?CalendarBackend $backend = null;

    public function share(string $ownerPrincipal, string $calendarUri, Account $sharee, string $access, ?string $label = null): void
    {
        $calendar = $this->ownedCalendar($ownerPrincipal, $calendarUri);

        $this->backend()->updateInvites($calendar['id'], [new Sharee([
            'href' => 'mailto:'.$sharee->email,
            'principal' => $sharee->principalUri(),
            'access' => self::Access[$access] ?? throw new InvalidArgumentException('Access must be read or readwrite'),
            'properties' => ['{DAV:}displayname' => $sharee->display_name],
        ])]);

        DB::table('calendarinstances')
            ->where('calendarid', $calendar['id'][0])
            ->where('principaluri', $sharee->principalUri())
            ->update(['displayname' => $label ?? $calendar['{DAV:}displayname']]);
    }

    public function unshare(string $ownerPrincipal, string $calendarUri, Account $sharee): void
    {
        $calendar = $this->ownedCalendar($ownerPrincipal, $calendarUri);

        $this->backend()->updateInvites($calendar['id'], [new Sharee([
            'href' => 'mailto:'.$sharee->email,
            'access' => Sharing::ACCESS_NOACCESS,
        ])]);
    }

    /**
     * Create (or reuse) a team calendar and return its uri.
     */
    public function ensureTeamCalendar(string $name): string
    {
        $uri = Str::slug($name);

        if ($uri === '') {
            throw new InvalidArgumentException('Team calendar name is empty');
        }

        if (! $this->findCalendar(self::TeamPrincipalUri, $uri)) {
            $this->backend()->createCalendar(self::TeamPrincipalUri, $uri, ['{DAV:}displayname' => $name]);
        }

        return $uri;
    }

    /**
     * @return array<int, array{id: array{0: int, 1: int}, name: string, uri: string, access: string, owner: string, color: string, writable: bool}>
     */
    public function calendarsFor(Account $account): array
    {
        $calendars = $this->backend()->getCalendarsForUser($account->principalUri());

        $owners = DB::table('calendarinstances')
            ->whereIn('calendarid', array_map(fn (array $calendar) => $calendar['id'][0], $calendars))
            ->where('access', Sharing::ACCESS_SHAREDOWNER)
            ->pluck('principaluri', 'calendarid');

        return array_map(function (array $calendar) use ($owners, $account) {
            $access = match ($calendar['share-access']) {
                Sharing::ACCESS_READ => 'read',
                Sharing::ACCESS_READWRITE => 'readwrite',
                default => 'owner',
            };

            return [
                'id' => $calendar['id'],
                'name' => (string) $calendar['{DAV:}displayname'],
                'uri' => $calendar['uri'],
                'access' => $access,
                'owner' => Str::after($owners[$calendar['id'][0]] ?? $account->principalUri(), 'principals/'),
                'color' => $calendar['{http://apple.com/ns/ical/}calendar-color'] ?: '#2563eb',
                'writable' => $access !== 'read',
            ];
        }, $calendars);
    }

    /**
     * Who a calendar is shared with.
     *
     * @return array<int, array{email: string, access: string}>
     */
    public function sharees(string $ownerPrincipal, string $calendarUri): array
    {
        $calendar = $this->ownedCalendar($ownerPrincipal, $calendarUri);

        return collect($this->backend()->getInvites($calendar['id']))
            ->filter(fn (Sharee $sharee) => in_array($sharee->access, [Sharing::ACCESS_READ, Sharing::ACCESS_READWRITE], true))
            ->map(fn (Sharee $sharee) => [
                'email' => Str::after($sharee->href, 'mailto:'),
                'access' => $sharee->access === Sharing::ACCESS_READWRITE ? 'readwrite' : 'read',
            ])
            ->sortBy('email')
            ->values()
            ->all();
    }

    /**
     * @return array<int, array{name: string, uri: string, members: array<int, array{email: string, access: string}>}>
     */
    public function teamCalendars(): array
    {
        return collect($this->backend()->getCalendarsForUser(self::TeamPrincipalUri))
            ->map(fn (array $calendar) => [
                'name' => (string) $calendar['{DAV:}displayname'],
                'uri' => $calendar['uri'],
                'members' => $this->sharees(self::TeamPrincipalUri, $calendar['uri']),
            ])
            ->sortBy('name')
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function ownedCalendar(string $principal, string $uri): array
    {
        $calendar = $this->findCalendar($principal, $uri);

        if (! $calendar || ! in_array($calendar['share-access'] ?? Sharing::ACCESS_SHAREDOWNER, [Sharing::ACCESS_NOTSHARED, Sharing::ACCESS_SHAREDOWNER], true)) {
            throw new CalendarNotFoundException("Calendar '{$uri}' not found for ".Str::after($principal, 'principals/'));
        }

        return $calendar;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function findCalendar(string $principal, string $uri): ?array
    {
        return collect($this->backend()->getCalendarsForUser($principal))->firstWhere('uri', $uri);
    }

    private function backend(): CalendarBackend
    {
        return $this->backend ??= new CalendarBackend(DB::connection()->getPdo());
    }
}
