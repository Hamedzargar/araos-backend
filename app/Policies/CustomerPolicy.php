<?php

namespace App\Policies;

use App\Models\Admin;
use App\Models\Customer;

class CustomerPolicy
{
    public function viewAny(Admin $user): bool
    {
        return $this->canRead($user);
    }

    public function view(Admin $user, Customer $customer): bool
    {
        if ($this->isScopedCrmSpecialist($user)) {
            return $customer->unitCrmSpecialists()
                ->where('admin_id', $user->id)
                ->exists();
        }

        return $this->canRead($user);
    }

    public function create(Admin $user): bool
    {
        return $this->canManage($user);
    }

    public function update(Admin $user, Customer $customer): bool
    {
        return $this->canManage($user)
            || $user->getAllPermissions()->pluck('name')->contains('crm.leads.manage');
    }

    public function delete(Admin $user, Customer $customer): bool
    {
        return $this->canManage($user);
    }

    protected function canRead(Admin $user): bool
    {
        if ($user->hasRole('super-admin')) {
            return true;
        }

        return $user->getAllPermissions()->pluck('name')->intersect([
            'crm.customers.view',
            'crm.customers.manage',
            'marketing.leads.view',
            'marketing.leads.manage',
            'marketing.leads.prospector',
            'marketing.leads.prospector-head',
            'marketing.leads.prospector-manager',
            'marketing.input-requests.view',
            'marketing.input-requests.manage',
            'crm.leads.view',
            'crm.leads.manage',
            'crm.leads.cartable.view',
            'crm.leads.cartable.manage',
            'crm.leads.cartable.manage.own',
            'sales.leads.negotiate',
            'sales.leads.super-negotiator',
            'sales.pre-invoices.view',
            'sales.pre-invoices.manage',
            'sales.pre-invoices.manage.own',
            'sales.invoices.view',
            'sales.invoices.manage',
            'sales.invoices.manage.own',
            'sales.credits.view',
            'sales.credits.manage',
            'sales.shop.view',
            'sales.shop.manage',
            'finance.pre-invoices.view',
            'finance.pre-invoices.manage',
            'finance.credits.view',
            'finance.credits.manage',
            'finance.payments.view',
            'finance.payments.manage',
            'finance.customer-debts.view',
            'finance.customer-debts.manage',
            'finance.cancellation-requests.view',
            'finance.cancellation-requests.manage',
            'finance.supply-order-payment-requests.view',
            'finance.supply-order-payment-requests.manage',
            'finance.supply-order-payment-orders.view',
            'finance.supply-order-payment-orders.manage',
            'production.deliveries.view',
            'production.deliveries.manage',
            'supply.officer',
            'supply.printed-officer',
            'supply.manager',
            'supply.printed-manager',
        ])->isNotEmpty();
    }

    protected function canManage(Admin $user): bool
    {
        return $user->hasRole('super-admin') || $user->can('crm.customers.manage');
    }

    public function isScopedCrmSpecialist(Admin $user): bool
    {
        return $user->hasRole('crm-specialist') && ! $user->can('crm.customers.manage');
    }
}
