<?php

namespace Database\Seeders;

use App\Models\Role;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;

class RoleSeeder extends Seeder
{
    /**
     * Final role catalog. `permissions` = '*' means every catalog permission
     * except `admins.roles.assign`.
     */
    protected const ROLES = [
        'data-entry-specialist' => [
            'label' => 'کارشناس ورود اطلاعات',
            'modules' => ['products', 'data-entry-requests'],
            'permissions' => [
                'products.view',
                'products.manage',
                'products.manage.own',
                'products.settings.view',
                'products.settings.manage',
                'data-entry-requests.view',
                'data-entry-requests.manage',
            ],
        ],
        'design-operations-specialist' => [
            'label' => 'کارشناس عملیات طراحی',
            'modules' => ['products', 'bundles', 'design'],
            'permissions' => [
                'products.view',
                'bundles.view',
                'design-projects.view',
                'design-projects.manage.own',
            ],
        ],
        'product-specialist' => [
            'label' => 'کارشناس محصول',
            'modules' => ['products', 'bundles', 'design', 'sales'],
            'permissions' => [
                'products.view',
                'products.manage.own',
                'bundles.view',
                'bundles.manage.own',
                'sales.shop.view',
                'design-projects.view',
                'design-projects.manage.own',
                'supply.printed-officer',
            ],
        ],
        'print-specialist' => [
            'label' => 'کارشناس چاپ',
            'modules' => ['suppliers', 'inquiries', 'price-inquiries', 'supplier-accounting', 'production', 'supply', 'products'],
            'permissions' => [
                'supply.printed-officer',
                'data-entry-requests.view',
            ],
        ],
        'product-manager' => [
            'label' => 'مدیر محصول',
            'modules' => ['products', 'bundles', 'design', 'sales', 'suppliers', 'inquiries', 'price-inquiries', 'supplier-accounting', 'production', 'supply'],
            'permissions' => [
                'supply.printed-manager',
                'sales.shop.view',
                'data-entry-requests.view',
                'products.view',
                'design-projects.view',
                'design-projects.manage',
                'bundles.view',
                'bundles.manage',
                'bundles.settings.view',
                'bundles.settings.manage',
            ],
        ],
        'supply-manager' => [
            'label' => 'مدیر تامین',
            'modules' => ['suppliers', 'inquiries', 'price-inquiries', 'supplier-accounting', 'production', 'supply', 'products', 'sales'],
            'permissions' => [
                'supply.manager',
                'sales.shop.view',
                'products.view',
                'supply.settings.view',
                'supply.settings.manage',
            ],
        ],
        'supply-specialist' => [
            'label' => 'کارشناس تامین',
            'modules' => ['suppliers', 'inquiries', 'price-inquiries', 'supplier-accounting', 'production', 'supply', 'products'],
            'permissions' => [
                'products.view',
                'supply.officer',
                'data-entry-requests.view',
            ],
        ],
        'operations-manager' => [
            'label' => 'مدیر عملیات',
            'modules' => ['production', 'products', 'bundles', 'operations'],
            'permissions' => [
                'production.slots.view',
                'production.operations.view',
                'production.operations.manage',
                'products.view',
                'bundles.view',
                'operation-decisions.view',
                'operation-decisions.manage',
                'operation-bundles.view',
                'operation-bundles.manage',
                'production.batches.view',
            ],
        ],
        'warehouse-manager' => [
            'label' => 'مدیر انبار',
            'modules' => ['production', 'products'],
            'permissions' => [
                'products.view',
                'warehouses.view',
                'warehouses.manage',
                'warehouses.stock.adjust',
            ],
        ],
        'warehouse-specialist' => [
            'label' => 'کارشناس انبار',
            'modules' => ['production', 'products'],
            'permissions' => [
                'products.view',
                'warehouses.view',
            ],
        ],
        'sales-manager' => [
            'label' => 'مدیر فروش',
            'modules' => ['sales', 'sale-pricing', 'price-inquiries', 'products'],
            'permissions' => [
                'products.view',
                'sales.shop.view',
                'sales.shop.manage',
                'sales.leads.super-negotiator',
                'sales.invoices.manage',
                'sales.invoices.view',
                'sales.pre-invoices.view',
                'sales.pre-invoices.manage',
                'sales.coupons.view',
                'sales.coupons.manage',
                'sales.credits.view',
                'sales.credits.manage',
                'sale-pricing.view',
                'sale-pricing.manage',
                'sales.price-inquiries.view',
                'sales.price-inquiries.manage',
            ],
        ],
        'sales-specialist' => [
            'label' => 'کارشناس فروش',
            'modules' => ['sales', 'products'],
            'permissions' => [
                'products.view',
                'sales.shop.view',
                'sales.shop.manage',
                'sales.leads.negotiate',
                'sales.invoices.manage.own',
                'sales.pre-invoices.manage.own',
            ],
        ],
        'marketing-manager' => [
            'label' => 'مدیر مارکتینگ',
            'modules' => ['marketing', 'crm', 'sales', 'products'],
            'permissions' => [
                'sales.shop.view',
                'products.view',
                'crm.customers.view',
                'marketing.settings.view',
                'marketing.settings.manage',
                'marketing.input-requests.view',
                'marketing.leads.manage',
                'marketing.leads.pools.view',
                'marketing.leads.pools.manage',
                'marketing.leads.prospector-manager',
                'marketing.showroom.view',
                'marketing.showroom.manage',
                'marketing.showroom-slots.view',
            ],
        ],
        'marketing-team-lead' => [
            'label' => 'سرپرست تیم مارکتینگ',
            'modules' => ['marketing', 'crm', 'sales', 'products'],
            'permissions' => [
                'sales.shop.view',
                'products.view',
                'crm.customers.view',
                'marketing.settings.view',
                'marketing.input-requests.view',
                'marketing.leads.manage',
                'marketing.leads.pools.view',
                'marketing.leads.pools.manage',
                'marketing.leads.death-pool.view',
                'marketing.leads.death-pool.manage',
                'marketing.leads.prospector-head',
                'marketing.showroom.view',
                'marketing.showroom.manage',
                'marketing.showroom-slots.view',
            ],
        ],
        'marketing-specialist' => [
            'label' => 'کارشناس مارکتینگ',
            'modules' => ['marketing', 'sales', 'products'],
            'permissions' => [
                'marketing.leads.prospector',
                'sales.shop.view',
                'products.view',
            ],
        ],
        'crm-manager' => [
            'label' => 'مدیر CRM',
            'modules' => ['crm', 'sales', 'products'],
            'permissions' => [
                'sales.shop.view',
                'products.view',
                'crm.customers.view',
                'crm.customers.manage',
                'crm.leads.cartable.manage.own',
                'crm.leads.pools.view',
                'crm.leads.pools.manage',
                'crm.happy-calls.view',
                'crm.happy-calls.manage',
                'crm.settings.view',
                'crm.settings.manage',
            ],
        ],
        'crm-specialist' => [
            'label' => 'کارشناس CRM',
            'modules' => ['crm', 'sales', 'products'],
            'permissions' => [
                'sales.shop.view',
                'products.view',
                'crm.customers.view',
                'crm.customers.request-lead',
                'crm.leads.cartable.manage.own',
                'crm.happy-calls.view',
                'crm.happy-calls.evaluate',
            ],
        ],
        'lead-evaluator' => [
            'label' => 'ارزیاب لید',
            'modules' => ['marketing', 'crm', 'sales', 'products'],
            'permissions' => [
                'marketing.leads.pools.view',
                'crm.customers.view',
                'marketing.input-requests.view',
                'marketing.input-requests.manage',
            ],
        ],
        'production-manager' => [
            'label' => 'مدیر تولید',
            'modules' => ['production'],
            'permissions' => [
                'production.slots.view',
                'production.slots.manage',
                'production.batches.view',
                'production.batches.manage',
                'production.operations.view',
                'production.operations.manage',
                'production.monitoring.view',
                'production.finalized-batches.view',
                'production.finalized-batches.manage',
                'production.deliveries.view',
            ],
        ],
        'production-specialist' => [
            'label' => 'کارشناس تولید',
            'modules' => ['production'],
            'permissions' => [
                'production.batches.view',
                'production.batches.manage',
                'production.operations.view',
                'production.operations.manage',
                'production.monitoring.view',
                'production.finalized-batches.view',
                'production.slots.view',
            ],
        ],
        'qc-specialist' => [
            'label' => 'کارشناس QC',
            'modules' => ['production'],
            'permissions' => [
                'production.batches.view',
                'production.operations.view',
                'production.operations.manage',
                'production.monitoring.view',
                'production.finalized-batches.view',
                'production.finalized-batches.manage',
            ],
        ],
        'delivery-specialist' => [
            'label' => 'کارشناس تحویل',
            'modules' => ['production'],
            'permissions' => [
                'production.deliveries.view',
                'production.deliveries.manage',
                'production.finalized-batches.view',
            ],
        ],
        'finance-manager' => [
            'label' => 'مدیر مالی',
            'modules' => ['finance'],
            'permissions' => [
                'finance.pre-invoices.view',
                'finance.pre-invoices.manage',
                'finance.cancellation-requests.view',
                'finance.cancellation-requests.manage',
                'finance.credits.view',
                'finance.credits.manage',
                'finance.customer-debts.view',
                'finance.customer-debts.manage',
                'finance.payments.view',
                'finance.payments.manage',
                'finance.coupon-budgets.view',
                'finance.coupon-budgets.manage',
                'finance.supply-orders.view',
                'finance.supply-orders.manage',
                'finance.supply-order-payment-requests.view',
                'finance.supply-order-payment-requests.manage',
                'finance.supply-order-payment-orders.view',
                'finance.supply-order-payment-orders.manage',
            ],
        ],
        'finance-specialist' => [
            'label' => 'کارشناس مالی',
            'modules' => ['finance'],
            'permissions' => [
                'finance.pre-invoices.view',
                'finance.pre-invoices.manage',
                'finance.cancellation-requests.view',
                'finance.cancellation-requests.manage',
                'finance.credits.view',
                'finance.credits.manage',
                'finance.customer-debts.view',
                'finance.payments.view',
                'finance.payments.manage',
                'finance.coupon-budgets.view',
                'finance.supply-orders.view',
                'finance.supply-orders.manage',
                'finance.supply-order-payment-requests.view',
                'finance.supply-order-payment-requests.manage',
                'finance.supply-order-payment-orders.view',
                'finance.supply-order-payment-orders.manage',
            ],
        ],
        'treasury-specialist' => [
            'label' => 'کارشناس خزانه',
            'modules' => ['finance'],
            'permissions' => [
                'finance.pre-invoices.view',
                'finance.payments.view',
                'finance.payments.manage',
                'finance.customer-debts.view',
                'finance.supply-orders.view',
                'finance.supply-order-payment-requests.view',
                'finance.supply-order-payment-orders.view',
                'finance.supply-order-payment-orders.pay',
            ],
        ],
        'system-manager' => [
            'label' => 'مدیر سیستم',
            'modules' => '*',
            'permissions' => '*',
        ],
    ];

