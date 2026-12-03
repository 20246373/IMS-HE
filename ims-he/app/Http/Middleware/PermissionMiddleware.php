<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class PermissionMiddleware
{
    /**
     * Usage: ->middleware('permission:inventory.manage') lets in roles that have that permission (any of several, comma separated).
     * Without a permission ('permission') it only requires an active staff account with a role.
     * Also ends the session if an admin locked the account while the user was logged in.
     */
    public function handle(Request $request, Closure $next, string ...$permissions)
    {
        $user = $request->user();

        if (! $user) {
            return redirect()->route('staff.login');
        }

        if ($user->status !== User::STATUS_ACTIVE) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('staff.login')->withErrors(['login' => 'Your account is locked. Contact the administrator.']);
        }

        // An account the Administrator created must replace its default password before anything else.
        if ($user->must_change_password) {
            return redirect()->route('password.change');
        }

        // Self-registered employees have no role yet: send them to the waiting page instead of a 403.
        if ($user->isPending()) {
            return redirect()->route('staff.pending');
        }

        abort_unless($permissions === [] || $user->hasPermission(...$permissions), 403, 'You do not have access to this module.');

        return $next($request);
    }
}
