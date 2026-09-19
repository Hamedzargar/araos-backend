<?php

namespace App\Observers;

use App\Events\ModelCreated;
use App\Events\ModelDeleted;
use App\Events\ModelUpdated;
use App\Support\AuditContext;
use Illuminate\Database\Eloquent\Model;

/**
 * Generic observer for auditable models.
 *
 * Captures before/after state and dispatches the corresponding domain event.
 * It never writes audit rows directly — the AuditListener does that.
 */
class AuditObserver
{
    public function created(Model $model): void
    {
        event(new ModelCreated($model, AuditContext::actor(), $model->getAttributes(), AuditContext::metadata()));
    }

    public function updated(Model $model): void
    {
        event(new ModelUpdated(
            $model,
            AuditContext::actor(),
            $model->getOriginal(),
            $model->getAttributes(),
            AuditContext::metadata(),
        ));
    }

    public function deleted(Model $model): void
    {
        event(new ModelDeleted($model, AuditContext::actor(), $model->getAttributes(), AuditContext::metadata()));
    }
}