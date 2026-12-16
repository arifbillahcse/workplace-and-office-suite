<?php

namespace App\Dav;

use Sabre\HTTP\ResponseInterface;
use Sabre\HTTP\Sapi;

/** Stops sabre/dav from echoing output; Laravel sends the response instead. */
class CapturingSapi extends Sapi
{
    public static function sendResponse(ResponseInterface $response): void
    {
        // intentionally empty
    }
}
