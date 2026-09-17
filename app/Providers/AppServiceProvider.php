<?php

namespace App\Providers;

use App\Models\Admin;
use App\Models\Brand;
use App\Models\Bundle;
use App\Models\BundleBadge;
use App\Models\BundleTag;
use App\Models\Category;
use App\Models\Department;
use App\Models\ExtraFee;
use App\Models\Inquiry;
use App\Models\Operation;
use App\Models\OperationGroup;
use App\Models\Product;
use App\Models\ProductBadge;
use App\Models\ProductTag;
use App\Models\Supplier;
use App\Models\UnitOfMeasure;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use App\Policies\BrandPolicy;
use App\Policies\BundleBadgePolicy;
use App\Policies\BundlePolicy;
use App\Policies\BundleTagPolicy;
use App\Policies\CategoryPolicy;
use App\Policies\DepartmentPolicy;
use App\Policies\ExtraFeePolicy;
use App\Policies\InquiryPolicy;
use App\Policies\OperationGroupPolicy;
use App\Policies\OperationPolicy;
use App\Policies\PermissionPolicy;
use App\Policies\ProductBadgePolicy;
use App\Policies\ProductPolicy;
use App\Policies\ProductTagPolicy;
use App\Policies\RolePolicy;
use App\Policies\SupplierPolicy;
use App\Policies\UnitOfMeasurePolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::before(function ($user, $ability) {
            if ($user instanceof Admin && $user->hasRole('super-admin')) {
                return true;
            }

            return null; // Fallthrough to standard permission checks
        });

        // Register policies
        Gate::policy(Product::class, ProductPolicy::class);
        Gate::policy(Bundle::class, BundlePolicy::class);
        Gate::policy(Supplier::class, SupplierPolicy::class);
        Gate::policy(Inquiry::class, InquiryPolicy::class);
        Gate::policy(Category::class, CategoryPolicy::class);
        Gate::policy(Brand::class, BrandPolicy::class);
        Gate::policy(ProductTag::class, ProductTagPolicy::class);
        Gate::policy(BundleTag::class, BundleTagPolicy::class);
        Gate::policy(ProductBadge::class, ProductBadgePolicy::class);
        Gate::policy(BundleBadge::class, BundleBadgePolicy::class);
        Gate::policy(Operation::class, OperationPolicy::class);
        Gate::policy(OperationGroup::class, OperationGroupPolicy::class);
        Gate::policy(ExtraFee::class, ExtraFeePolicy::class);
        Gate::policy(UnitOfMeasure::class, UnitOfMeasurePolicy::class);
        Gate::policy(Department::class, DepartmentPolicy::class);
        Gate::policy(Permission::class, PermissionPolicy::class);
        Gate::policy(Role::class, RolePolicy::class);
    }
}