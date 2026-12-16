<x-layouts.app title="Login log">
    <h1>Login log</h1>

    <form method="GET" action="{{ route('admin.logs') }}" class="row card">
        <div><label for="email">Email</label><input id="email" type="search" name="email" value="{{ $email }}"></div>
        <div>
            <label for="result">Result</label>
            <select id="result" name="result">
                <option value="">All</option>
                @foreach ($results as $item)
                    <option value="{{ $item }}" @selected($result === $item)>{{ ucfirst($item) }}</option>
                @endforeach
            </select>
        </div>
        <div class="shrink"><button class="btn" type="submit">Filter</button></div>
    </form>

    <div class="card">
        <table>
            <thead><tr><th>Time</th><th>Email</th><th>IP</th><th>Result</th></tr></thead>
            <tbody>
            @forelse ($logs as $log)
                <tr>
                    <td class="muted">{{ $log->created_at->toDateTimeString() }}</td>
                    <td>{{ $log->email }}@if ($log->actor)<br><span class="muted">by {{ $log->actor }}</span>@endif</td>
                    <td>{{ $log->ip }}</td>
                    <td><span @class(['badge', 'ok' => $log->result === 'success', 'off' => $log->result !== 'success'])>{{ $log->result }}</span></td>
                </tr>
            @empty
                <tr><td colspan="4" class="muted">No entries.</td></tr>
            @endforelse
            </tbody>
        </table>
        <x-pager :paginator="$logs" />
    </div>
</x-layouts.app>
