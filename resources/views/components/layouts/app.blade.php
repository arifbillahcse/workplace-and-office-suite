<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ?? 'Calendar & Contacts' }} · {{ config('groupware.company_name') }}</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
    <script src="{{ asset('js/app.js') }}" defer></script>
</head>
<body>
@auth
    <header class="topbar">
        <div class="inner">
            <a class="brand" href="{{ route('dashboard') }}">{{ config('groupware.company_name') }}</a>
            <nav class="nav">
                <a href="{{ route('dashboard') }}" @class(['active' => request()->routeIs('dashboard')])>Setup</a>
                <a href="{{ route('calendar.index') }}" @class(['active' => request()->routeIs('calendar.*')])>Calendar</a>
                <a href="{{ route('sharing.index') }}" @class(['active' => request()->routeIs('sharing.*')])>Sharing</a>
                <a href="{{ route('directory') }}" @class(['active' => request()->routeIs('directory')])>Directory</a>
                <a href="{{ route('transfer.index') }}" @class(['active' => request()->routeIs('transfer.*')])>Import / export</a>
                <a href="{{ route('profile.edit') }}" @class(['active' => request()->routeIs('profile.*')])>Profile</a>
                @can('admin')
                    <a class="admin" href="{{ route('admin.accounts.index') }}" @class(['active' => request()->routeIs('admin.accounts.*')])>Accounts</a>
                    <a href="{{ route('admin.teams.index') }}" @class(['active' => request()->routeIs('admin.teams.*')])>Team calendars</a>
                    <a href="{{ route('admin.logs') }}" @class(['active' => request()->routeIs('admin.logs')])>Login log</a>
                @endcan
            </nav>
            <div class="user">
                <span>{{ auth()->user()->email }}</span>
                <form method="POST" action="{{ route('logout') }}" class="inline">
                    @csrf
                    <button class="link-button" type="submit">Log out</button>
                </form>
            </div>
        </div>
    </header>
@endauth
<main>
    @if (session('status'))
        <div class="alert ok">{{ session('status') }}</div>
    @endif
    @if ($errors->any())
        <div class="alert error"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
    @endif
    {{ $slot }}
</main>
</body>
</html>
