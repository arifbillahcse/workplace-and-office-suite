<?php

namespace App\Services\Transfer;

use App\Models\Account;
use App\Services\Calendars\CalendarEvents;
use App\Services\Directory\DirectorySync;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Sabre\CalDAV\Backend\PDO as CalendarBackend;
use Sabre\CardDAV\Backend\PDO as CardBackend;
use Sabre\VObject\Component\VCalendar;
use Sabre\VObject\Reader;
use Sabre\VObject\Splitter\ICalendar as CalendarSplitter;
use Sabre\VObject\Splitter\VCard as CardSplitter;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

/**
 * Import and export of .ics calendars and .vcf contacts, for moving data off old
 * local-only calendars and address books. Imports write straight to storage, so
 * importing old meetings never re-sends invitations to their attendees.
 */
class DataTransfer
{
    private ?CalendarBackend $calendars = null;

    private ?CardBackend $cards = null;

    public function __construct(private CalendarEvents $events, private DirectorySync $directory) {}

    public function exportCalendar(Account $account, string $calendarUri): string
    {
        $calendar = $this->calendar($account, $calendarUri);
        $merged = new VCalendar(['X-WR-CALNAME' => $calendar['name']]);
        $timezones = [];

        foreach ($this->calendarBackend()->getCalendarObjects($calendar['id']) as $summary) {
            $object = $this->calendarBackend()->getCalendarObject($calendar['id'], $summary['uri']);

            try {
                $vcalendar = Reader::read($object['calendardata'], Reader::OPTION_FORGIVING);
            } catch (Throwable) {
                continue;
            }

            foreach ($vcalendar->getComponents() as $component) {
                if ($component->name === 'VTIMEZONE') {
                    $tzid = (string) $component->TZID;

                    if (isset($timezones[$tzid])) {
                        continue;
                    }
                    $timezones[$tzid] = true;
                }

                $merged->add(clone $component);
            }
        }

        return $merged->serialize();
    }

    /**
     * @return array{imported: int, updated: int, failed: int}
     */
    public function importCalendar(Account $account, string $calendarUri, string $path): array
    {
        $calendar = $this->calendar($account, $calendarUri);

        if (! $calendar['writable']) {
            throw new AuthorizationException('You cannot change this calendar.');
        }

        $result = ['imported' => 0, 'updated' => 0, 'failed' => 0];
        $handle = fopen($path, 'r');

        try {
            $splitter = new CalendarSplitter($handle, Reader::OPTION_FORGIVING);

            while (true) {
                try {
                    $object = $splitter->getNext();
                } catch (Throwable) {
                    $result['failed']++;

                    break;
                }

                if (! $object) {
                    break;
                }

                try {
                    $component = $object->VEVENT ?? $object->VTODO;
                    $uid = (string) ($component->UID ?? '');

                    if ($uid === '') {
                        $uid = (string) Str::uuid();
                        $component->UID = $uid;
                    }

                    $uri = $this->objectUri($uid, 'ics');

                    if ($this->calendarBackend()->getCalendarObject($calendar['id'], $uri)) {
                        $this->calendarBackend()->updateCalendarObject($calendar['id'], $uri, $object->serialize());
                        $result['updated']++;
                    } else {
                        $this->calendarBackend()->createCalendarObject($calendar['id'], $uri, $object->serialize());
                        $result['imported']++;
                    }
                } catch (Throwable) {
                    $result['failed']++;
                }
            }
        } finally {
            fclose($handle);
        }

        return $result;
    }

    public function exportContacts(Account $account): string
    {
        $book = $this->personalAddressBook($account);

        return $this->concatenateCards($book['id']);
    }

    public function exportDirectory(): string
    {
        return $this->concatenateCards($this->directory->addressBookInfo()['id']);
    }

    /**
     * @return array{imported: int, updated: int, failed: int}
     */
    public function importContacts(Account $account, string $path): array
    {
        $book = $this->personalAddressBook($account);
        $result = ['imported' => 0, 'updated' => 0, 'failed' => 0];
        $handle = fopen($path, 'r');

        try {
            $splitter = new CardSplitter($handle, Reader::OPTION_FORGIVING);

            while (true) {
                try {
                    $card = $splitter->getNext();
                } catch (Throwable) {
                    $result['failed']++;

                    break;
                }

                if (! $card) {
                    break;
                }

                try {
                    if (! isset($card->FN)) {
                        $result['failed']++;

                        continue;
                    }

                    if (! isset($card->UID) || (string) $card->UID === '') {
                        $card->UID = (string) Str::uuid();
                    }

                    $uri = $this->objectUri((string) $card->UID, 'vcf');

                    if ($this->cardBackend()->getCard($book['id'], $uri)) {
                        $this->cardBackend()->updateCard($book['id'], $uri, $card->serialize());
                        $result['updated']++;
                    } else {
                        $this->cardBackend()->createCard($book['id'], $uri, $card->serialize());
                        $result['imported']++;
                    }
                } catch (Throwable) {
                    $result['failed']++;
                }
            }
        } finally {
            fclose($handle);
        }

        return $result;
    }

    private function concatenateCards(int|string $addressBookId): string
    {
        return collect($this->cardBackend()->getCards($addressBookId))
            ->map(fn (array $card) => $this->cardBackend()->getCard($addressBookId, $card['uri'])['carddata'] ?? '')
            ->map(fn (string $data) => rtrim($data)."\r\n")
            ->implode('');
    }

    /**
     * A safe, stable object name for a UID (same UID imported twice updates instead of duplicating).
     */
    private function objectUri(string $uid, string $extension): string
    {
        $safe = preg_replace('/[^A-Za-z0-9._@-]/', '', $uid);

        return ($safe !== '' && strlen($safe) <= 200 && $safe === $uid ? $safe : sha1($uid)).'.'.$extension;
    }

    /**
     * @return array<string, mixed>
     */
    private function calendar(Account $account, string $calendarUri): array
    {
        return collect($this->events->calendars($account))->firstWhere('uri', $calendarUri)
            ?? throw new NotFoundHttpException('Calendar not found.');
    }

    /**
     * @return array<string, mixed>
     */
    private function personalAddressBook(Account $account): array
    {
        return collect($this->cardBackend()->getAddressBooksForUser($account->principalUri()))->firstWhere('uri', 'contacts')
            ?? throw new NotFoundHttpException('Address book not found.');
    }

    private function calendarBackend(): CalendarBackend
    {
        return $this->calendars ??= new CalendarBackend(DB::connection()->getPdo());
    }

    private function cardBackend(): CardBackend
    {
        return $this->cards ??= new CardBackend(DB::connection()->getPdo());
    }
}
