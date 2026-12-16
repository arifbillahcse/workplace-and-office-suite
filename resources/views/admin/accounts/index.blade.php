<x-layouts.app title="Accounts">
    <h1>Accounts</h1>

    <div class="grid-2">
        <form method="GET" action="{{ route('admin.accounts.index') }}" class="row card">
            <div><label for="q">Search</label><input id="q" type="search" name="q" value="{{ $search }}" placeholder="Email, name or department"></div>
            <div class="shrink"><button class="btn" type="submit">Search</button></div>
        </form>
        <form method="POST" action="{{ route('admin.accounts.import') }}" enctype="multipart/form-data" class="row card">
            @csrf
            <div>
                <label for="file">Import CSV</label>
                <input id="file" type="file" name="file" accept=".csv,text/csv" required>
                <span class="muted" style="display: block">Columns: email, name, department, title, phone</span>
            </div>
            <div class="shrink"><button class="btn" type="submit">Import</button></div>
        </form>
    </div>

    <div class="card">
        <table>
            <thead><tr><th>Email</th><th>Name</th><th>Department</th><th>Status</th><th>Last login</th><th></th></tr></thead>
            <tbody>
            @forelse ($accounts as $account)
                <tr>
                    <td>{{ $account->email }}</td>
                    <td>{{ $account->display_name }}</td>
                    <td>{{ $account->department }}</td>
                    <td>
                        <span @class(['badge', 'ok' => $account->is_active, 'off' => ! $account->is_active])>{{ $account->is_active ? 'Active' : 'Disabled' }}</span>
                        @if ($account->is_admin)<span class="badge">Admin</span>@endif
                        @unless ($account->in_directory)<span class="badge off">Hidden</span>@endunless
                    </td>
                    <td class="muted">{{ $account->last_login_at?->diffForHumans() ?? 'Never' }}</td>
                    <td style="text-align: right; white-space: nowrap">
                        @if ($account->is_active && ! $account->is(auth()->user()))
                            <form method="POST" action="{{ route('admin.impersonate') }}" class="inline">
                                @csrf
                                <input type="hidden" name="email" value="{{ $account->email }}">
                                <button class="btn secondary small" type="submit">Open</button>
                            </form>
                        @endif
                        <a class="btn secondary small" href="{{ route('admin.accounts.edit', $account) }}">Edit</a>
                    </td>
                </tr>
            @empty
                <tr><td colspan="6" class="muted">No accounts.</td></tr>
            @endforelse
            </tbody>
        </table>
        <x-pager :paginator="$accounts" />
    </div>
</x-layouts.app>
