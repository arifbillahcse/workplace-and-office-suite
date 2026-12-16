@props(['problem', 'webmailUrl'])
<div class="card empty-state">
    <span class="device-icon"><x-icon name="mail" /></span>
    @if ($problem === 'impersonating')
        <h2>Not available while viewing another account</h2>
        <p class="muted">The portal only reads mail with the mailbox owner's own login. To check this mailbox, use <strong>cPanel › Email Accounts › Check Email</strong>.</p>
    @elseif ($problem === 'server')
        <h2>The mail server did not answer</h2>
        <p class="muted">Try again in a minute, or open webmail directly.</p>
        <a class="btn secondary" href="{{ $webmailUrl }}" target="_blank" rel="noopener noreferrer"><x-icon name="external" /> Open webmail</a>
    @else
        <h2>Sign in again to see your mail</h2>
        <p class="muted">For your security the portal only keeps your mail access for the current session. If you changed your email password, use the new one.</p>
        <form method="POST" action="{{ route('logout') }}" class="inline">
            @csrf
            <button class="btn" type="submit">Sign in again</button>
        </form>
    @endif
</div>
