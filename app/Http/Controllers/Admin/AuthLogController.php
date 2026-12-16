<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuthLog;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AuthLogController extends Controller
{
    public function __invoke(Request $request): View
    {
        $email = trim((string) $request->query('email'));
        $result = (string) $request->query('result');

        return view('admin.logs.index', [
            'email' => $email,
            'result' => $result,
            'results' => [AuthLog::Success, AuthLog::Failed, AuthLog::Disabled, AuthLog::Throttled, AuthLog::Unavailable, AuthLog::Impersonated],
            'logs' => AuthLog::query()
                ->when($email !== '', fn ($query) => $query->where('email', 'like', "%{$email}%"))
                ->when($result !== '', fn ($query) => $query->where('result', $result))
                ->latest()
                ->paginate(50)
                ->withQueryString(),
        ]);
    }
}
