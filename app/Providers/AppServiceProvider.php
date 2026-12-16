<?php

namespace App\Providers;

use App\Services\Directory\DirectorySync;
use App\Services\Imap\ImapAuthenticator;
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
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
