<x-layouts.app :title="$result['message']->subject ?? 'Message'">
    <div class="page-head">
        <a class="btn secondary" href="{{ route('inbox.index') }}"><x-icon name="back" /> Inbox</a>
        <a class="btn" href="{{ $webmailUrl }}" target="_blank" rel="noopener noreferrer"><x-icon name="external" /> Reply in webmail</a>
    </div>

    @if ($problem)
        <x-inbox-problem :problem="$problem" :webmail-url="$webmailUrl" />
    @elseif ($result['too_large'])
        <div class="card empty-state">
            <span class="device-icon"><x-icon name="mail" /></span>
            <h2>This message is too large to show here</h2>
            <p class="muted">It is {{ number_format($result['size'] / 1048576, 1) }} MB. Open it in webmail.</p>
        </div>
    @else
        @php($message = $result['message'])
        <article class="card mail-view">
            <header class="mail-head">
                <h1>{{ $message->subject ?: '(no subject)' }}</h1>
                <div class="mail-head-row">
                    <span class="avatar light">{{ mb_strtoupper(mb_substr($message->fromName ?: $message->fromEmail, 0, 1)) }}</span>
                    <div class="mail-head-who">
                        <strong>{{ $message->fromName ?: $message->fromEmail }}</strong>
                        @if ($message->fromName)<span class="muted">&lt;{{ $message->fromEmail }}&gt;</span>@endif
                        @if ($message->to !== '')<div class="muted">To: {{ $message->to }}</div>@endif
                    </div>
                    @if ($message->date)
                        <time class="muted">{{ $message->date->setTimezone(config('groupware.timezone'))->format('D j M Y, H:i') }}</time>
                    @endif
                </div>
                @if ($message->attachments)
                    <div class="mail-attachments">
                        @foreach ($message->attachments as $attachment)
                            <span class="chip"><x-icon name="clip" /> {{ $attachment }}</span>
                        @endforeach
                        <span class="muted">Download attachments in webmail.</span>
                    </div>
                @endif
            </header>

            @if ($message->html !== null && $showHtml)
                <div class="mail-toolbar"><span class="muted">Remote images are blocked.</span> <a href="{{ route('inbox.show', ['uid' => $result['uid'], 'view' => 'text']) }}">Show plain text</a></div>
                {{-- Sandboxed: no scripts, no access to the portal, links open in a new tab, remote content blocked by the CSP. --}}
                <iframe class="mail-frame" sandbox="allow-popups allow-popups-to-escape-sandbox" referrerpolicy="no-referrer" title="Message"
                        srcdoc="{{ '<!DOCTYPE html><html><head><meta charset="utf-8"><meta http-equiv="Content-Security-Policy" content="default-src \'none\'; style-src \'unsafe-inline\'; img-src data:; font-src data:"><meta name="referrer" content="no-referrer"><base target="_blank"><style>body{font:15px/1.55 system-ui,sans-serif;color:#111827;margin:0;padding:4px;word-wrap:break-word}img{max-width:100%;height:auto}</style></head><body>'.$message->html.'</body></html>' }}"></iframe>
            @else
                @if ($message->html !== null)
                    <div class="mail-toolbar"><a href="{{ route('inbox.show', $result['uid']) }}">Show formatted version</a></div>
                @endif
                <div class="mail-text">{{ $message->text ?? trim(html_entity_decode(strip_tags($message->html ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8')) }}</div>
            @endif
        </article>
    @endif
</x-layouts.app>
