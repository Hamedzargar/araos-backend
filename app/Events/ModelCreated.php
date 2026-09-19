<?php

namespace App\Events;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Generic "model created" event dispatched by the AuditObserver for any
 * auditable model. Action is derived from the model, e.g. 'product.created'.
 */
class ModelCreated extends AuditableEvent
{
    public function __construct(Model $subject, ?Model $actor, array $after = [], array $metadata = [])
    {
        parent::__construct(
            $actor,
            $subject,
            Str::kebab(class_basename($subject)).'.created',
            [],
            $after,
            $metadata,
        );
    }
}