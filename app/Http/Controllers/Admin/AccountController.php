<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ImportAccountsRequest;
use App\Http\Requests\Admin\UpdateAccountRequest;
use App\Models\Account;
use App\Services\Accounts\AccountImporter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AccountController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q'));

        return view('admin.accounts.index', [
            'search' => $search,
            'accounts' => Account::query()
                ->when($search !== '', fn ($query) => $query->where(fn ($query) => $query
                    ->where('email', 'like', "%{$search}%")
                    ->orWhere('display_name', 'like', "%{$search}%")
                    ->orWhere('department', 'like', "%{$search}%")))
                ->orderBy('email')
                ->paginate(50)
                ->withQueryString(),
        ]);
    }

    public function edit(Account $account): View
    {
        return view('admin.accounts.edit', ['account' => $account]);
    }

    public function update(UpdateAccountRequest $request, Account $account): RedirectResponse
    {
        $data = $request->validated() + ['in_directory' => false, 'is_active' => false, 'is_admin' => false];

        if ($account->is($request->user()) && (! $data['is_active'] || ! $data['is_admin'])) {
            return back()->withErrors(['is_active' => 'You cannot disable your own account or remove your own admin rights.']);
        }

        $account->update($data);

        if (! $account->is_active) {
            $account->disable();
        }

        return redirect()->route('admin.accounts.index')->with('status', "{$account->email} updated.");
    }

    public function import(ImportAccountsRequest $request, AccountImporter $importer): RedirectResponse
    {
        $result = $importer->import($request->file('file')->getRealPath());

        $message = "Created {$result['created']} account(s), skipped {$result['skipped']}.";

        if ($result['invalid']) {
            $message .= ' Invalid lines: '.implode(', ', array_slice($result['invalid'], 0, 10));
        }

        return back()->with('status', $message);
    }
}
