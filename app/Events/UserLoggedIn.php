<?php

namespace App\Events;

use Illuminate\Database\Eloquent\Model;

/**
 * Successful login (web user or admin). The account owner is the actor.
 */
class UserLoggedIn extends AuditableEvent
{
    public function __construct(Model $account, string $action = 'auth.logged_in', array $metadata = [])
    {
        parent::__construct($account, $account, $action, [], [], $metadata);
    }
}