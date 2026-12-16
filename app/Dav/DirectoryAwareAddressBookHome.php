<?php

namespace App\Dav;

use App\Services\Directory\DirectorySync;
use Sabre\CardDAV\AddressBookHome;
use Sabre\CardDAV\Backend\BackendInterface;
use Sabre\DAV\INode;

/**
 * A user's address book home, plus the shared company directory.
 */
class DirectoryAwareAddressBookHome extends AddressBookHome
{
    public function __construct(BackendInterface $carddavBackend, string $principalUri, private DirectorySync $directory)
    {
        parent::__construct($carddavBackend, $principalUri);
    }

    /**
     * @return array<int, INode>
     */
    public function getChildren(): array
    {
        $children = parent::getChildren();
        $children[] = new DirectoryAddressBook($this->carddavBackend, $this->directory->addressBookInfo());

        return $children;
    }
}
