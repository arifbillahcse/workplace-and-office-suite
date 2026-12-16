<?php

namespace App\Http\Controllers;

use App\Dav\CapturingSapi;
use App\Dav\DavServerFactory;
use Illuminate\Http\Request;
use Sabre\HTTP\Request as SabreRequest;
use Sabre\HTTP\Response as SabreResponse;
use Symfony\Component\HttpFoundation\Response;

/** Bridges Laravel requests into sabre/dav and back. */
class DavController extends Controller
{
    public function __invoke(Request $request, DavServerFactory $factory): Response
    {
        $server = $factory->make();

        $server->httpRequest = new SabreRequest(
            $request->getMethod(),
            $request->getRequestUri(),
            $request->headers->all(),
            $request->getContent(true),
        );
        $server->httpRequest->setBaseUrl('/dav/');
        $server->httpResponse = new SabreResponse;
        $server->sapi = new CapturingSapi;

        $server->start();

        $res = $server->httpResponse;
        $body = $res->getBodyAsString();

        return new Response($body, $res->getStatus() ?: 500, $res->getHeaders());
    }
}
