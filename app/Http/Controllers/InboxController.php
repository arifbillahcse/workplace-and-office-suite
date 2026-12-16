<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Admin\ImpersonationController;
use App\Services\Mail\InboxReader;
use App\Services\Mail\MailboxLoginFailed;
use App\Services\Mail\SessionMailCredential;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use RuntimeException;

/**
 * Read-only view of the user's own INBOX. Replying and everything else happens in webmail.
 */
class InboxController extends Controller
{
    public function __construct(private InboxReader $reader, private SessionMailCredential $credential) {}

    public function index(Request $request): View
    {
        $problem = $this->unavailableReason($request);
        $messages = [];

        if ($problem === null) {
            try {
                $messages = $this->reader->recent($request->user()->email, $this->credential->password(), (int) config('groupware.inbox.limit'));
            } catch (MailboxLoginFailed) {
                $this->credential->forget();
                $problem = 'password';
            } catch (RuntimeException $exception) {
                Log::warning('Inbox: mail server unavailable', ['email' => $request->user()->email, 'error' => $exception->getMessage()]);
                $problem = 'server';
            }
        }

        return view('inbox.index', [
            'messages' => $messages,
            'problem' => $problem,
            'webmailUrl' => config('groupware.inbox.webmail_url'),
        ]);
    }

    public function show(Request $request, int $uid): View
    {
        $problem = $this->unavailableReason($request);
        $result = null;

        if ($problem === null) {
            try {
                $result = $this->reader->message($request->user()->email, $this->credential->password(), $uid, (int) config('groupware.inbox.max_message_mb') * 1024 * 1024);
            } catch (MailboxLoginFailed) {
                $this->credential->forget();
                $problem = 'password';
            } catch (RuntimeException $exception) {
                Log::warning('Inbox: mail server unavailable', ['email' => $request->user()->email, 'error' => $exception->getMessage()]);
                $problem = 'server';
            }

            abort_if($problem === null && $result === null, 404);
        }

        return view('inbox.show', [
            'result' => $result,
            'problem' => $problem,
            'webmailUrl' => config('groupware.inbox.webmail_url'),
            'showHtml' => $request->query('view') !== 'text',
        ]);
    }

    /**
     * Why the inbox cannot be read right now, or null when it can.
     */
    private function unavailableReason(Request $request): ?string
    {
        if ($request->session()->has(ImpersonationController::SessionKey)) {
            return 'impersonating';
        }

        return $this->credential->password() === null ? 'password' : null;
    }
}
