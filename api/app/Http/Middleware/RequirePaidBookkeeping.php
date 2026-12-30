<?php

namespace App\Http\Middleware;

use App\Services\Billing\PaidAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequirePaidBookkeeping
{
    public function __construct(private PaidAccess $access) {}

    public function handle(Request $request, Closure $next): Response
    {
        $state = $this->access->status($request->user()->id)['state'];
        if ($state === 'active') {
            return $next($request);
        }

        return response()->json([
            'code' => 'paid_access_required',
            'message' => match ($state) {
                'expired' => 'Renew your subscription to use bookkeeping features.',
                'unavailable' => 'Paid access is unavailable right now. Try refreshing Billing.',
                default => 'Subscribe to use bookkeeping features.',
            },
        ], $state === 'unavailable' ? 503 : 402);
    }
}
