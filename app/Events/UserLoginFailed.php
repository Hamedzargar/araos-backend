<?php

namespace App\Events;

use Illuminate\Database\Eloquent\Model;

/**
 * Failed login attempt. The account may be unknown (null subject);
 * the actor is always null because the attempt was not authenticated.
 */
class UserLoginFailed extends AuditableEvent
{
    public function __construct(?Model $account, string $action = 'auth.login_failed', array $metadata = [])
    {
        parent::__construct(null, $account, $action, [], [], $metadata);
    }
}