<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureResetDelivery
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->routeIs('password.email')) {
            $transport = config('mail.mailers.'.config('mail.default').'.transport');
            abort_if(in_array($transport, ['log', 'failover', 'roundrobin', null], true), 503,
                'Password recovery email is unavailable. Please contact support.');
        }

        return $next($request);
    }
}
