<?php

namespace App\Features\SupportAccess\Controllers;

use App\Features\SupportAccess\Requests\StartSupportAccessRequest;
use App\Features\SupportAccess\Services\SupportAccess;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SupportAccessController extends Controller
{
    public function create(User $account, SupportAccess $access): View
    {
        return view('support-access.start', ['account' => $account, 'history' => $access->history($account)]);
    }

    public function store(StartSupportAccessRequest $request, User $account, SupportAccess $access): RedirectResponse
    {
        $access->start($request, $account, $request->validated('reason') ?: 'Administrator support access');

        return to_route($account->canAccessCrew() && $account->type !== 'customer' ? 'crew.availability.index' : 'customer.media.index');
    }

    public function destroy(Request $request, SupportAccess $access): RedirectResponse
    {
        $access->end($request);

        return to_route('admin.customers.index')->with('status', 'Support session ended. You are back in your own account.');
    }
}
