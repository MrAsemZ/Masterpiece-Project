<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\JournalLine;
use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Model as EloquentModel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use WeakMap;

class AuditLogger
{
    /** @var WeakMap<EloquentModel, int>|null */
    private static ?WeakMap $suppressedModels = null;

    /** @template TResult @param Closure(): TResult $callback @return TResult */
    public function withoutAutomaticAudit(EloquentModel $model, Closure $callback): mixed
    {
        self::$suppressedModels ??= new WeakMap;
        self::$suppressedModels[$model] = (self::$suppressedModels[$model] ?? 0) + 1;

        try {
            return $callback();
        } finally {
            $suppressionDepth = self::$suppressedModels[$model] ?? 1;

            if ($suppressionDepth === 1) {
                unset(self::$suppressedModels[$model]);
            } else {
                self::$suppressedModels[$model] = $suppressionDepth - 1;
            }
        }
    }

    public static function isAutomaticAuditSuppressed(EloquentModel $model): bool
    {
        return isset(self::$suppressedModels[$model]);
    }

    /** @param array<string, mixed> $beforeValues @param array<string, mixed> $afterValues */
    public function log(
        string $action,
        ?EloquentModel $subject = null,
        array $beforeValues = [],
        array $afterValues = [],
        ?int $userId = null,
        ?string $actor = null,
        ?int $actorId = null,
        ?int $actingAsAdminId = null,
        ?Request $request = null,
    ): AuditLog {
        $request ??= app()->bound('request') ? request() : null;
        $authUser = Auth::user();
        $actingAsAdminId ??= $request?->hasSession()
            ? $request->session()->get('admin_impersonator_id')
            : null;

        if ($userId === null && $subject !== null) {
            $userId = $this->subjectUserId($subject);
        }

        if ($actor === null) {
            $actor = $actingAsAdminId !== null || $authUser?->is_admin
                ? 'admin'
                : ($authUser ? 'user' : 'system');
        }

        if ($actorId === null) {
            $actorId = $actingAsAdminId ?? ($authUser?->getAuthIdentifier());
        }

        return AuditLog::create([
            'user_id' => $userId,
            'actor' => $actor,
            'actor_id' => $actorId,
            'acting_as_admin_id' => $actingAsAdminId,
            'action' => $action,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'before_values' => $this->withoutSecrets($beforeValues),
            'after_values' => $this->withoutSecrets($afterValues),
            'ip' => $request?->ip(),
            'user_agent' => $request?->userAgent(),
            'request_id' => $this->requestId($request),
            'created_at' => now(),
        ]);
    }

    /** @param array<string, mixed> $values @return array<string, mixed> */
    public function withoutSecrets(array $values): array
    {
        $safe = [];

        foreach ($values as $key => $value) {
            if (preg_match('/password|remember.?token|two.?factor|secret|recovery.?code|api.?key|access.?token/i', (string) $key)) {
                continue;
            }

            $safe[$key] = is_array($value) ? $this->withoutSecrets($value) : $value;
        }

        return $safe;
    }

    private function subjectUserId(EloquentModel $subject): ?int
    {
        if ($subject instanceof User) {
            return (int) $subject->getKey();
        }

        if ($subject->getAttribute('user_id') !== null) {
            return (int) $subject->getAttribute('user_id');
        }

        if ($subject instanceof JournalLine) {
            return $subject->journalEntry?->user_id;
        }

        return null;
    }

    private function requestId(?Request $request): string
    {
        $existing = $request?->attributes->get('audit_request_id');

        if (is_string($existing) && Str::isUuid($existing)) {
            return $existing;
        }

        $requestId = $request?->header('X-Request-ID');
        $requestId = is_string($requestId) && Str::isUuid($requestId) ? $requestId : (string) Str::uuid();
        $request?->attributes->set('audit_request_id', $requestId);

        return $requestId;
    }
}
