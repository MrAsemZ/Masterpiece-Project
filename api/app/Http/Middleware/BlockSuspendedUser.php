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
            $suspendedUser = User::query()->where('email', $email)->whereNotNull('suspended_at')->first();

            if ($suspendedUser) {
                Event::dispatch(new Failed(config('fortify.guard'), $suspendedUser, [
                    'email' => $email,
                    'password' => $request->input('password'),
                ]));

                return response()->json(['message' => 'This account is suspended.'], 403);
            }
        }

        if ($request->routeIs('logout')) {
            return $next($request);
        }

        abort_if($request->user()?->suspended_at !== null, 403, 'This account is suspended.');

        return $next($request);
    }
}
