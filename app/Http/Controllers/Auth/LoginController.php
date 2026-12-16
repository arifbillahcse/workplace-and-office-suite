<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\LoginRequest;
use App\Services\Auth\MailboxAuthenticator;
use App\Services\Mail\SessionMailCredential;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class LoginController extends Controller
{
    public function create(): View
    {
        return view('auth.login');
    }

    public function store(LoginRequest $request, MailboxAuthenticator $authenticator): RedirectResponse
    {
        $account = $authenticator->attempt($request->validated('email'), $request->validated('password'), $request->ip());

        if (! $account) {
            $message = $authenticator->isThrottled($request->validated('email'), $request->ip())
                ? 'Too many failed attempts. Try again in 15 minutes.'
                : 'Email or password is incorrect.';

            return back()->withErrors(['email' => $message])->onlyInput('email');
        }

        Auth::login($account);
        $request->session()->regenerate();

        if (config('groupware.inbox.enabled')) {
            app(SessionMailCredential::class)->store($request->validated('password'));
        }

        return redirect()->intended(route('dashboard'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
