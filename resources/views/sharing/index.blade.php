<x-layouts.app title="Sharing">
    <h1>Calendar sharing</h1>

    @foreach ($owned as $calendar)
        <div class="card">
            <h2 style="margin-top: 0"><span class="dot" style="background: {{ $calendar['color'] }}"></span>{{ $calendar['name'] }}</h2>

            @if (count($calendar['sharees']))
                <table>
                    <thead><tr><th>Shared with</th><th>Access</th><th></th></tr></thead>
                    <tbody>
                    @foreach ($calendar['sharees'] as $sharee)
                        <tr>
                            <td>{{ $sharee['email'] }}</td>
                            <td><span class="badge">{{ $sharee['access'] === 'readwrite' ? 'Can edit' : 'View only' }}</span></td>
                            <td style="text-align: right">
                                <form method="POST" action="{{ route('sharing.destroy') }}">
                                    @csrf
                                    @method('DELETE')
                                    <input type="hidden" name="calendar" value="{{ $calendar['uri'] }}">
                                    <input type="hidden" name="email" value="{{ $sharee['email'] }}">
                                    <button class="btn danger small" type="submit">Stop sharing</button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            @else
                <p class="muted">Not shared with anyone.</p>
            @endif

            <form method="POST" action="{{ route('sharing.store') }}" class="row" style="margin-top: 1rem">
                @csrf
                <input type="hidden" name="calendar" value="{{ $calendar['uri'] }}">
                <div>
                    <label for="email-{{ $calendar['uri'] }}">Colleague</label>
                    <input id="email-{{ $calendar['uri'] }}" type="email" name="email" list="colleagues" placeholder="name@company.com" required>
                </div>
                <div class="shrink">
                    <label for="access-{{ $calendar['uri'] }}">Access</label>
                    <select id="access-{{ $calendar['uri'] }}" name="access">
                        <option value="read">View only</option>
                        <option value="readwrite">Can edit</option>
                    </select>
                </div>
                <div class="shrink"><button class="btn" type="submit">Share</button></div>
            </form>
        </div>
    @endforeach

    <datalist id="colleagues">
        @foreach ($colleagues as $colleague)
            <option value="{{ $colleague->email }}">{{ $colleague->display_name }}</option>
        @endforeach
    </datalist>

    <h2>Shared with me</h2>
    <div class="card">
        @forelse ($sharedWithMe as $calendar)
            <p style="margin: .25rem 0"><span class="dot" style="background: {{ $calendar['color'] }}"></span>{{ $calendar['name'] }} <span class="muted">from {{ $calendar['owner'] === 'system/teams' ? 'the company (team calendar)' : $calendar['owner'] }} · {{ $calendar['access'] === 'readwrite' ? 'can edit' : 'view only' }}</span></p>
        @empty
            <p class="muted">Nothing has been shared with you yet.</p>
        @endforelse
    </div>
</x-layouts.app>
