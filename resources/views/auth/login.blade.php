<x-layouts.app title="Log in">
    <div class="auth">
        <section class="auth-hero">
            <span class="brand-mark large"><x-icon name="calendar" /></span>
            <h1>{{ config('groupware.company_name') }} Workplace</h1>
            <p>Shared calendars and company contacts that stay in sync on your phone, laptop and desktop.</p>
            <ul class="auth-points">
                <li><x-icon name="sync" /> Events sync to every device automatically</li>
                <li><x-icon name="users" /> Every colleague in your address book</li>
                <li><x-icon name="lock" /> Sign in with your existing email account</li>
            </ul>
        </section>

        <section class="auth-panel">
            <div class="auth-card">
                <h2>Sign in</h2>
                <p class="muted">Use your work email address and email password.</p>

                @if ($errors->any())
                    <div class="alert error">{{ $errors->first() }}</div>
                @endif

                <form method="POST" action="{{ route('login.store') }}">
                    @csrf
                    <div class="field">
                        <label for="email">Email address</label>
                        <input id="email" type="email" name="email" value="{{ old('email') }}" placeholder="name@company.com" required autofocus autocomplete="username">
                    </div>
                    <div class="field">
                        <label for="password">Password</label>
                        <input id="password" type="password" name="password" placeholder="Your email password" required autocomplete="current-password">
                    </div>
                    <button class="btn block" type="submit">Sign in</button>
                </form>
                <p class="muted small-print"><x-icon name="lock" /> Your password is checked by the mail server and never stored.</p>
            </div>
        </section>
    </div>
</x-layouts.app>
