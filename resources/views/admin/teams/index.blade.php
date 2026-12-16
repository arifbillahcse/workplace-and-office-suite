<x-layouts.app title="Team calendars">
    <h1>Team calendars</h1>
    <p class="muted">Team calendars belong to the company, so they stay when people leave.</p>

    <form method="POST" action="{{ route('admin.teams.store') }}" class="row card">
        @csrf
        <div><label for="name">New team calendar</label><input id="name" type="text" name="name" placeholder="e.g. Sales Team" required maxlength="100"></div>
        <div class="shrink"><button class="btn" type="submit">Create</button></div>
    </form>

    @forelse ($teams as $team)
        <div class="card">
            <h2 style="margin-top: 0">{{ $team['name'] }}</h2>
            @if (count($team['members']))
                <table>
                    <thead><tr><th>Member</th><th>Access</th><th></th></tr></thead>
                    <tbody>
                    @foreach ($team['members'] as $member)
                        <tr>
                            <td>{{ $member['email'] }}</td>
                            <td><span class="badge">{{ $member['access'] === 'readwrite' ? 'Can edit' : 'View only' }}</span></td>
                            <td style="text-align: right">
                                <form method="POST" action="{{ route('admin.teams.members.destroy', $team['uri']) }}">
                                    @csrf
                                    @method('DELETE')
                                    <input type="hidden" name="email" value="{{ $member['email'] }}">
                                    <button class="btn danger small" type="submit">Remove</button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            @else
                <p class="muted">No members yet.</p>
            @endif

            <form method="POST" action="{{ route('admin.teams.members.store', $team['uri']) }}" class="row" style="margin-top: 1rem">
                @csrf
                <div><label for="email-{{ $team['uri'] }}">Add member</label><input id="email-{{ $team['uri'] }}" type="email" name="email" list="accounts" required></div>
                <div class="shrink">
                    <label for="access-{{ $team['uri'] }}">Access</label>
                    <select id="access-{{ $team['uri'] }}" name="access">
                        <option value="readwrite">Can edit</option>
                        <option value="read">View only</option>
                    </select>
                </div>
                <div class="shrink"><button class="btn" type="submit">Add</button></div>
            </form>
        </div>
    @empty
        <div class="card muted">No team calendars yet.</div>
    @endforelse

    <datalist id="accounts">
        @foreach ($accounts as $account)
            <option value="{{ $account->email }}">{{ $account->display_name }}</option>
        @endforeach
    </datalist>
</x-layouts.app>
