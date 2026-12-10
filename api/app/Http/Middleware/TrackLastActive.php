<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class TrackLastActive
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->hasSession() && $request->session()->has('admin_impersonator_id')) {
            return $next($request);
        }

        $user = $request->user('sanctum');
        $now = now();
        $cutoff = $now->copy()->subMinutes(5);

        if ($user instanceof User && ($user->last_active_at === null || $user->last_active_at->lt($cutoff))) {
            User::whereKey($user->getKey())->toBase()
                ->where(fn (Builder $query) => $query->whereNull('last_active_at')->orWhere('last_active_at', '<', $cutoff))
                ->update(['last_active_at' => $now]);
        }

        return $next($request);
    }
}
