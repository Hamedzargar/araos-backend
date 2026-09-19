<?php

namespace App\Events;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Generic "model updated" event dispatched by the AuditObserver for any
 * auditable model. Carries the full before/after state.
 */
class ModelUpdated extends AuditableEvent
{
    public function __construct(Model $subject, ?Model $actor, array $before, array $after, array $metadata = [])
    {
        parent::__construct(
            $actor,
            $subject,
            Str::kebab(class_basename($subject)).'.updated',
            $before,
            $after,
            $metadata,
        );
    }
}