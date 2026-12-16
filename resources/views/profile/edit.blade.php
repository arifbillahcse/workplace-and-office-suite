<x-layouts.app title="Profile">
    <h1>Your profile</h1>
    <div class="card" style="max-width: 560px">
        <p><strong>{{ $account->display_name }}</strong><br><span class="muted">{{ $account->email }}@if ($account->department) · {{ $account->department }}@endif</span></p>
        <p class="muted">This is what colleagues see in the company directory. Ask an administrator to change your name or department.</p>
        <form method="POST" action="{{ route('profile.update') }}">
            @csrf
            @method('PUT')
            <div class="field">
                <label for="job_title">Job title</label>
                <input id="job_title" type="text" name="job_title" value="{{ old('job_title', $account->job_title) }}" maxlength="255">
            </div>
            <div class="field">
                <label for="phone">Work phone</label>
                <input id="phone" type="text" name="phone" value="{{ old('phone', $account->phone) }}" maxlength="50">
            </div>
            <button class="btn" type="submit">Save</button>
        </form>
    </div>
</x-layouts.app>
