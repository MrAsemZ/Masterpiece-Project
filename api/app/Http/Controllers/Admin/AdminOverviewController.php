<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\ImportBatch;
use App\Models\Suggestion;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Http\JsonResponse;

class AdminOverviewController extends Controller
{
    public function __invoke(): JsonResponse
    {
        return response()->json([
            'users' => User::query()->where('is_admin', false)->count(),
            'paying_users' => User::query()->where('is_admin', false)->whereNotNull('stripe_id')->count(),
            'suspended_users' => User::query()
                ->where('is_admin', false)
                ->whereNull('anonymized_at')
                ->whereNotNull('suspended_at')
                ->count(),
            'transactions' => Transaction::query()->count(),
            'suggestions_pending' => Suggestion::query()->where('status', 'pending')->count(),
            'audit_events' => AuditLog::query()->count(),
            'latest_signups' => User::query()
                ->where('is_admin', false)
                ->latest()
                ->limit(5)
                ->get(['id', 'name', 'business_name', 'email', 'suspended_at', 'anonymized_at', 'created_at']),
            'recent_import_errors' => ImportBatch::query()
                ->where(fn ($query) => $query->where('status', 'failed')->orWhereNotNull('errors'))
                ->latest()->limit(10)->get(['id', 'user_id', 'original_filename', 'status', 'errors', 'created_at']),
        ]);
    }
}
