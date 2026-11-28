<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AdminUserIndexRequest;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminUserController extends Controller
{
    public function index(AdminUserIndexRequest $request): JsonResponse
    {
        $filters = $request->validated();

        $users = User::query()->where('is_admin', false)
            ->withCount(['transactions', 'accounts'])
            ->when($filters['q'] ?? null, function ($query, string $term): void {
                $search = '%'.$term.'%';
                $query->where(fn ($users) => $users
                    ->where('name', 'like', $search)
                    ->orWhere('email', 'like', $search)
                    ->orWhere('business_name', 'like', $search));
            })
            ->when(($filters['plan'] ?? null) === 'paid', fn ($query) => $query->whereNotNull('stripe_id'))
            ->when(($filters['plan'] ?? null) === 'trial', fn ($query) => $query->whereNull('stripe_id'))
            ->when($filters['status'] ?? null, function ($query, string $status): void {
                match ($status) {
                    'active' => $query->whereNull('anonymized_at')->whereNull('suspended_at'),
                    'suspended' => $query->whereNull('anonymized_at')->whereNotNull('suspended_at'),
                    'closed' => $query->whereNotNull('anonymized_at'),
                };
            })
            ->latest()
            ->paginate(25);

        return response()->json($users);
    }

    public function show(User $user): JsonResponse
    {
        abort_if($user->is_admin, 404);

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
        abort_if($user->is_admin, 404);
        abort_if(
            (int) $request->user()->getKey() === (int) $user->getKey(),
            403,
            'You cannot suspend your own account.',
        );
        abort_if($user->is_admin, 403, 'Admin accounts cannot be suspended.');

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
        abort_if($user->is_admin, 404);
        abort_if($user->is_admin, 403, 'Admin accounts cannot be unsuspended.');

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
