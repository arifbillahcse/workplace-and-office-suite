<x-layouts.app title="Setup">
    <div class="page-head">
        <div>
            <h1>Connect your devices</h1>
            <p class="muted">Add your account once on each device. Calendars, contacts and the company directory then stay in sync everywhere.</p>
        </div>
        <a class="btn" href="{{ route('calendar.index') }}"><x-icon name="calendar" /> Open calendar</a>
    </div>

    @if ($unreadCount !== null)
        <a class="card inbox-card" href="{{ route('inbox.index') }}">
            <span class="device-icon"><x-icon name="mail" /></span>
            <span class="grow"><strong>{{ $unreadCount === 0 ? 'No unread mail' : $unreadCount.' unread '.str('message')->plural($unreadCount) }}</strong><br><span class="muted">in your inbox</span></span>
            <span class="btn secondary small">Open inbox</span>
        </a>
    @endif

    <section class="card connect">
        <h2>Your connection details</h2>
        <div class="kv-grid">
            <div class="kv">
                <span class="kv-label">Server</span>
                <div class="copy-field"><code>{{ $server }}</code><button type="button" class="icon-button" data-copy="{{ $server }}" title="Copy"><x-icon name="copy" /></button></div>
            </div>
            <div class="kv">
                <span class="kv-label">Server URL</span>
                <div class="copy-field"><code>{{ $davUrl }}</code><button type="button" class="icon-button" data-copy="{{ $davUrl }}" title="Copy"><x-icon name="copy" /></button></div>
            </div>
            <div class="kv">
                <span class="kv-label">User name</span>
                <div class="copy-field"><code>{{ auth()->user()->email }}</code><button type="button" class="icon-button" data-copy="{{ auth()->user()->email }}" title="Copy"><x-icon name="copy" /></button></div>
            </div>
            <div class="kv">
                <span class="kv-label">Password</span>
                <div class="copy-field plain"><span>Your normal email password</span></div>
            </div>
        </div>
    </section>

    <h2 class="section-title">Step-by-step guides</h2>
    <div class="device-grid">
        <article class="card device">
            <header><span class="device-icon"><x-icon name="phone" /></span><div><h3>iPhone / iPad</h3><span class="muted">Built in, no app needed</span></div></header>
            <ol class="steps">
                <li>Open <strong>Settings › Calendar › Accounts › Add Account › Other</strong>.</li>
                <li>Tap <strong>Add CalDAV Account</strong> and enter the server <code>{{ $server }}</code>, your email and password.</li>
                <li>Go back and tap <strong>Add CardDAV Account</strong> with the same details for contacts.</li>
            </ol>
        </article>

        <article class="card device">
            <header><span class="device-icon"><x-icon name="phone" /></span><div><h3>Android</h3><span class="muted">Free DAVx⁵ app</span></div></header>
            <ol class="steps">
                <li>Install <strong>DAVx⁵</strong> from Google Play.</li>
                <li>Tap <strong>+</strong> and choose <strong>Login with URL and user name</strong>.</li>
                <li>Enter the server URL <code>{{ $davUrl }}</code>, your email and password, then select what to sync.</li>
            </ol>
        </article>

        <article class="card device">
            <header><span class="device-icon"><x-icon name="laptop" /></span><div><h3>Mac</h3><span class="muted">Calendar &amp; Contacts apps</span></div></header>
            <ol class="steps">
                <li>Open <strong>System Settings › Internet Accounts › Add Other Account</strong>.</li>
                <li>Choose <strong>CalDAV account</strong>, account type <strong>Manual</strong>, server <code>{{ $server }}</code>.</li>
                <li>Repeat with <strong>CardDAV account</strong> for contacts.</li>
            </ol>
        </article>

        <article class="card device">
            <header><span class="device-icon"><x-icon name="mail" /></span><div><h3>Thunderbird</h3><span class="muted">Windows, Mac, Linux</span></div></header>
            <ol class="steps">
                <li>Calendar: <strong>New Calendar › On the Network</strong>, location <code>{{ $davUrl }}</code>.</li>
                <li>Contacts: <strong>New CardDAV Address Book</strong>, location <code>{{ $davUrl }}</code>.</li>
                <li>Sign in with your email and password; all calendars and address books appear.</li>
            </ol>
        </article>

        <article class="card device wide">
            <header><span class="device-icon"><x-icon name="mail" /></span><div><h3>Outlook for Windows</h3><span class="muted">Free CalDAV Synchronizer add-in</span></div></header>
            <ol class="steps">
                <li>Install the <strong>CalDAV Synchronizer</strong> add-in and add a profile for each item below.</li>
                <li>Calendar <div class="copy-field"><code>{{ $calendarUrl }}</code><button type="button" class="icon-button" data-copy="{{ $calendarUrl }}" title="Copy"><x-icon name="copy" /></button></div></li>
                <li>Contacts <div class="copy-field"><code>{{ $contactsUrl }}</code><button type="button" class="icon-button" data-copy="{{ $contactsUrl }}" title="Copy"><x-icon name="copy" /></button></div></li>
                <li>Company directory <div class="copy-field"><code>{{ $directoryUrl }}</code><button type="button" class="icon-button" data-copy="{{ $directoryUrl }}" title="Copy"><x-icon name="copy" /></button></div></li>
            </ol>
        </article>
    </div>
</x-layouts.app>
