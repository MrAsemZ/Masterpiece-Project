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
        self::$before ??= new WeakMap();
    }

    public function created(Model $model): void
    {
        $this->logger->log('model.created', $model, [], $model->getAttributes());
    }

    public function updating(Model $model): void
    {
        self::$before[$model] = $model->getOriginal();
    }

    public function updated(Model $model): void
    {
        $before = self::$before[$model] ?? [];
        unset(self::$before[$model]);

        $this->logger->log('model.updated', $model, $before, $model->getChanges());
    }

    public function deleting(Model $model): void
    {
        self::$before[$model] = $model->getAttributes();
    }

    public function deleted(Model $model): void
    {
        $before = self::$before[$model] ?? $model->getAttributes();
        unset(self::$before[$model]);

        $this->logger->log('model.deleted', $model, $before, []);
    }
}
