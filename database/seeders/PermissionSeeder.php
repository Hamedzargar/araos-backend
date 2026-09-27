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
        'products.tags.manage',
        'products.badges.manage',
        'products.supplier-inquiry.manage',

        // Bundles
        'bundles.view',
        'bundles.create',
        'bundles.edit',
        'bundles.delete',
        'bundles.archive',
        'bundles.recalculate',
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
        'inquiries.manual.create',

        // Operations
        'operations.view',
        'operations.create',
        'operations.edit',
        'operations.delete',
        'operations.groups.manage',
        'operations.pricing.bulk-update',

        // Extra Fees
        'extra-fees.view',
        'extra-fees.create',
        'extra-fees.edit',
        'extra-fees.delete',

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
            'products.tags.manage',
            'products.badges.manage',
            'products.supplier-inquiry.manage',
            'bundles.view',
            'bundles.create',
            'bundles.edit',
            'bundles.delete',
            'bundles.archive',
            'bundles.recalculate',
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
            'approvals.view',
            'approvals.reasons.manage',
            'inquiries.view',
            'inquiries.create',
            'inquiries.edit',
            'inquiries.delete',
            'inquiries.submit',
            'inquiries.cancel',
            'inquiries.manual.create',
            'operations.view',
            'operations.create',
            'operations.edit',
            'operations.delete',
            'operations.groups.manage',
            'operations.pricing.bulk-update',
            'extra-fees.view',
            'extra-fees.create',
            'extra-fees.edit',
            'extra-fees.delete',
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
        ],

        'specialist' => [
            'departments.view',
            'products.view',
            'products.create',
            'products.edit',
            'products.archive',
            'products.tags.manage',
            'products.badges.manage',
            'products.supplier-inquiry.manage',
            'bundles.view',
            'bundles.create',
            'bundles.edit',
            'bundles.archive',
            'bundles.recalculate',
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
            'inquiries.view',
            'inquiries.create',
            'inquiries.submit',
            'inquiries.manual.create',
            'operations.view',
            'operations.create',
            'operations.edit',
            'operations.groups.manage',
            'extra-fees.view',
            'extra-fees.create',
            'extra-fees.edit',
            'unit-of-measures.view',
            'media.upload',
            'colors.view',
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
            'approvals.view',
            'inquiries.view',
            'operations.view',
            'extra-fees.view',
            'unit-of-measures.view',
            'colors.view',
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
