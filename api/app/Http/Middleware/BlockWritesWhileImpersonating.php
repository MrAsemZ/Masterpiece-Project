<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\AuditLogger;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class BlockWritesWhileImpersonating
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $adminId = $request->hasSession()
            ? $request->session()->get('admin_impersonator_id')
            : null;

        if ($adminId === null) {
            return $next($request);
        }

        if ($request->routeIs('logout') && $request->isMethod('POST')) {
            $admin = User::query()->find($adminId);
            abort_unless($admin?->is_admin, 403);

            $request->session()->forget('admin_impersonator_id');
            app(AuditLogger::class)->withoutAutomaticAudit($admin, function () use ($admin): void {
                Auth::guard('web')->login($admin);
            });
            $request->session()->regenerateToken();
            Auth::forgetGuards();

            return new JsonResponse(null, 204);
        }

        if ($request->routeIs('session.user', 'sanctum.csrf-cookie')
            || ($request->isMethod('DELETE') && $request->is('api/admin/impersonate'))) {
            return $next($request);
        }

        abort(403, 'Customer impersonation is paused.');
    }
}
