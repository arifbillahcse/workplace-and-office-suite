<?php

namespace App\Dav;

use App\Services\Directory\DirectorySync;
use App\Services\Imap\ImapAuthenticator;
use Illuminate\Support\Facades\DB;
use Sabre\CalDAV;
use Sabre\CardDAV;
use Sabre\DAV;
use Sabre\DAVACL;

/** Builds the sabre/dav server on top of Laravel's database connection. */
class DavServerFactory
{
    public function make(): DAV\Server
    {
        $pdo = DB::connection()->getPdo();
        $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);

        $principals = new DAVACL\PrincipalBackend\PDO($pdo);
        $calendars = new CalDAV\Backend\PDO($pdo);
        $contacts = new CardDAV\Backend\PDO($pdo);

        $server = new DAV\Server([
            new CalDAV\Principal\Collection($principals),
            new CalDAV\CalendarRoot($principals, $calendars),
            new DirectoryAwareAddressBookRoot($principals, $contacts, app(DirectorySync::class)),
        ]);
        $server->setBaseUri('/dav/');

        $server->addPlugin(new DAV\Auth\Plugin(new ImapAuthBackend(app(ImapAuthenticator::class), new Provisioner)));
        $acl = new DAVACL\Plugin;
        $acl->hideNodesFromListings = true;
        $server->addPlugin($acl);
        $server->addPlugin(new CalDAV\Plugin);
        $server->addPlugin(new CalDAV\Schedule\Plugin);
        $server->addPlugin(new CardDAV\Plugin);
        $server->addPlugin(new DAV\Sync\Plugin);
        $server->addPlugin(new DAV\Sharing\Plugin);
        $server->addPlugin(new CalDAV\SharingPlugin);

        if (config('app.debug')) {
            $server->addPlugin(new DAV\Browser\Plugin);
        }

        return $server;
    }
}
