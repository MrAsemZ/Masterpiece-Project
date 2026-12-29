<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AdminUserIndexRequest;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdminUserController extends Controller
{
    public function index(AdminUserIndexRequest $request): JsonResponse
    {
        $filters = $request->validated();

        $users = User::query()->customers()
            ->withCount(['transactions', 'accounts'])
            ->when($filters['q'] ?? null, function ($query, string $term): void {
                $search = '%'.$term.'%';
                $query->where(fn ($users) => $users
                    ->where('name', 'like', $search)
                    ->orWhere('email', 'like', $search)
                    ->orWhere('business_name', 'like', $search));
            })
            ->when(($filters['plan'] ?? null) === 'paid', fn ($query) => $query->paying())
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
            'audit_log' => AuditLog::query()->where('user_id', $user->getKey())->latest('created_at')->limit(100)->get()
                ->map(function (AuditLog $entry) {
                    $logger = app(AuditLogger::class);
                    foreach (['before_values', 'after_values'] as $field) {
                        if ($entry->$field !== null) {
                            $entry->$field = $logger->withoutSecrets($entry->$field);
                        }
                    }

                    return $entry;
                }),
        ]);
    }

    public function suspend(User $user, Request $request): JsonResponse
    {
        return $this->setSuspension($user, $request, true);
    }

    public function unsuspend(User $user, Request $request): JsonResponse
    {
        return $this->setSuspension($user, $request, false);
    }

    private function setSuspension(User $user, Request $request, bool $suspend): JsonResponse
    {
        return DB::transaction(function () use ($user, $request, $suspend): JsonResponse {
            $user = User::query()->customers()->lockForUpdate()->findOrFail($user->getKey());
            abort_if($user->anonymized_at !== null, 403, 'Closed accounts cannot change status.');
            abort_if($suspend && $user->suspended_at !== null, 422, 'This account is already suspended.');
            abort_if(! $suspend && $user->suspended_at === null, 422, 'This account is not suspended.');

            $auditLogger = app(AuditLogger::class);
            $before = ['suspended_at' => $user->suspended_at];
            $auditLogger->withoutAutomaticAudit($user, function () use ($user, $suspend): void {
                $user->forceFill(['suspended_at' => $suspend ? now() : null])->save();
            });

            $auditLogger->log(
                $suspend ? 'admin.user.suspended' : 'admin.user.unsuspended',
                $user, $before, ['suspended_at' => $user->suspended_at],
                (int) $user->getKey(), 'admin', (int) $request->user()->getKey(), request: $request
            );

            return response()->json(['user' => $user]);
        });
    }
}
