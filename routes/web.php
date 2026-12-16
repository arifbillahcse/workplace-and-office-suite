<?php

use App\Http\Controllers\Admin\AccountController;
use App\Http\Controllers\Admin\AuthLogController;
use App\Http\Controllers\Admin\ImpersonationController;
use App\Http\Controllers\Admin\TeamCalendarController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\CalendarController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DirectoryController;
use App\Http\Controllers\InboxController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\SharingController;
use App\Http\Controllers\TransferController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:20,1')->name('login.store');
});

Route::middleware(['auth', 'active'])->group(function () {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');
    Route::delete('/impersonate', [ImpersonationController::class, 'destroy'])->name('impersonate.stop');

    Route::get('/', DashboardController::class)->name('dashboard');

    Route::get('/calendar', [CalendarController::class, 'index'])->name('calendar.index');
    Route::post('/calendar/events', [CalendarController::class, 'store'])->name('calendar.events.store');
    Route::delete('/calendar/events', [CalendarController::class, 'destroy'])->name('calendar.events.destroy');
    Route::get('/calendar/{calendar}/events/{object}/edit', [CalendarController::class, 'edit'])->name('calendar.events.edit');
    Route::put('/calendar/{calendar}/events/{object}', [CalendarController::class, 'update'])->name('calendar.events.update');
    Route::post('/calendar/{calendar}/events/{object}/respond', [CalendarController::class, 'respond'])->name('calendar.events.respond');

    Route::get('/sharing', [SharingController::class, 'index'])->name('sharing.index');
    Route::post('/sharing', [SharingController::class, 'store'])->name('sharing.store');
    Route::delete('/sharing', [SharingController::class, 'destroy'])->name('sharing.destroy');

    Route::get('/directory', DirectoryController::class)->name('directory');

    Route::get('/inbox', [InboxController::class, 'index'])->name('inbox.index');
    Route::get('/inbox/{uid}', [InboxController::class, 'show'])->whereNumber('uid')->name('inbox.show');

    Route::get('/transfer', [TransferController::class, 'index'])->name('transfer.index');
    Route::get('/transfer/calendars/{calendar}.ics', [TransferController::class, 'exportCalendar'])->name('transfer.calendar.export');
    Route::post('/transfer/calendars', [TransferController::class, 'importCalendar'])->name('transfer.calendar.import');
    Route::get('/transfer/contacts.vcf', [TransferController::class, 'exportContacts'])->name('transfer.contacts.export');
    Route::get('/transfer/directory.vcf', [TransferController::class, 'exportDirectory'])->name('transfer.directory.export');
    Route::post('/transfer/contacts', [TransferController::class, 'importContacts'])->name('transfer.contacts.import');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');

    Route::middleware('can:admin')->prefix('admin')->name('admin.')->group(function () {
        Route::get('/accounts', [AccountController::class, 'index'])->name('accounts.index');
        Route::post('/accounts/import', [AccountController::class, 'import'])->name('accounts.import');
        Route::get('/accounts/{account}/edit', [AccountController::class, 'edit'])->name('accounts.edit');
        Route::put('/accounts/{account}', [AccountController::class, 'update'])->name('accounts.update');

        Route::get('/teams', [TeamCalendarController::class, 'index'])->name('teams.index');
        Route::post('/teams', [TeamCalendarController::class, 'store'])->name('teams.store');
        Route::post('/teams/{team}/members', [TeamCalendarController::class, 'addMember'])->name('teams.members.store');
        Route::delete('/teams/{team}/members', [TeamCalendarController::class, 'removeMember'])->name('teams.members.destroy');

        Route::get('/logs', AuthLogController::class)->name('logs');

        Route::post('/impersonate', [ImpersonationController::class, 'store'])->name('impersonate');
    });
});
