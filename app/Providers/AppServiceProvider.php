<?php

namespace App\Providers;

use App\Http\Controllers\Admin\ImpersonationController;
use App\Models\Account;
use App\Services\Directory\DirectorySync;
use App\Services\Imap\ImapAuthenticator;
use App\Services\Mail\InboxReader;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(ImapAuthenticator::class, fn () => ImapAuthenticator::fromConfig());
        $this->app->scoped(DirectorySync::class);
        $this->app->bind(InboxReader::class, fn () => InboxReader::fromConfig());
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Admin rights are suspended while an admin is viewing the portal as someone else.
        Gate::define('admin', fn (Account $account) => $account->is_admin && ! session()->has(ImpersonationController::SessionKey));

        View::composer('components.layouts.app', function ($view) {
            $user = auth()->user();
            $view->with([
                'impersonating' => session()->has(ImpersonationController::SessionKey),
                'switchableAccounts' => $user && Gate::allows('admin')
                    ? Account::where('is_active', true)->whereKeyNot($user->id)->orderBy('email')->get(['email', 'display_name'])
                    : collect(),
            ]);
        });
    }
}
