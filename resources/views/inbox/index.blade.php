<x-layouts.app title="Inbox">
    <div class="page-head">
        <div>
            <h1>Inbox</h1>
            <p class="muted">Your newest messages, read-only. Reply, send and manage folders in webmail.</p>
        </div>
        <a class="btn" href="{{ $webmailUrl }}" target="_blank" rel="noopener noreferrer"><x-icon name="external" /> Open webmail</a>
    </div>

    @if ($problem)
        <x-inbox-problem :problem="$problem" :webmail-url="$webmailUrl" />
    @elseif (empty($messages))
        <div class="card empty-state">
            <span class="device-icon"><x-icon name="mail" /></span>
            <h2>Your inbox is empty</h2>
        </div>
    @else
        <div class="card mail-list">
            @foreach ($messages as $message)
                <a @class(['mail-row', 'unread' => ! $message['seen']]) href="{{ route('inbox.show', $message['uid']) }}">
                    <span class="mail-dot" aria-label="{{ $message['seen'] ? 'Read' : 'Unread' }}"></span>
                    <span class="mail-from">{{ $message['from_name'] ?: $message['from_email'] ?: 'Unknown sender' }}</span>
                    <span class="mail-main">
                        <span class="mail-subject">{{ $message['subject'] ?: '(no subject)' }}</span>
                        @if ($message['preview'] !== '')<span class="mail-preview"> — {{ $message['preview'] }}</span>@endif
                    </span>
                    <span class="mail-meta">
                        @if ($message['has_attachments'])<x-icon name="clip" />@endif
                        @if ($message['date'])
                            @php($local = $message['date']->setTimezone(config('groupware.timezone')))
                            <time datetime="{{ $message['date']->toIso8601String() }}" title="{{ $local->format('D j M Y, H:i') }}">{{ $local->isToday() ? $local->format('H:i') : ($local->isCurrentYear() ? $local->format('j M') : $local->format('j M Y')) }}</time>
                        @endif
                    </span>
                </a>
            @endforeach
        </div>
        <p class="muted">Showing the newest {{ count($messages) }} messages. Opening a message here does not mark it as read.</p>
    @endif
</x-layouts.app>
