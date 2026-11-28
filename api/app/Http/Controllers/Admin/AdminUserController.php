<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminUserController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $users = User::query()
            ->withCount(['transactions', 'accounts'])
            ->when($request->filled('q'), function ($query) use ($request): void {
                $search = '%'.$request->string('q')->toString().'%';
                $query->where(fn ($users) => $users
                    ->where('name', 'like', $search)
                    ->orWhere('email', 'like', $search)
                    ->orWhere('business_name', 'like', $search));
            })
            ->when($request->input('plan') === 'paid', fn ($query) => $query->whereNotNull('stripe_id'))
            ->when($request->input('plan') === 'trial', fn ($query) => $query->whereNull('stripe_id'))
            ->latest()
            ->paginate(25);

        return response()->json($users);
    }

    public function show(User $user, Request $request): JsonResponse
    {
        return response()->json([
            'user' => $user,
            'accounts' => $user->accounts()->get(),
            'transactions' => $user->transactions()->latest('transacted_at')->paginate(50),
            'suggestions' => $user->suggestions()->latest()->limit(100)->get(),
            'journal_entries' => $user->journalEntries()->with('lines')->latest('posted_at')->limit(100)->get(),
            'tax_payments' => $user->taxPayments()->latest('paid_on')->get(),
            'chat_messages' => $user->chatMessages()->latest()->limit(100)->get(),
            'audit_log' => AuditLog::query()->where('user_id', $user->getKey())->latest('created_at')->limit(100)->get(),
        ]);
    }

    public function suspend(User $user, Request $request): JsonResponse
    {
        $auditLogger = app(AuditLogger::class);

        return $auditLogger->withoutAutomaticAudit($user, function () use ($user, $request, $auditLogger): JsonResponse {
            $before = ['suspended_at' => $user->suspended_at];
            $user->forceFill(['suspended_at' => now()])->save();

            $auditLogger->log(
                'admin.user.suspended', $user, $before, ['suspended_at' => $user->suspended_at],
                (int) $user->getKey(), 'admin', (int) $request->user()->getKey(), request: $request
            );

            return response()->json(['user' => $user->fresh()]);
        });
    }

    public function unsuspend(User $user, Request $request): JsonResponse
    {
        $auditLogger = app(AuditLogger::class);

        return $auditLogger->withoutAutomaticAudit($user, function () use ($user, $request, $auditLogger): JsonResponse {
            $before = ['suspended_at' => $user->suspended_at];
            $user->forceFill(['suspended_at' => null])->save();

            $auditLogger->log(
                'admin.user.unsuspended', $user, $before, ['suspended_at' => null],
                (int) $user->getKey(), 'admin', (int) $request->user()->getKey(), request: $request
            );

            return response()->json(['user' => $user->fresh()]);
        });
    }
}
