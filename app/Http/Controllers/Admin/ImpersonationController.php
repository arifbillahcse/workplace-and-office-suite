<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\ImpersonateRequest;
use App\Models\Account;
use App\Models\AuthLog;
use App\Services\Mail\SessionMailCredential;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Lets an admin open the portal as another account (calendars and contacts only;
 * the portal never touches mail). Every switch is written to the login log.
 */
class ImpersonationController extends Controller
{
    public const SessionKey = 'impersonator_id';

    public function store(ImpersonateRequest $request): RedirectResponse
    {
        $admin = $request->user();
        $target = Account::where('email', $request->validated('email'))->firstOrFail();

        AuthLog::create(['email' => $target->email, 'ip' => $request->ip(), 'result' => AuthLog::Impersonated, 'actor' => $admin->email]);

        app(SessionMailCredential::class)->stash();
        Auth::login($target);
        $request->session()->regenerate();
        $request->session()->put(self::SessionKey, $admin->id);

        return redirect()->route('dashboard')->with('status', "You are now viewing the portal as {$target->email}.");
    }

    public function destroy(Request $request): RedirectResponse
    {
        $admin = Account::find($request->session()->pull(self::SessionKey));

        if (! $admin || ! $admin->is_admin || ! $admin->is_active) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login');
        }

        Auth::login($admin);
        $request->session()->regenerate();
        app(SessionMailCredential::class)->restore();

        return redirect()->route('admin.accounts.index')->with('status', 'Back to your own account.');
    }
}
