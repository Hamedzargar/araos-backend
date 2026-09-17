<?php

namespace App\Http\Controllers;

use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Facades\Gate;

abstract class Controller
{
    use AuthorizesRequests;

    /**
     * Apply the registered policy's `scopeForUser` query scope to the given
     * builder, restricting records to those the current user may access.
     *
     * @param  \Illuminate\Database\Eloquent\Builder  $query
     * @param  string  $class  The model class to resolve the policy for.
     * @return \Illuminate\Database\Eloquent\Builder
     */
    protected function scopeFor($query, string $class)
    {
        $policy = Gate::getPolicyFor($class);

        if ($policy && method_exists($policy, 'scopeForUser')) {
            return $policy->scopeForUser($query, request()->user());
        }

        return $query;
    }
}