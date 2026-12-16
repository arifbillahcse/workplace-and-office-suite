<x-layouts.app title="Import / export">
    <h1>Import and export</h1>
    <p class="muted">Move calendars and contacts from an old computer or app (Outlook, Google, Apple, Thunderbird). Importing the same file twice updates entries instead of duplicating them, and never re-sends old invitations.</p>

    <div class="grid-2">
        <div class="card">
            <h2 style="margin-top: 0">Calendars</h2>
            <form method="POST" action="{{ route('transfer.calendar.import') }}" enctype="multipart/form-data">
                @csrf
                <div class="field">
                    <label for="calendar">Import an .ics file into</label>
                    <select id="calendar" name="calendar">
                        @foreach (collect($calendars)->where('writable', true) as $calendar)
                            <option value="{{ $calendar['uri'] }}">{{ $calendar['name'] }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="field"><input type="file" name="file" accept=".ics,text/calendar" required></div>
                <button class="btn" type="submit">Import calendar</button>
            </form>

            <h2>Download</h2>
            @foreach ($calendars as $calendar)
                <p style="margin: .3rem 0"><span class="dot" style="background: {{ $calendar['color'] }}"></span><a href="{{ route('transfer.calendar.export', $calendar['uri']) }}">{{ $calendar['name'] }}.ics</a></p>
            @endforeach
        </div>

        <div class="card">
            <h2 style="margin-top: 0">Contacts</h2>
            <form method="POST" action="{{ route('transfer.contacts.import') }}" enctype="multipart/form-data">
                @csrf
                <div class="field">
                    <label for="file">Import a .vcf file into your Contacts</label>
                    <input id="file" type="file" name="file" accept=".vcf,text/vcard" required>
                </div>
                <button class="btn" type="submit">Import contacts</button>
            </form>

            <h2>Download</h2>
            <p style="margin: .3rem 0"><a href="{{ route('transfer.contacts.export') }}">My contacts.vcf</a></p>
            <p style="margin: .3rem 0"><a href="{{ route('transfer.directory.export') }}">Company directory.vcf</a> <span class="muted">(for apps that can't sync)</span></p>
        </div>
    </div>

    <div class="card">
        <h2 style="margin-top: 0">How to get the file from your old app</h2>
        <ul>
            <li><strong>Outlook:</strong> File &rsaquo; Open &amp; Export &rsaquo; Import/Export &rsaquo; Export to a file. For calendars, use File &rsaquo; Save Calendar (.ics).</li>
            <li><strong>Google:</strong> calendar.google.com &rsaquo; Settings &rsaquo; Import &amp; export; contacts.google.com &rsaquo; Export &rsaquo; vCard.</li>
            <li><strong>Mac:</strong> Calendar &rsaquo; File &rsaquo; Export; Contacts &rsaquo; select all &rsaquo; File &rsaquo; Export vCard.</li>
            <li><strong>Thunderbird:</strong> right-click a calendar &rsaquo; Export; Address Book &rsaquo; Tools &rsaquo; Export &rsaquo; vCard.</li>
        </ul>
    </div>
</x-layouts.app>
