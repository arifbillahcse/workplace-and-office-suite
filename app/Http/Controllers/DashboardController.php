<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Admin\ImpersonationController;
use App\Services\Mail\InboxReader;
use App\Services\Mail\SessionMailCredential;
use Illuminate\Http\Request;
use Illuminate\View\View;
use RuntimeException;

class DashboardController extends Controller
{
    public function __invoke(Request $request, InboxReader $reader, SessionMailCredential $credential): View
    {
        $email = $request->user()->email;

        return view('dashboard', [
            'server' => parse_url(config('app.url'), PHP_URL_HOST) ?: $request->getHost(),
            'davUrl' => url('/dav/'),
            'calendarUrl' => url("/dav/calendars/{$email}/personal/"),
            'contactsUrl' => url("/dav/addressbooks/{$email}/contacts/"),
            'directoryUrl' => url("/dav/addressbooks/{$email}/directory/"),
            'unreadCount' => $this->unreadCount($request, $reader, $credential),
        ]);
    }

    /**
     * Unread messages in the user's inbox, or null when it cannot be read right now.
     */
    private function unreadCount(Request $request, InboxReader $reader, SessionMailCredential $credential): ?int
    {
        $password = $credential->password();

        if (! config('groupware.inbox.enabled') || $password === null || $request->session()->has(ImpersonationController::SessionKey)) {
            return null;
        }

        try {
            return $reader->unseenCount($request->user()->email, $password);
        } catch (RuntimeException) {
            return null;
        }
    }
}
