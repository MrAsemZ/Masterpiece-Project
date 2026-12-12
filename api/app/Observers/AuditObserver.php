<?php

namespace App\Observers;

use App\Services\AuditLogger;
use Illuminate\Database\Eloquent\Model;
use WeakMap;

class AuditObserver
{
    /** @var WeakMap<Model, array<string, mixed>> */
    private static ?WeakMap $before = null;

    public function __construct(private readonly AuditLogger $logger)
    {
        self::$before ??= new WeakMap;
    }

    public function created(Model $model): void
    {
        if (AuditLogger::isAutomaticAuditSuppressed($model)) {
            return;
        }

        $this->logger->log('model.created', $model, [], $this->auditableAttributes($model->getAttributes()));
    }

    // Bulk inserts do not fire Eloquent's created event.
    // Use the same exclusions as a single creation before writing the audit rows together.
    public function createdMany(iterable $models): void
    {
        $creations = [];
        foreach ($models as $model) {
            if (! AuditLogger::isAutomaticAuditSuppressed($model)) {
                $creations[] = [$model, $this->auditableAttributes($model->getAttributes())];
            }
        }

        $this->logger->logCreations($creations);
    }

    public function updating(Model $model): void
    {
        if (AuditLogger::isAutomaticAuditSuppressed($model)) {
            unset(self::$before[$model]);

            return;
        }

        $dirtyAttributes = $this->auditableAttributes($model->getDirty());
        self::$before[$model] = array_intersect_key($model->getRawOriginal(), $dirtyAttributes);
    }

    public function updated(Model $model): void
    {
        if (AuditLogger::isAutomaticAuditSuppressed($model)) {
            unset(self::$before[$model]);

            return;
        }

        $before = self::$before[$model] ?? [];
        unset(self::$before[$model]);
        $after = array_intersect_key($this->auditableAttributes($model->getChanges()), $before);
        $before = array_intersect_key($before, $after);

        if ($after !== []) {
            $this->logger->log('model.updated', $model, $before, $after);
        }
    }

    public function deleting(Model $model): void
    {
        if (AuditLogger::isAutomaticAuditSuppressed($model)) {
            unset(self::$before[$model]);

            return;
        }

        self::$before[$model] = $this->auditableAttributes($model->getAttributes());
    }

    public function deleted(Model $model): void
    {
        if (AuditLogger::isAutomaticAuditSuppressed($model)) {
            unset(self::$before[$model]);

            return;
        }

        $before = self::$before[$model] ?? $model->getAttributes();
        unset(self::$before[$model]);

        $this->logger->log('model.deleted', $model, $before, []);
    }

    /** @param array<string, mixed> $attributes @return array<string, mixed> */
    private function auditableAttributes(array $attributes): array
    {
        unset($attributes['updated_at'], $attributes['last_active_at'], $attributes['sms_phone']);

        return $this->logger->withoutSecrets($attributes);
    }
}
