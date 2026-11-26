<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class PermissionSeeder extends Seeder
{
    /**
     * Standardized permissions: [module].[action]
     * No department prefixes, no scope qualifiers (-own, -others)
     */
    protected const PERMISSIONS = [
        // Department permissions
        'departments.view',
        'departments.manage',
        'departments.members.manage',
        'departments.settings.manage',

        // Admin/User management
        'admins.view',
        'admins.create',
        'admins.edit',
        'admins.delete',
        'admins.roles.assign',

        // Products
        'products.view',
        'products.create',
        'products.edit',
        'products.delete',
        'products.archive',
        'products.supplier-inquiry.manage',

        // Bundles
        'bundles.view',
        'bundles.create',
        'bundles.edit',
        'bundles.delete',
        'bundles.archive',
        'bundles.tags.manage',
        'bundles.badges.manage',
        'bundles.pricing.manage',

        // Categories
        'categories.view',
        'categories.create',
        'categories.edit',
        'categories.delete',

        // Brands
        'brands.view',
        'brands.create',
        'brands.edit',
        'brands.delete',

        // Tags
        'tags.view',
        'tags.create',
        'tags.edit',
        'tags.delete',

        // Badges
        'badges.view',
        'badges.create',
        'badges.edit',
        'badges.delete',

        // Suppliers
        'suppliers.view',
        'suppliers.create',
        'suppliers.edit',
        'suppliers.delete',

        // Supplier accounting (supply-scoped purchases, payments, credits)
        'supplier-accounting.view',
        'supplier-accounting.manage',

        // Approvals
        'approvals.view',
        'approvals.reasons.manage',

        // Inquiries
        'inquiries.view',
        'inquiries.create',
        'inquiries.edit',
        'inquiries.delete',
        'inquiries.submit',
        'inquiries.cancel',

        // Sale-side pricing
        'sale-pricing.view',
        'price-inquiries.view',
        'sale-pricing.edit',
        'price-inquiries.view',
        'price-inquiries.request',
        'price-inquiries.manage',

        // Operations
        'operations.view',
        'operations.create',
        'operations.edit',
        'operations.delete',
        'operations.groups.manage',
        'operations.pricing.bulk-update',

        // Unit of Measures
        'unit-of-measures.view',
        'unit-of-measures.create',
        'unit-of-measures.edit',
        'unit-of-measures.delete',

        // Media
        'media.upload',
        'media.delete',

        // Colors (product variation lookup)
        'colors.view',
        'colors.create',
        'colors.edit',
        'colors.delete',

        // CRM
        'crm.settings.view',
        'crm.settings.manage',
        'crm.customers.view',
        'crm.customers.create',
        'crm.customers.edit',
        'crm.customers.delete',

        // Marketing
        'marketing.input-sources.view',
        'marketing.input-sources.manage',
        'marketing.leads.view',
        'marketing.leads.create',
        'marketing.leads.edit',
        'marketing.leads.delete',
        'marketing.leads.evaluate',
        'marketing.showroom.view',
        'marketing.showroom.manage',

        // Sales
        'sales.input-requests.view',
        'sales.input-requests.manage',
        'sales.meetings.view',
        'sales.meetings.manage',
        'sales.pre-invoices.manage',
        'sales.coupons.view',
        'sales.coupons.manage',
        'sales.credits.view',
        'sales.credits.manage',

        // Finance
        'finance.pre-invoices.view',
        'finance.pre-invoices.approve',
        'finance.coupons.view',
        'finance.coupons.manage',
        'finance.credits.view',
        'finance.credits.approve',
        'finance.payments.view',
        'finance.payments.pay',
        'finance.supply-orders.view',
        'finance.supply-orders.approve',

        // Design
        'design.projects.view',
        'design.projects.manage',

        // Production & Warehouse
        'production.warehouses.view',
        'production.warehouses.manage',
        'production.supply-orders.view',
        'production.supply-orders.manage',
        'production.slots.view',
        'production.slots.manage',
        'production.batches.view',
        'production.batches.manage',
    ];

    /**
     * Role definitions with their permissions
     * These are department-scoped roles (assigned via Spatie Teams)
     */
    protected const ROLES = [
        'super-admin' => '*', // All permissions (global, no team)

        // Department roles
        'manager' => [
            'departments.view',
            'departments.manage',
            'departments.members.manage',
            'departments.settings.manage',
            'admins.view',
            'products.view',
            'products.create',
            'products.edit',
            'products.delete',
            'products.archive',
            'products.supplier-inquiry.manage',
            'bundles.view',
            'bundles.create',
            'bundles.edit',
            'bundles.delete',
            'bundles.archive',
            'bundles.tags.manage',
            'bundles.badges.manage',
            'bundles.pricing.manage',
            'categories.view',
            'categories.create',
            'categories.edit',
            'categories.delete',
            'brands.view',
            'brands.create',
            'brands.edit',
            'brands.delete',
            'tags.view',
            'tags.create',
            'tags.edit',
            'tags.delete',
            'badges.view',
            'badges.create',
            'badges.edit',
            'badges.delete',
            'suppliers.view',
            'suppliers.create',
            'suppliers.edit',
            'suppliers.delete',
            'supplier-accounting.view',
            'supplier-accounting.manage',
            'approvals.view',
            'approvals.reasons.manage',
            'inquiries.view',
            'inquiries.create',
            'inquiries.edit',
            'inquiries.delete',
            'inquiries.submit',
            'inquiries.cancel',
            'sale-pricing.view',
            'price-inquiries.view',
            'sale-pricing.edit',
            'price-inquiries.view',
            'price-inquiries.request',
            'price-inquiries.manage',
            'operations.view',
            'operations.create',
            'operations.edit',
            'operations.delete',
            'operations.groups.manage',
            'operations.pricing.bulk-update',
            'unit-of-measures.view',
            'unit-of-measures.create',
            'unit-of-measures.edit',
            'unit-of-measures.delete',
            'media.upload',
            'media.delete',
            'colors.view',
            'colors.create',
            'colors.edit',
            'colors.delete',
            'crm.settings.view',
            'crm.settings.manage',
            'crm.customers.view',
            'crm.customers.create',
            'crm.customers.edit',
            'crm.customers.delete',
            'marketing.input-sources.view',
            'marketing.input-sources.manage',
            'marketing.leads.view',
            'marketing.leads.create',
            'marketing.leads.edit',
            'marketing.leads.delete',
            'marketing.leads.evaluate',
            'marketing.showroom.view',
            'marketing.showroom.manage',
            'sales.input-requests.view',
            'sales.input-requests.manage',
            'sales.meetings.view',
            'sales.meetings.manage',
            'sales.pre-invoices.manage',
            'sales.coupons.view',
            'sales.coupons.manage',
            'sales.credits.view',
            'sales.credits.manage',
            'finance.pre-invoices.view',
            'finance.pre-invoices.approve',
            'finance.coupons.view',
            'finance.coupons.manage',
            'finance.credits.view',
            'finance.credits.approve',
            'finance.payments.view',
            'finance.payments.pay',
            'finance.supply-orders.view',
            'finance.supply-orders.approve',
            'design.projects.view',
            'design.projects.manage',
            'production.warehouses.view',
            'production.warehouses.manage',
            'production.supply-orders.view',
            'production.supply-orders.manage',
            'production.slots.view',
            'production.slots.manage',
            'production.batches.view',
            'production.batches.manage',
        ],

        'specialist' => [
            'departments.view',
            'products.view',
            'products.create',
            'products.edit',
            'products.archive',
            'products.supplier-inquiry.manage',
            'bundles.view',
            'bundles.create',
            'bundles.edit',
            'bundles.archive',
            'bundles.tags.manage',
            'bundles.badges.manage',
            'bundles.pricing.manage',
            'categories.view',
            'brands.view',
            'tags.view',
            'badges.view',
            'suppliers.view',
            'suppliers.create',
            'suppliers.edit',
            'supplier-accounting.view',
            'supplier-accounting.manage',
            'inquiries.view',
            'inquiries.create',
            'inquiries.submit',
            'sale-pricing.view',
            'price-inquiries.view',
            'sale-pricing.edit',
            'price-inquiries.view',
            'price-inquiries.request',
            'price-inquiries.manage',
            'operations.view',
            'operations.create',
            'operations.edit',
            'operations.groups.manage',
            'unit-of-measures.view',
            'media.upload',
            'colors.view',
            'crm.settings.view',
            'crm.customers.view',
            'crm.customers.create',
            'crm.customers.edit',
            'marketing.input-sources.view',
            'marketing.input-sources.manage',
            'marketing.leads.view',
            'marketing.leads.create',
            'marketing.leads.edit',
            'marketing.leads.evaluate',
            'marketing.showroom.view',
            'marketing.showroom.manage',
            'sales.input-requests.view',
            'sales.input-requests.manage',
            'sales.meetings.view',
            'sales.meetings.manage',
            'sales.pre-invoices.manage',
            'sales.coupons.view',
            'sales.coupons.manage',
            'sales.credits.view',
            'sales.credits.manage',
            'finance.pre-invoices.view',
            'finance.pre-invoices.approve',
            'finance.coupons.view',
            'finance.coupons.manage',
            'finance.credits.view',
            'finance.credits.approve',
            'finance.payments.view',
            'finance.payments.pay',
            'finance.supply-orders.view',
            'finance.supply-orders.approve',
            'design.projects.view',
            'design.projects.manage',
            'production.warehouses.view',
            'production.warehouses.manage',
            'production.supply-orders.view',
            'production.supply-orders.manage',
            'production.slots.view',
            'production.slots.manage',
            'production.batches.view',
            'production.batches.manage',
        ],

        'viewer' => [
            'departments.view',
            'products.view',
            'bundles.view',
            'categories.view',
            'brands.view',
            'tags.view',
            'badges.view',
            'suppliers.view',
            'supplier-accounting.view',
            'approvals.view',
            'inquiries.view',
            'sale-pricing.view',
            'price-inquiries.view',
            'operations.view',
            'unit-of-measures.view',
            'colors.view',
            'crm.settings.view',
            'crm.customers.view',
            'marketing.input-sources.view',
            'marketing.leads.view',
            'marketing.showroom.view',
            'sales.input-requests.view',
            'sales.meetings.view',
            'sales.coupons.view',
            'finance.coupons.view',
            'sales.credits.view',
            'finance.credits.view',
            'finance.payments.view',
            'finance.supply-orders.view',
        ],
    ];

    public function run(): void
    {
        $this->createPermissions();
        $this->createRoles();
    }

    protected function createPermissions(): void
    {
        foreach (self::PERMISSIONS as $permission) {
            Permission::firstOrCreate([
                'name' => $permission,
                'guard_name' => 'admin-api',
            ]);
        }
        $this->command?->info('Standardized permissions created.');
    }

    protected function createRoles(): void
    {
        foreach (self::ROLES as $roleName => $permissions) {
            $role = Role::firstOrCreate([
                'name' => $roleName,
                'guard_name' => 'admin-api',
                'team_id' => null, // Global roles have null team_id
            ]);

            if ($permissions === '*') {
                $role->givePermissionTo(Permission::where('guard_name', 'admin-api')->get());
            } elseif (is_array($permissions)) {
                $role->givePermissionTo($permissions);
            }
        }
        $this->command?->info('Roles with permissions created.');
    }
}
