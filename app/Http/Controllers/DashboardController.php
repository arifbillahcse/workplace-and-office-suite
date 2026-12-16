<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(Request $request): View
    {
        $email = $request->user()->email;

        return view('dashboard', [
            'server' => parse_url(config('app.url'), PHP_URL_HOST) ?: $request->getHost(),
            'davUrl' => url('/dav/'),
            'calendarUrl' => url("/dav/calendars/{$email}/personal/"),
            'contactsUrl' => url("/dav/addressbooks/{$email}/contacts/"),
            'directoryUrl' => url("/dav/addressbooks/{$email}/directory/"),
        ]);
    }
}
