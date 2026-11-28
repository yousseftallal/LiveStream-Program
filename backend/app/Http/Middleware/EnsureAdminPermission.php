<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAdminPermission
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, string $permission): Response
    {
        $admin = $request->user('admin');

        if ($admin === null || $admin->status !== 'active') {
            abort(403);
        }

        if (! $admin->hasPermission($permission)) {
            abort(403);
        }

        return $next($request);
    }
}
