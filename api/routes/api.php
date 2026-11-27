<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Admin\AdminAiAccuracyController;
use App\Http\Controllers\Admin\AdminAuditLogController;
use App\Http\Controllers\Admin\AdminOverviewController;
use App\Http\Controllers\Admin\AdminUserController;
use App\Http\Controllers\Admin\ImpersonationController;

Route::get('/user', function (Request $request) {
    $user = $request->user();
    $adminId = $request->hasSession() ? $request->session()->get('admin_impersonator_id') : null;
    $impersonating = null;

    if ($adminId !== null) {
        $admin = \App\Models\User::query()->find($adminId);
        $impersonating = $admin ? [
            'admin' => ['id' => $admin->getKey(), 'name' => $admin->name],
            'read_only' => true,
        ] : null;
    }

    return response()->json([
        'user' => $user->only(['id', 'name', 'business_name', 'email', 'is_admin']),
        'impersonating' => $impersonating,
    ]);
})->middleware('auth:sanctum');

Route::prefix('admin')->middleware(['auth:sanctum', 'ensure.admin'])->group(function (): void {
    Route::get('/overview', AdminOverviewController::class);
    Route::get('/users', [AdminUserController::class, 'index']);
    Route::get('/users/{user}', [AdminUserController::class, 'show']);
    Route::post('/users/{user}/suspend', [AdminUserController::class, 'suspend']);
    Route::post('/users/{user}/unsuspend', [AdminUserController::class, 'unsuspend']);
    Route::delete('/users/{user}', [AdminUserController::class, 'anonymize']);
    Route::get('/audit-log', [AdminAuditLogController::class, 'index']);
    Route::get('/ai-accuracy', AdminAiAccuracyController::class);
    Route::post('/impersonate/{user}', [ImpersonationController::class, 'start']);
    Route::delete('/impersonate', [ImpersonationController::class, 'stop']);
});
