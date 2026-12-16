<?php

namespace App\Dav;

use App\Models\Account;
use Sabre\HTTP\Request as SabreRequest;
use Sabre\HTTP\Response as SabreResponse;

/**
 * Runs a DAV request through the full sabre server as a given account, without HTTP.
 * The web interface uses this so ACLs and scheduling (invitations, replies,
 * cancellations) behave exactly as they do for phones and desktop clients.
 */
class InternalDavClient
{
    public function __construct(private DavServerFactory $factory) {}

    /**
     * @param  array<string, string>  $headers
     * @return array{status: int, body: string}
     */
    public function request(Account $account, string $method, string $path, string $body = '', array $headers = []): array
    {
        $server = $this->factory->make($account);

        $server->httpRequest = new SabreRequest($method, '/dav/'.ltrim($path, '/'), $headers, $body);
        $server->httpRequest->setBaseUrl('/dav/');
        $server->httpResponse = new SabreResponse;
        $server->sapi = new CapturingSapi;

        $server->start();

        return ['status' => (int) $server->httpResponse->getStatus(), 'body' => $server->httpResponse->getBodyAsString()];
    }

    public function calendarObjectPath(Account $account, string $calendarUri, string $objectUri): string
    {
        return 'calendars/'.$account->email.'/'.$calendarUri.'/'.$objectUri;
    }
}
