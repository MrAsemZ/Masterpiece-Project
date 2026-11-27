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

        app(AuditLogger::class)->log(
            'admin.read.users', userId: null, actor: 'admin', actorId: (int) $request->user()->getKey(),
            afterValues: ['page' => $users->currentPage(), 'result_count' => $users->count(), 'user_ids' => $users->getCollection()->modelKeys()], request: $request
        );

        foreach ($users->getCollection() as $listedUser) {
            app(AuditLogger::class)->log(
                'admin.read.user_summary', $listedUser, [], [], (int) $listedUser->getKey(),
                'admin', (int) $request->user()->getKey(), request: $request
            );
        }

        return response()->json($users);
    }

    public function show(User $user, Request $request): JsonResponse
    {
        app(AuditLogger::class)->log(
            'admin.read.user', $user, [], [], (int) $user->getKey(), 'admin', (int) $request->user()->getKey(), request: $request
        );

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
        $before = ['suspended_at' => $user->suspended_at];
        $user->forceFill(['suspended_at' => now()])->save();

        app(AuditLogger::class)->log(
            'admin.user.suspended', $user, $before, ['suspended_at' => $user->suspended_at],
            (int) $user->getKey(), 'admin', (int) $request->user()->getKey(), request: $request
        );

        return response()->json(['user' => $user->fresh()]);
    }

    public function unsuspend(User $user, Request $request): JsonResponse
    {
        $before = ['suspended_at' => $user->suspended_at];
        $user->forceFill(['suspended_at' => null])->save();

        app(AuditLogger::class)->log(
            'admin.user.unsuspended', $user, $before, ['suspended_at' => null],
            (int) $user->getKey(), 'admin', (int) $request->user()->getKey(), request: $request
        );

        return response()->json(['user' => $user->fresh()]);
    }

    public function anonymize(User $user, Request $request): JsonResponse
    {
        abort_if($user->is_admin, 422, 'Admin accounts cannot be anonymized through this endpoint.');

        $before = $user->only(['name', 'business_name', 'email']);
        $user->forceFill([
            'name' => 'Deleted User',
            'business_name' => 'Anonymized',
            'email' => 'anonymized-'.$user->getKey().'@invalid.rasin',
            'stripe_id' => null,
            'payment_type' => null,
            'payment_last_four' => null,
            'anonymized_at' => now(),
        ])->save();

        app(AuditLogger::class)->log(
            'admin.user.anonymized', $user, $before, ['anonymized_at' => $user->anonymized_at],
            (int) $user->getKey(), 'admin', (int) $request->user()->getKey(), request: $request
        );

        return response()->json(['user' => $user->fresh()]);
    }
}
