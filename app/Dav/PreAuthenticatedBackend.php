<?php

namespace App\Dav;

use App\Models\Account;
use Sabre\DAV\Auth\Backend\BackendInterface;
use Sabre\HTTP\RequestInterface;
use Sabre\HTTP\ResponseInterface;

/**
 * Authenticates internal requests as an account that already logged in to the web interface.
 */
class PreAuthenticatedBackend implements BackendInterface
{
    public function __construct(private Account $account) {}

    /**
     * @return array{0: bool, 1: string}
     */
    public function check(RequestInterface $request, ResponseInterface $response): array
    {
        return [true, $this->account->principalUri()];
    }

    public function challenge(RequestInterface $request, ResponseInterface $response): void {}
}
