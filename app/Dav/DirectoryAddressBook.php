<?php

namespace App\Dav;

use Sabre\CardDAV\AddressBook;
use Sabre\CardDAV\Card;
use Sabre\DAV\Exception\NotFound;
use Sabre\DAV\INode;

/**
 * The company-wide address book, mounted read-only into every user's address book home.
 * Its cards are maintained by DirectorySync, never by clients.
 */
class DirectoryAddressBook extends AddressBook
{
    /**
     * @return array<int, array{privilege: string, principal: string, protected: bool}>
     */
    public function getACL(): array
    {
        return [
            ['privilege' => '{DAV:}read', 'principal' => '{DAV:}authenticated', 'protected' => true],
        ];
    }

    public function getChild($name): INode
    {
        $card = $this->carddavBackend->getCard($this->addressBookInfo['id'], $name);

        if (! $card) {
            throw new NotFound('Card not found');
        }

        return $this->readOnlyCard($card);
    }

    /**
     * @return array<int, Card>
     */
    public function getChildren(): array
    {
        return array_map(
            fn (array $card) => $this->readOnlyCard($card),
            $this->carddavBackend->getCards($this->addressBookInfo['id']),
        );
    }

    /**
     * @param  array<int, string>  $paths
     * @return array<int, Card>
     */
    public function getMultipleChildren(array $paths): array
    {
        return array_map(
            fn (array $card) => $this->readOnlyCard($card),
            $this->carddavBackend->getMultipleCards($this->addressBookInfo['id'], $paths),
        );
    }

    /**
     * @param  array<string, mixed>  $card
     */
    private function readOnlyCard(array $card): Card
    {
        $card['acl'] = $this->getACL();

        return new Card($this->carddavBackend, $this->addressBookInfo, $card);
    }
}
