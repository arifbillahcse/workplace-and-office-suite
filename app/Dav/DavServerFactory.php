<?php

namespace App\Dav;

use App\Models\Account;
use App\Services\Auth\MailboxAuthenticator;
use App\Services\Directory\DirectorySync;
use Illuminate\Support\Facades\DB;
use Sabre\CalDAV;
use Sabre\CardDAV;
use Sabre\DAV;
use Sabre\DAVACL;

/** Builds the sabre/dav server on top of Laravel's database connection. */
class DavServerFactory
{
    /**
     * @param  Account|null  $actingAs  run as an already-authenticated web user (internal requests)
     */
    public function make(?Account $actingAs = null): DAV\Server
    {
        DAV\Server::$exposeVersion = false;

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

        $server->addPlugin(new DAV\Auth\Plugin($actingAs
            ? new PreAuthenticatedBackend($actingAs)
            : new ImapAuthBackend(app(MailboxAuthenticator::class))));
        $acl = new DAVACL\Plugin;
        $acl->hideNodesFromListings = true;
        $server->addPlugin($acl);
        $server->addPlugin(new CalDAV\Plugin);
        $server->addPlugin(new CalDAV\Schedule\Plugin);
        $server->addPlugin(new LaravelIMipPlugin);
        $server->addPlugin(new CardDAV\Plugin);
        $server->addPlugin(new DAV\Sync\Plugin);
        $server->addPlugin(new DAV\Sharing\Plugin);
        $server->addPlugin(new CalDAV\SharingPlugin);

        if (config('app.debug') && ! $actingAs) {
            $server->addPlugin(new DAV\Browser\Plugin);
        }

        return $server;
    }
}
