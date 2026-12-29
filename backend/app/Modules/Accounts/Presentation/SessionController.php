<?php

namespace App\Modules\Accounts\Presentation;

use App\Modules\Accounts\Business\LocalAccounts;
use App\Modules\Accounts\Business\SessionAccess;
use App\Support\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;

class SessionController
{
    public function __construct(private SessionAccess $access) {}

    public function show(Request $request)
    {
        return response()->json(['data' => $this->access->session($request)]);
    }

    public function login(Request $request)
    {
        $input = $request->validate(['email' => ['required', 'email', 'max:255'], 'password' => ['required', 'string', 'max:255']]);
        $key = 'login:'.hash('sha256', strtolower($input['email']).'|'.$request->ip());
        if (RateLimiter::tooManyAttempts($key, 5)) {
            return ApiResponse::error('TOO_MANY_REQUESTS', 'Too many sign-in attempts. Please try again shortly.', 429);
        }
        $demo = LocalAccounts::actorForEmail($input['email']) !== null;
        if ($demo && ! LocalAccounts::available($request)) {
            return ApiResponse::error('INVALID_CREDENTIALS', 'The email or password is incorrect.', 401);
        }
        if (! Auth::attempt(['email' => $input['email'], 'password' => $input['password'], 'active' => true])) {
            RateLimiter::hit($key, 60);

            return ApiResponse::error('INVALID_CREDENTIALS', 'The email or password is incorrect.', 401);
        }
        if ($demo && $this->access->assignments($this->access->user($request))->isEmpty()) {
            $this->logout($request);

            return ApiResponse::error('INVALID_CREDENTIALS', 'The email or password is incorrect.', 401);
        }
        RateLimiter::clear($key);
        $request->session()->regenerate();
        $request->session()->forget('active_assignment_id');

        return response()->json(['data' => $this->access->session($request)]);
    }

    public function context(Request $request)
    {
        $user = $this->access->user($request);
        $input = $request->validate(['assignment_id' => ['required', 'integer']]);
        $assignment = $this->access->assignments($user)->firstWhere('id', $input['assignment_id']);
        if (! $assignment) {
            return ApiResponse::error('FORBIDDEN', 'This workspace is not available.', 403);
        }
        $request->session()->put('active_assignment_id', $assignment->id);

        return response()->json(['data' => $this->access->session($request)]);
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->noContent();
    }
}
