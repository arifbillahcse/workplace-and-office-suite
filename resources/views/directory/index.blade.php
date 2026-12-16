<x-layouts.app title="Directory">
    <h1>Company directory</h1>

    <form method="GET" action="{{ route('directory') }}" class="row card">
        <div><label for="q">Search</label><input id="q" type="search" name="q" value="{{ $search }}" placeholder="Name, email or job title"></div>
        <div>
            <label for="department">Department</label>
            <select id="department" name="department">
                <option value="">All departments</option>
                @foreach ($departments as $item)
                    <option value="{{ $item }}" @selected($department === $item)>{{ $item }}</option>
                @endforeach
            </select>
        </div>
        <div class="shrink"><button class="btn" type="submit">Search</button></div>
    </form>

    <div class="card">
        <table>
            <thead><tr><th>Name</th><th>Email</th><th>Department</th><th>Job title</th><th>Phone</th></tr></thead>
            <tbody>
            @forelse ($people as $person)
                <tr>
                    <td>{{ $person->display_name }}</td>
                    <td><a href="mailto:{{ $person->email }}">{{ $person->email }}</a></td>
                    <td>{{ $person->department }}</td>
                    <td>{{ $person->job_title }}</td>
                    <td>@if ($person->phone)<a href="tel:{{ $person->phone }}">{{ $person->phone }}</a>@endif</td>
                </tr>
            @empty
                <tr><td colspan="5" class="muted">No one found.</td></tr>
            @endforelse
            </tbody>
        </table>
        <x-pager :paginator="$people" />
    </div>
</x-layouts.app>
