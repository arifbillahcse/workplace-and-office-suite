<x-layouts.app title="Setup">
    <h1>Connect your devices</h1>
    <p class="muted">Use your email address and email password on every device. Calendars, contacts and the company directory then stay in sync everywhere.</p>

    <div class="grid-2">
        <div class="card">
            <h2>iPhone / iPad</h2>
            <ol>
                <li>Settings &rsaquo; Calendar &rsaquo; Accounts &rsaquo; Add Account &rsaquo; Other.</li>
                <li>Add CalDAV Account. Server: <code>{{ $server }}</code></li>
                <li>Repeat with Add CardDAV Account for contacts.</li>
            </ol>
        </div>
        <div class="card">
            <h2>Android</h2>
            <ol>
                <li>Install <strong>DAVx⁵</strong> from Google Play.</li>
                <li>Add account &rsaquo; Login with URL and user name.</li>
                <li>Base URL: <code>{{ $davUrl }}</code></li>
            </ol>
        </div>
        <div class="card">
            <h2>Mac</h2>
            <ol>
                <li>System Settings &rsaquo; Internet Accounts &rsaquo; Add Other Account.</li>
                <li>CalDAV account, then CardDAV account. Server: <code>{{ $server }}</code></li>
            </ol>
        </div>
        <div class="card">
            <h2>Thunderbird</h2>
            <ol>
                <li>Calendar: New Calendar &rsaquo; On the Network. Location: <code>{{ $davUrl }}</code></li>
                <li>Address book: New CardDAV Address Book. Location: <code>{{ $davUrl }}</code></li>
            </ol>
        </div>
        <div class="card">
            <h2>Outlook (Windows)</h2>
            <ol>
                <li>Install the free <strong>CalDAV Synchronizer</strong> add-in.</li>
                <li>Calendar profile URL: <code>{{ $calendarUrl }}</code></li>
                <li>Contacts profile URL: <code>{{ $contactsUrl }}</code></li>
                <li>Company directory URL: <code>{{ $directoryUrl }}</code></li>
            </ol>
        </div>
    </div>
</x-layouts.app>
