<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;

class PresidentReadOnlyMiddleware
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user('web');
        $changesRecords = in_array($request->method(), ['POST', 'PUT', 'PATCH', 'DELETE'], true);
        $opensWriteForm = $request->isMethod('GET') && $request->routeIs('*.create', '*.edit');

        if ($user?->hasRole(User::PRESIDENT)
            && (($changesRecords && ! $request->routeIs('exports.all')) || $opensWriteForm)) {
            abort(403, 'The President role is read-only.');
        }

        return $next($request);
    }
}
