<?php

namespace App\Modules\Accounts\Presentation;

use App\Models\StaffAccount;
use App\Modules\Accounts\Business\LocalAccounts;
use App\Modules\Accounts\Business\SessionAccess;
use App\Support\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class LocalAccountController
{
    private function guard(Request $request): void
    {
        abort_unless(LocalAccounts::available($request), 404);
    }

    public function index(Request $request)
    {
        $this->guard($request);
        $accounts = [];
        $emails = array_map(LocalAccounts::email(...), array_keys(LocalAccounts::ACTORS));
        if (! StaffAccount::whereIn('email', $emails)->exists()) {
            return $this->missingAccounts();
        }

        foreach (LocalAccounts::ACTORS as $actor => $label) {
            $accounts[] = ['actor' => $actor, 'name' => $label];
        }

        return response()->json(['data' => $accounts]);
    }

    public function login(Request $request, string $actor)
    {
        $this->guard($request);
        abort_unless(array_key_exists($actor, LocalAccounts::ACTORS), 404);
        $user = StaffAccount::where('email', LocalAccounts::email($actor))->first();
        if (! $user) {
            return $this->missingAccounts();
        }
        $access = app(SessionAccess::class);
        $assignment = $user->active ? $access->assignments($user)->first() : null;
        if (! $assignment) {
            return ApiResponse::error('DEMO_ACCOUNT_UNAVAILABLE', 'This demo account or its workspace is inactive.', 403);
        }
        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->put('active_assignment_id', $assignment->id);

        return response()->json(['data' => $access->session($request)]);
    }

    private function missingAccounts()
    {
        return ApiResponse::error('DEMO_ACCOUNTS_MISSING',
            'Demo accounts have not been seeded. From the project root, run php backend/artisan access:demo-accounts.', 409);
    }
}
