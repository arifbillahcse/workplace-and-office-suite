<?php

namespace App\Dav;

use App\Services\Directory\DirectorySync;
use Sabre\CardDAV\AddressBookRoot;
use Sabre\CardDAV\Backend\BackendInterface;
use Sabre\DAV\INode;
use Sabre\DAVACL\PrincipalBackend\BackendInterface as PrincipalBackend;

class DirectoryAwareAddressBookRoot extends AddressBookRoot
{
    public function __construct(PrincipalBackend $principalBackend, BackendInterface $carddavBackend, private DirectorySync $directory)
    {
        parent::__construct($principalBackend, $carddavBackend);
    }

    /**
     * @param  array<string, mixed>  $principal
     */
    public function getChildForPrincipal(array $principal): INode
    {
        return new DirectoryAwareAddressBookHome($this->carddavBackend, $principal['uri'], $this->directory);
    }
}
