<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AuditLogIndexRequest;
use App\Http\Resources\Admin\AuditLogResource;
use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;

class AdminAuditLogController extends Controller
{
    public function index(AuditLogIndexRequest $request): JsonResponse
    {
        $filters = $request->validated();

        $logs = AuditLog::query()
            ->with('user:id,name,email,suspended_at,anonymized_at')
            ->when($filters['user_id'] ?? null, fn (Builder $query, string|int $userId): Builder => $query->where('user_id', $userId))
            ->when($filters['q'] ?? null, fn (Builder $query, string $term): Builder => $query->searchUser($term))
            ->when($filters['actor'] ?? null, fn (Builder $query, string $actor): Builder => $query->where('actor', $actor))
            ->when($filters['action'] ?? null, fn (Builder $query, string $action): Builder => $query->where('action', $action))
            ->when(
                ($filters['from'] ?? null) || ($filters['to'] ?? null),
                fn (Builder $query): Builder => $query->between($filters['from'] ?? null, $filters['to'] ?? null),
            )
            ->latest('id')
            ->paginate($filters['per_page'] ?? 25)
            ->withQueryString();

        return response()->json($logs->through(fn (AuditLog $log): AuditLogResource => AuditLogResource::make($log)));
    }
}
