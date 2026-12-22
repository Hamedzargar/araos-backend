<?php

namespace App\Policies;

use App\Models\Admin;
use App\Models\Credit;

class CreditPolicy
{
    public function view(Admin $user, Credit $credit): bool
    {
        if ($user->hasRole('super-admin')) {
            return true;
        }

        return $user->getAllPermissions()->pluck('name')->intersect([
            'sales.credits.view',
            'sales.credits.manage',
            'finance.credits.view',
            'finance.credits.manage',
            'finance.payments.view',
            'finance.payments.manage',
            'sales.pre-invoices.view',
            'sales.pre-invoices.manage',
            'sales.pre-invoices.manage.own',
            'finance.pre-invoices.view',
            'finance.pre-invoices.manage',
        ])->isNotEmpty();
    }

    public function manage(Admin $user, Credit $credit): bool
    {
        if ($user->hasRole('super-admin')) {
            return true;
        }

        return $user->getAllPermissions()->pluck('name')->intersect([
            'sales.credits.manage',
            'sales.pre-invoices.manage',
            'sales.pre-invoices.manage.own',
        ])->isNotEmpty();
    }
}
