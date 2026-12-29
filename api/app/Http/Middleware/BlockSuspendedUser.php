<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Auth\Events\Failed;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class BlockSuspendedUser
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->routeIs('login.store') && $request->isMethod('POST')) {
            $email = Str::lower((string) $request->input('email'));
            $account = User::query()->where('email', $email)->first();

            if ($account?->anonymized_at !== null || $account?->suspended_at !== null) {
                Event::dispatch(new Failed(config('fortify.guard'), $account, [
                    'email' => $email,
                    'password' => $request->input('password'),
                ]));

                return response()->json([
                    'message' => $account->anonymized_at !== null
                        ? 'This account is closed.'
                        : 'This account is suspended.',
                ], 403);
            }
        }

        if ($request->hasSession() && $request->session()->has('admin_impersonator_id')
            && ($request->routeIs('session.user', 'sanctum.csrf-cookie', 'logout')
                || ($request->isMethod('DELETE') && $request->is('api/admin/impersonate')))) {
            return $next($request);
        }

        abort_if($request->user()?->anonymized_at !== null, 403, 'This account is closed.');

        if ($request->routeIs('logout', 'sanctum.csrf-cookie')) {
            return $next($request);
        }

        if ($request->user()?->suspended_at !== null) {
            return response()->json([
                'message' => 'This account is suspended.',
                'code' => 'account_suspended',
            ], 403);
        }

        return $next($request);
    }
}
