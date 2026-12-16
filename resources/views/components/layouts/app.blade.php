<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ?? 'Calendar & Contacts' }} · {{ config('groupware.company_name') }}</title>
    <link rel="stylesheet" href="{{ asset('css/app.css').'?v='.filemtime(public_path('css/app.css')) }}">
    <script src="{{ asset('js/app.js').'?v='.filemtime(public_path('js/app.js')) }}" defer></script>
</head>
<body @class(['guest' => auth()->guest()])>
@auth
    @php($user = auth()->user())
    @php($initials = collect(preg_split('/[\s._-]+/', $user->display_name ?: strstr($user->email, '@', true)))->filter()->take(2)->map(fn ($part) => mb_strtoupper(mb_substr($part, 0, 1)))->implode(''))
    <div class="shell">
        <aside class="sidebar" id="sidebar">
            <a class="brand" href="{{ route('dashboard') }}">
                <span class="brand-mark"><x-icon name="calendar" /></span>
                <span class="brand-text">{{ config('groupware.company_name') }}<small>Workplace</small></span>
            </a>

            @if ($switchableAccounts->isNotEmpty())
                <form method="POST" action="{{ route('admin.impersonate') }}" class="switcher">
                    @csrf
                    <label for="switch-email">Open account</label>
                    <div class="switcher-row">
                        <input id="switch-email" type="search" name="email" list="switch-accounts" placeholder="Search mailboxes…" title="{{ $switchableAccounts->count() }} mailboxes" autocomplete="off" required>
                        <button class="icon-button" type="submit" title="Open" aria-label="Open account"><x-icon name="arrow" /></button>
                    </div>
                    <datalist id="switch-accounts">
                        @foreach ($switchableAccounts as $switchable)
                            <option value="{{ $switchable->email }}">{{ $switchable->display_name }}</option>
                        @endforeach
                    </datalist>
                </form>
            @endif

            <nav class="nav">
                <span class="nav-label">Workspace</span>
                <a href="{{ route('dashboard') }}" @class(['active' => request()->routeIs('dashboard')])><x-icon name="home" /> Setup</a>
                @if (config('groupware.inbox.enabled'))
                    <a href="{{ route('inbox.index') }}" @class(['active' => request()->routeIs('inbox.*')])><x-icon name="mail" /> Inbox</a>
                @endif
                <a href="{{ route('calendar.index') }}" @class(['active' => request()->routeIs('calendar.*')])><x-icon name="calendar" /> Calendar</a>
                <a href="{{ route('directory') }}" @class(['active' => request()->routeIs('directory')])><x-icon name="users" /> Directory</a>
                <a href="{{ route('sharing.index') }}" @class(['active' => request()->routeIs('sharing.*')])><x-icon name="share" /> Sharing</a>
                <a href="{{ route('transfer.index') }}" @class(['active' => request()->routeIs('transfer.*')])><x-icon name="transfer" /> Import / export</a>
                <a href="{{ route('profile.edit') }}" @class(['active' => request()->routeIs('profile.*')])><x-icon name="user" /> Profile</a>

                @can('admin')
                    <span class="nav-label">Administration</span>
                    <a href="{{ route('admin.accounts.index') }}" @class(['active' => request()->routeIs('admin.accounts.*')])><x-icon name="shield" /> Accounts</a>
                    <a href="{{ route('admin.teams.index') }}" @class(['active' => request()->routeIs('admin.teams.*')])><x-icon name="team" /> Team calendars</a>
                    <a href="{{ route('admin.logs') }}" @class(['active' => request()->routeIs('admin.logs')])><x-icon name="log" /> Login log</a>
                @endcan
            </nav>

            <div class="sidebar-user">
                <span class="avatar">{{ $initials }}</span>
                <span class="who">
                    <strong>{{ $user->display_name ?: strstr($user->email, '@', true) }}</strong>
                    <small>{{ $user->email }}</small>
                </span>
                <form method="POST" action="{{ route('logout') }}" class="inline">
                    @csrf
                    <button class="icon-button" type="submit" title="Log out" aria-label="Log out"><x-icon name="logout" /></button>
                </form>
            </div>
        </aside>

        <div class="content">
            <header class="mobilebar">
                <button class="icon-button" type="button" data-toggle="sidebar" aria-label="Menu"><x-icon name="menu" /></button>
                <span class="brand-text">{{ config('groupware.company_name') }}</span>
            </header>
            @if ($impersonating)
                <div class="impersonation-bar">
                    <span><x-icon name="shield" /> You are viewing the portal as <strong>{{ $user->email }}</strong>. Changes sync to their devices.</span>
                    <form method="POST" action="{{ route('impersonate.stop') }}" class="inline">
                        @csrf
                        @method('DELETE')
                        <button class="btn small" type="submit">Return to my account</button>
                    </form>
                </div>
            @endif
            <main>
                @if (session('status'))
                    <div class="alert ok"><x-icon name="check" /> <span>{{ session('status') }}</span></div>
                @endif
                @if ($errors->any())
                    <div class="alert error"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
                @endif
                {{ $slot }}
            </main>
        </div>
    </div>
@else
    {{ $slot }}
@endauth
</body>
</html>
