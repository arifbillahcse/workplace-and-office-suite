<?php

use App\Http\Controllers\DavController;
use Illuminate\Support\Facades\Route;

/*
| CalDAV / CardDAV endpoint. Loaded without the "web" middleware group
| (no sessions, no CSRF) because DAV clients authenticate with HTTP Basic.
*/
$methods = ['GET', 'HEAD', 'POST', 'PUT', 'DELETE', 'OPTIONS', 'PROPFIND', 'PROPPATCH',
    'MKCOL', 'MKCALENDAR', 'COPY', 'MOVE', 'LOCK', 'UNLOCK', 'REPORT', 'ACL'];

Route::match($methods, '/dav/{path?}', DavController::class)->where('path', '.*')->name('dav');

// Auto-discovery for iOS/macOS/DAVx5 (RFC 6764).
Route::match(['GET', 'PROPFIND'], '/.well-known/caldav', fn () => redirect('/dav/', 301));
Route::match(['GET', 'PROPFIND'], '/.well-known/carddav', fn () => redirect('/dav/', 301));
