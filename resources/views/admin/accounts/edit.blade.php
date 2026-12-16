<x-layouts.app title="Edit account">
    <h1>{{ $account->email }}</h1>
    <div class="card" style="max-width: 640px">
        <form method="POST" action="{{ route('admin.accounts.update', $account) }}">
            @csrf
            @method('PUT')
            <div class="field">
                <label for="display_name">Display name</label>
                <input id="display_name" type="text" name="display_name" value="{{ old('display_name', $account->display_name) }}" required maxlength="255">
            </div>
            <div class="row field">
                <div><label for="department">Department</label><input id="department" type="text" name="department" value="{{ old('department', $account->department) }}" maxlength="255"></div>
                <div><label for="job_title">Job title</label><input id="job_title" type="text" name="job_title" value="{{ old('job_title', $account->job_title) }}" maxlength="255"></div>
            </div>
            <div class="field">
                <label for="phone">Work phone</label>
                <input id="phone" type="text" name="phone" value="{{ old('phone', $account->phone) }}" maxlength="50">
            </div>
            @foreach (['in_directory' => 'Show in company directory', 'is_active' => 'Active (can log in and sync)', 'is_admin' => 'Administrator'] as $field => $label)
                <div class="field">
                    <input type="hidden" name="{{ $field }}" value="0">
                    <label class="check"><input type="checkbox" name="{{ $field }}" value="1" @checked(old($field, $account->$field))> {{ $label }}</label>
                </div>
            @endforeach
            <p class="muted">Last login: {{ $account->last_login_at?->toDayDateTimeString() ?? 'never' }}{{ $account->last_login_ip ? ' from '.$account->last_login_ip : '' }}</p>
            <button class="btn" type="submit">Save</button>
            <a class="btn secondary" href="{{ route('admin.accounts.index') }}">Cancel</a>
        </form>
    </div>
</x-layouts.app>
