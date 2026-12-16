<?php

namespace App\Services\Directory;

use App\Models\Account;
use Illuminate\Support\Facades\DB;
use Sabre\CardDAV\Backend\PDO as CardBackend;
use Sabre\VObject\Component\VCard;

/**
 * Keeps the company directory address book in step with the accounts table.
 * Writes go through sabre's backend so clients receive proper sync tokens.
 */
class DirectorySync
{
    public const PrincipalUri = 'principals/system/directory';

    public const AddressBookUri = 'directory';

    private ?CardBackend $backend = null;

    /**
     * The directory address book row (read fresh: it carries the current sync token).
     *
     * @return array<string, mixed>
     */
    public function addressBookInfo(): array
    {
        $find = fn () => collect($this->backend()->getAddressBooksForUser(self::PrincipalUri))->firstWhere('uri', self::AddressBookUri);

        $info = $find();

        if (! $info) {
            $this->backend()->createAddressBook(self::PrincipalUri, self::AddressBookUri, [
                '{DAV:}displayname' => config('groupware.directory_name'),
            ]);
            $info = $find();
        }

        return $info;
    }

    public function syncAccount(Account $account): void
    {
        $bookId = $this->addressBookInfo()['id'];
        $uri = $this->cardUri($account);
        $existing = $this->backend()->getCard($bookId, $uri);

        if (! $account->exists || ! $account->is_active || ! $account->in_directory) {
            if ($existing) {
                $this->backend()->deleteCard($bookId, $uri);
            }

            return;
        }

        $data = $this->vcard($account);

        if (! $existing) {
            $this->backend()->createCard($bookId, $uri, $data);
        } elseif ($existing['carddata'] !== $data) {
            $this->backend()->updateCard($bookId, $uri, $data);
        }
    }

    /**
     * Rebuild the whole directory; removes cards of deleted accounts.
     *
     * @return array{synced: int, removed: int}
     */
    public function syncAll(): array
    {
        $bookId = $this->addressBookInfo()['id'];
        $valid = [];

        Account::query()->orderBy('id')->each(function (Account $account) use (&$valid) {
            $this->syncAccount($account);
            $valid[$this->cardUri($account)] = true;
        });

        $removed = 0;
        foreach ($this->backend()->getCards($bookId) as $card) {
            if (! isset($valid[$card['uri']])) {
                $this->backend()->deleteCard($bookId, $card['uri']);
                $removed++;
            }
        }

        return ['synced' => count($valid), 'removed' => $removed];
    }

    public function vcard(Account $account): string
    {
        $card = new VCard([
            'VERSION' => '3.0',
            'UID' => 'account-'.$account->id,
            'FN' => $account->display_name,
            'N' => [$this->lastName($account->display_name), $this->firstName($account->display_name), '', '', ''],
            'ORG' => array_values(array_filter([config('groupware.company_name'), $account->department])),
        ]);
        $card->add('EMAIL', $account->email, ['TYPE' => ['WORK', 'INTERNET']]);

        if ($account->job_title) {
            $card->add('TITLE', $account->job_title);
        }

        if ($account->phone) {
            $card->add('TEL', $account->phone, ['TYPE' => 'WORK']);
        }

        return $card->serialize();
    }

    private function cardUri(Account $account): string
    {
        return 'account-'.$account->id.'.vcf';
    }

    private function firstName(string $name): string
    {
        return str_contains($name, ' ') ? substr($name, 0, strrpos($name, ' ')) : $name;
    }

    private function lastName(string $name): string
    {
        return str_contains($name, ' ') ? substr($name, strrpos($name, ' ') + 1) : '';
    }

    private function backend(): CardBackend
    {
        return $this->backend ??= new CardBackend(DB::connection()->getPdo());
    }
}
