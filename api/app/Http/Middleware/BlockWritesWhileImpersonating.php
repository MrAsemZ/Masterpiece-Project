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

            app(AuditLogger::class)->log(
                'impersonation.stopped', $request->user(), [], ['ended_by' => 'logout'],
                $request->user()?->getAuthIdentifier(), 'admin', (int) $adminId, (int) $adminId, $request
            );

            $request->session()->forget('admin_impersonator_id');
            app(AuditLogger::class)->withoutAutomaticAudit($admin, function () use ($admin): void {
                Auth::guard('web')->login($admin);
            });
            $request->session()->regenerateToken();
            Auth::forgetGuards();

            return new JsonResponse(null, 204);
        }

        if ($request->isMethod('GET') || ($request->isMethod('DELETE') && $request->is('api/admin/impersonate'))) {
            return $next($request);
        }

        app(AuditLogger::class)->log(
            'impersonation.write_blocked',
            userId: $request->user()?->getAuthIdentifier(),
            actor: 'admin',
            actorId: (int) $adminId,
            actingAsAdminId: (int) $adminId,
            afterValues: [
                'method' => $request->method(),
                'path' => $request->path(),
            ],
            request: $request,
        );

        abort(403, 'Writes are blocked while impersonating.');
    }
}
