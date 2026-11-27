<?php

namespace App\Http\Middleware;

use App\Services\AuditLogger;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuditImpersonatedRequests
{
    public function handle(Request $request, Closure $next): Response
    {
        $adminId = $request->hasSession()
            ? $request->session()->get('admin_impersonator_id')
            : null;

        if ($adminId !== null) {
            app(AuditLogger::class)->log(
                'impersonation.request',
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
        }

        return $next($request);
    }
}