    public function run(): void
    {
        $explicitPermissions = collect(self::ROLES)
            ->reject(fn (array $definition) => $definition['permissions'] === '*')
            ->flatMap(fn (array $definition) => $definition['permissions'])
            ->push('sales.shop.view')
            ->unique();

        foreach ($explicitPermissions as $permission) {
            Permission::firstOrCreate([
                'name' => $permission,
                'guard_name' => 'admin-api',
            ]);
        }

        $allPermissions = Permission::where('guard_name', 'admin-api')->pluck('name');
        $allModules = array_keys(config('permissions', []));

        foreach (self::ROLES as $name => $definition) {
            $role = Role::updateOrCreate(
                [
                    'name' => $name,
                    'guard_name' => 'admin-api',
                    'team_id' => null,
                ],
                [
                    'label' => $definition['label'],
                    'description' => $definition['label'],
                    'modules' => $definition['modules'] === '*'
                        ? $allModules
                        : $definition['modules'],
                ],
            );

            $permissions = $definition['permissions'] === '*'
                ? $allPermissions->reject(fn (string $permission) => $permission === 'admins.roles.assign')->values()->all()
                : $definition['permissions'];

            $permissions = array_values(array_unique(array_merge($permissions, ['sales.shop.view'])));

            $role->syncPermissions($permissions);
        }

        $this->command?->info('Roles seeded.');
    }
}
