<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ImpersonationController extends Controller
{
    public function start(User $user, Request $request): JsonResponse
    {
        abort_if($user->is_admin, 404);
        abort_if($user->is_admin, 403, 'Admin accounts cannot be impersonated.');
        abort_if($request->session()->has('admin_impersonator_id'), 409, 'Already impersonating a user.');
        abort_if($user->anonymized_at !== null, 403, 'Closed users cannot be impersonated.');
        abort_if($user->suspended_at !== null, 422, 'Suspended users cannot be impersonated.');

        $admin = $request->user();
        abort_unless($admin?->is_admin, 403);

        $request->session()->put('admin_impersonator_id', (int) $admin->getKey());
        app(AuditLogger::class)->withoutAutomaticAudit($user, function () use ($user): void {
            Auth::guard('web')->login($user);
        });
        $request->session()->regenerate();
        Auth::forgetGuards();

        return response()->json([
            'user' => [
                ...$user->only(['id', 'name', 'business_name', 'email']),
                'status' => $user->status,
            ],
            'impersonating' => [
                'admin' => ['id' => $admin->getKey(), 'name' => $admin->name],
                'read_only' => true,
            ],
        ]);
    }

    public function stop(Request $request): JsonResponse
    {
        $adminId = (int) $request->session()->get('admin_impersonator_id');
        $admin = User::query()->findOrFail($adminId);
        abort_unless($admin->is_admin, 403);
        $request->session()->forget('admin_impersonator_id');
        app(AuditLogger::class)->withoutAutomaticAudit($admin, function () use ($admin): void {
            Auth::guard('web')->login($admin);
        });
        $request->session()->regenerate();
        Auth::forgetGuards();

        return response()->json([
            'user' => [
                ...$admin->only(['id', 'name', 'business_name', 'email', 'is_admin']),
                'status' => $admin->status,
            ],
        ]);
    }
}
