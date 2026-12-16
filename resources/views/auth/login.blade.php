<x-layouts.app title="Log in">
    <div class="login card">
        <h1>{{ config('groupware.company_name') }}</h1>
        <p class="muted">Log in with your work email address and email password.</p>
        <form method="POST" action="{{ route('login.store') }}">
            @csrf
            <div class="field">
                <label for="email">Email</label>
                <input id="email" type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username">
            </div>
            <div class="field">
                <label for="password">Password</label>
                <input id="password" type="password" name="password" required autocomplete="current-password">
            </div>
            <button class="btn" type="submit">Log in</button>
        </form>
    </div>
</x-layouts.app>
