<?php

namespace App\Providers;

use App\Events\ModelCreated;
use App\Events\ModelDeleted;
use App\Events\ModelUpdated;
use App\Events\PermissionChanged;
use App\Events\ProductCreated;
use App\Events\ProductDeleted;
use App\Events\ProductUpdated;
use App\Events\RoleAssigned;
use App\Events\SupplierGoodsDetached;
use App\Events\UserLoggedIn;
use App\Events\UserLoginFailed;
use App\Listeners\AuditListener;
use App\Models\Admin;
use App\Models\ApprovalRequest;
use App\Models\ApprovalRequestStep;
use App\Models\AppSetting;
use App\Models\Brand;
use App\Models\Bundle;
use App\Models\BundleBadge;
use App\Models\BundleTag;
use App\Models\Category;
use App\Models\Color;
use App\Models\Credit;
use App\Models\Customer;
use App\Models\Department;
use App\Models\DesignProject;
use App\Models\Inquiry;
use App\Models\Product;
use App\Models\RejectionReason;
use App\Models\Supplier;
use App\Models\SupplierDocument;
use App\Models\SupplierWorkArea;
use App\Models\UnitOfMeasure;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Observers\AuditObserver;
use App\Observers\ProductObserver;
use App\Policies\BrandPolicy;
use App\Policies\BundleBadgePolicy;
use App\Policies\BundlePolicy;
use App\Policies\BundleTagPolicy;
use App\Policies\CategoryPolicy;
use App\Policies\ColorPolicy;
use App\Policies\CreditPolicy;
use App\Policies\CustomerPolicy;
use App\Policies\DepartmentPolicy;
use App\Policies\DesignProjectPolicy;
use App\Policies\InquiryPolicy;
use App\Policies\PermissionPolicy;
use App\Policies\ProductPolicy;
use App\Policies\RejectionReasonPolicy;
use App\Policies\RolePolicy;
use App\Policies\SupplierPolicy;
use App\Policies\UnitOfMeasurePolicy;
use App\Policies\WarehousePolicy;
use App\Policies\WarehouseStockPolicy;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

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
        Gate::policy(BundleTag::class, BundleTagPolicy::class);
        Gate::policy(BundleBadge::class, BundleBadgePolicy::class);
        Gate::policy(UnitOfMeasure::class, UnitOfMeasurePolicy::class);
        Gate::policy(Warehouse::class, WarehousePolicy::class);
        Gate::policy(WarehouseStock::class, WarehouseStockPolicy::class);
        Gate::policy(Color::class, ColorPolicy::class);
        Gate::policy(Credit::class, CreditPolicy::class);
        Gate::policy(Customer::class, CustomerPolicy::class);
        Gate::policy(Department::class, DepartmentPolicy::class);
        Gate::policy(DesignProject::class, DesignProjectPolicy::class);
        Gate::policy(RejectionReason::class, RejectionReasonPolicy::class);
        Gate::policy(Permission::class, PermissionPolicy::class);
        Gate::policy(Role::class, RolePolicy::class);

        $this->registerAuditEventListeners();
        $this->registerAuditableObservers();
    }

    /**
     * Domain events -> listeners.
     *
     * The audit listener is registered explicitly for every auditable event
     * (its handle() is typed to the base AuditableEvent, which auto-discovery
     * cannot map to concrete events). The *NotifyListener classes are
     * auto-discovered via their handle() type hints and must NOT be
     * registered here or they would run twice.
     */
    protected function registerAuditEventListeners(): void
    {
        Event::listen(ModelCreated::class, AuditListener::class);
        Event::listen(ModelUpdated::class, AuditListener::class);
        Event::listen(ModelDeleted::class, AuditListener::class);
        Event::listen(ProductCreated::class, AuditListener::class);
        Event::listen(ProductUpdated::class, AuditListener::class);
        Event::listen(ProductDeleted::class, AuditListener::class);
        Event::listen(UserLoggedIn::class, AuditListener::class);
        Event::listen(UserLoginFailed::class, AuditListener::class);
        Event::listen(RoleAssigned::class, AuditListener::class);
        Event::listen(PermissionChanged::class, AuditListener::class);
        Event::listen(SupplierGoodsDetached::class, AuditListener::class);
    }

    /**
     * Observe every model using the HasAuditLog trait.
     */
    protected function registerAuditableObservers(): void
    {
        Product::observe(ProductObserver::class);
        Bundle::observe(AuditObserver::class);
        Supplier::observe(AuditObserver::class);
        Category::observe(AuditObserver::class);
        Brand::observe(AuditObserver::class);
        Color::observe(AuditObserver::class);
        Admin::observe(AuditObserver::class);
        User::observe(AuditObserver::class);
        Department::observe(AuditObserver::class);
        SupplierWorkArea::observe(AuditObserver::class);
        SupplierDocument::observe(AuditObserver::class);
        ApprovalRequest::observe(AuditObserver::class);
        ApprovalRequestStep::observe(AuditObserver::class);
        AppSetting::observe(AuditObserver::class);
        RejectionReason::observe(AuditObserver::class);
    }
}
