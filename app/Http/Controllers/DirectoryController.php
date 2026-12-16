<?php

namespace App\Http\Controllers;

use App\Models\Account;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DirectoryController extends Controller
{
    public function __invoke(Request $request): View
    {
        $search = trim((string) $request->query('q'));
        $department = trim((string) $request->query('department'));

        $people = Account::query()
            ->where('is_active', true)
            ->where('in_directory', true)
            ->when($search !== '', fn ($query) => $query->where(fn ($query) => $query
                ->where('display_name', 'like', "%{$search}%")
                ->orWhere('email', 'like', "%{$search}%")
                ->orWhere('job_title', 'like', "%{$search}%")))
            ->when($department !== '', fn ($query) => $query->where('department', $department))
            ->orderBy('display_name')
            ->paginate(50)
            ->withQueryString();

        return view('directory.index', [
            'people' => $people,
            'search' => $search,
            'department' => $department,
            'departments' => Account::where('is_active', true)->whereNotNull('department')->distinct()->orderBy('department')->pluck('department'),
        ]);
    }
}
