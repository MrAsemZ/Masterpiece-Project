<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAdmin
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethod('DELETE') && $request->is('api/admin/impersonate')) {
            $adminId = $request->hasSession() ? $request->session()->get('admin_impersonator_id') : null;
            $admin = User::query()->find($adminId);
            abort_unless($admin?->is_admin, 403);

            return $next($request);
        }

        abort_unless($request->user()?->is_admin, 403);

        return $next($request);
    }
}
