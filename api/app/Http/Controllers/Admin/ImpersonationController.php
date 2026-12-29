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
    public function start(): never
    {
        abort(403, 'Customer impersonation is paused.');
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
