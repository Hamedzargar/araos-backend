<?php

namespace App\Events;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Generic "model deleted" event dispatched by the AuditObserver for any
 * auditable model. Carries the full state at deletion time.
 */
class ModelDeleted extends AuditableEvent
{
    public function __construct(Model $subject, ?Model $actor, array $before = [], array $metadata = [])
    {
        parent::__construct(
            $actor,
            $subject,
            Str::kebab(class_basename($subject)).'.deleted',
            $before,
            [],
            $metadata,
        );
    }
}