<?php

namespace App\Events;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Base class for every domain event that may produce an audit row and/or
 * notifications. Listeners decide what to do with it.
 */
abstract class AuditableEvent
{
    use Dispatchable;

    /**
     * @param  Model|null  $actor    The authenticated actor, or null for system actions.
     * @param  Model|null  $subject  The model the event is about.
     * @param  string      $action   Stable action string, e.g. 'product.updated'.
     * @param  array       $before   State before the mutation.
     * @param  array       $after    State after the mutation.
     * @param  array       $metadata ip, user_agent, request_id, extra context.
     */
    public function __construct(
        public readonly ?Model $actor,
        public readonly ?Model $subject,
        public readonly string $action,
        public readonly array $before = [],
        public readonly array $after = [],
        public readonly array $metadata = [],
    ) {
    }
}