<?php

use App\Http\Controllers\Admin\AdminController;
use App\Http\Controllers\Admin\AdminPermissionController;
use App\Http\Controllers\Admin\AppSettingController;
use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\BrandController;
use App\Http\Controllers\Admin\BundleBadgeController;
use App\Http\Controllers\Admin\BundleCategoryController;
use App\Http\Controllers\Admin\BundleController;
use App\Http\Controllers\Admin\BundleTagController;
use App\Http\Controllers\Admin\CategoryController;
use App\Http\Controllers\Admin\CityController;
use App\Http\Controllers\Admin\ColorController;
use App\Http\Controllers\Admin\CouponController;
use App\Http\Controllers\Admin\CrmDataRuleController;
use App\Http\Controllers\Admin\CrmLeadCartableController;
use App\Http\Controllers\Admin\CrmQualificationQuestionController;
use App\Http\Controllers\Admin\CrmSlaStageController;
use App\Http\Controllers\Admin\CustomerAssignmentController;
use App\Http\Controllers\Admin\CustomerController;
use App\Http\Controllers\Admin\CustomerCrmSpecialistController;
use App\Http\Controllers\Admin\CustomerLeadController;
use App\Http\Controllers\Admin\CustomerNoteController;
use App\Http\Controllers\Admin\CustomerRejectionReasonController;
use App\Http\Controllers\Admin\CustomerWalletController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\DataEntryRequestController;
use App\Http\Controllers\Admin\DeliveryController;
use App\Http\Controllers\Admin\DepartmentController;
use App\Http\Controllers\Admin\DesignProjectController;
use App\Http\Controllers\Admin\FinanceCouponBudgetController;
use App\Http\Controllers\Admin\FinanceCreditController;
use App\Http\Controllers\Admin\FinanceCustomerDebtController;
use App\Http\Controllers\Admin\FinancePaymentController;
use App\Http\Controllers\Admin\FinancePreInvoiceController;
use App\Http\Controllers\Admin\FinanceSupplyOrderPaymentRequestController;
use App\Http\Controllers\Admin\HappyCallController;
use App\Http\Controllers\Admin\InputRequestController;
use App\Http\Controllers\Admin\InputSourceController;
use App\Http\Controllers\Admin\InquiryController;
use App\Http\Controllers\Admin\LeadCategoryController;
use App\Http\Controllers\Admin\LeadController;
use App\Http\Controllers\Admin\LeadDiscrepancyController;
use App\Http\Controllers\Admin\LeadImportController;
use App\Http\Controllers\Admin\LeadItemController;
use App\Http\Controllers\Admin\LeadOptionController;
use App\Http\Controllers\Admin\LeadRejectionReasonController;
use App\Http\Controllers\Admin\MediaController;
use App\Http\Controllers\Admin\ModuleController;
use App\Http\Controllers\Admin\NotificationController;
use App\Http\Controllers\Admin\NotificationSettingController;
use App\Http\Controllers\Admin\OperationBundleController;
use App\Http\Controllers\Admin\OperationDecisionController;
use App\Http\Controllers\Admin\OrderQualificationController;
use App\Http\Controllers\Admin\PermissionController;
use App\Http\Controllers\Admin\PreInvoiceController;
use App\Http\Controllers\Admin\ProductController;
use App\Http\Controllers\Admin\ProductionBatchController;
use App\Http\Controllers\Admin\ProductionConfigController;
use App\Http\Controllers\Admin\ProductionFinalizedBatchController;
use App\Http\Controllers\Admin\ProductionMonitoringController;
use App\Http\Controllers\Admin\ProductionScrapRequestController;
use App\Http\Controllers\Admin\ProductionSlotController;
use App\Http\Controllers\Admin\ProductionStopController;
use App\Http\Controllers\Admin\RejectionReasonController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\RoleDashboardController;
use App\Http\Controllers\Admin\SaleCreditController;
use App\Http\Controllers\Admin\SalePriceInquiryController;
use App\Http\Controllers\Admin\SalePricingController;
use App\Http\Controllers\Admin\SalesMeetingController;
use App\Http\Controllers\Admin\ShowroomScheduleController;
use App\Http\Controllers\Admin\ShowroomSlotController;
use App\Http\Controllers\Admin\StateController;
use App\Http\Controllers\Admin\SupplierAccountingController;
use App\Http\Controllers\Admin\SupplierBankAccountController;
use App\Http\Controllers\Admin\SupplierCategoryController;
use App\Http\Controllers\Admin\SupplierController;
use App\Http\Controllers\Admin\SupplierImportController;
use App\Http\Controllers\Admin\SupplierPhoneController;
use App\Http\Controllers\Admin\SupplierWorkAreaController;
use App\Http\Controllers\Admin\SupplyOrderController;
use App\Http\Controllers\Admin\SupplyPriceInquiryController;
use App\Http\Controllers\Admin\UnitOfMeasureController;
use App\Http\Controllers\Admin\WarehouseController;
use App\Http\Controllers\Admin\WarehouseStockController;
use App\Http\Controllers\Admin\WarehouseUserController;
use App\Http\Controllers\AdminAuthController;
use App\Http\Middleware\EnsureAdminActive;
use Illuminate\Support\Facades\Route;

Route::prefix('admin/auth')->group(function () {
    Route::post('/login', [AdminAuthController::class, 'login']);

    // Protect using Sanctum auth bound to the 'admins' provider
    Route::middleware('auth:admin-api')->group(function () {
        Route::get('/me', [AdminAuthController::class, 'me'])
            ->middleware(EnsureAdminActive::class);
        Route::get('/permissions', [AdminAuthController::class, 'permissions'])
            ->middleware(EnsureAdminActive::class);
        Route::post('/logout', [AdminAuthController::class, 'logout']);
    });
});

// Local-only user switcher (impersonation). Returns 404 unless
// IMPERSONATION_ENABLED=true; never enable on shared/server environments.
Route::prefix('admin/auth')
    ->middleware('impersonation')
    ->group(function () {
        Route::get('/switchable-users', [AdminAuthController::class, 'switchableUsers']);
        Route::post('/switch', [AdminAuthController::class, 'switch']);
    });

// =====================================================================
// Admin Catalog API (Dashboard only — no public part yet)
// All routes are protected by the 'admin-api' Sanctum guard.
// =====================================================================
Route::prefix('admin')->middleware(['auth:admin-api', EnsureAdminActive::class])->group(function () {

    // Reference data - Global permissions (no department context needed)
    Route::get('product-categories', [CategoryController::class, 'index']);
    Route::post('product-categories', [CategoryController::class, 'store'])
        ->middleware('can:products.settings.manage');
    Route::get('product-categories/{category}', [CategoryController::class, 'show'])
        ->middleware('dept.permission:products.settings.view|products.manage|products.manage.own');
    Route::put('product-categories/{category}', [CategoryController::class, 'update'])
        ->middleware('can:products.settings.manage');
    Route::delete('product-categories/{category}', [CategoryController::class, 'destroy'])
        ->middleware('can:products.settings.manage');

    Route::get('bundle-categories', [BundleCategoryController::class, 'index'])
        ->middleware('dept.permission:bundles.settings.view|bundles.manage|bundles.manage.own');
    Route::post('bundle-categories', [BundleCategoryController::class, 'store'])
        ->middleware('can:bundles.settings.manage');
    Route::get('bundle-categories/{category}', [BundleCategoryController::class, 'show'])
        ->middleware('dept.permission:bundles.settings.view|bundles.manage|bundles.manage.own');
    Route::put('bundle-categories/{category}', [BundleCategoryController::class, 'update'])
        ->middleware('can:bundles.settings.manage');
    Route::delete('bundle-categories/{category}', [BundleCategoryController::class, 'destroy'])
        ->middleware('can:bundles.settings.manage');

    Route::get('product-brands', [BrandController::class, 'index'])
        ->middleware('dept.permission:products.settings.view|products.manage|products.manage.own');
    Route::post('product-brands', [BrandController::class, 'store'])
        ->middleware('can:products.settings.manage');
    Route::get('product-brands/{brand}', [BrandController::class, 'show'])
        ->middleware('dept.permission:products.settings.view|products.manage|products.manage.own');
    Route::put('product-brands/{brand}', [BrandController::class, 'update'])
        ->middleware('can:products.settings.manage');
    Route::delete('product-brands/{brand}', [BrandController::class, 'destroy'])
        ->middleware('can:products.settings.manage');

    // Bundle Tags - Global lookup
    Route::get('bundle-tags', [BundleTagController::class, 'index'])
        ->middleware('dept.permission:bundles.settings.view|bundles.manage|bundles.manage.own');
    Route::post('bundle-tags', [BundleTagController::class, 'store'])
        ->middleware('can:bundles.settings.manage');
    Route::get('bundle-tags/{tag}', [BundleTagController::class, 'show'])
        ->middleware('dept.permission:bundles.settings.view|bundles.manage|bundles.manage.own');
    Route::put('bundle-tags/{tag}', [BundleTagController::class, 'update'])
        ->middleware('can:bundles.settings.manage');
    Route::delete('bundle-tags/{tag}', [BundleTagController::class, 'destroy'])
        ->middleware('can:bundles.settings.manage');

    // Bundle Badges - Global lookup
    Route::get('bundle-badges', [BundleBadgeController::class, 'index'])
        ->middleware('dept.permission:bundles.settings.view|bundles.manage|bundles.manage.own');
    Route::post('bundle-badges', [BundleBadgeController::class, 'store'])
        ->middleware('can:bundles.settings.manage');
    Route::get('bundle-badges/{badge}', [BundleBadgeController::class, 'show'])
        ->middleware('dept.permission:bundles.settings.view|bundles.manage|bundles.manage.own');
    Route::put('bundle-badges/{badge}', [BundleBadgeController::class, 'update'])
        ->middleware('can:bundles.settings.manage');
    Route::delete('bundle-badges/{badge}', [BundleBadgeController::class, 'destroy'])
        ->middleware('can:bundles.settings.manage');

    Route::get('unit-of-measures', [UnitOfMeasureController::class, 'index'])
        ->middleware('dept.permission:products.settings.view|products.manage|products.manage.own');
    Route::post('unit-of-measures', [UnitOfMeasureController::class, 'store'])
        ->middleware('can:products.settings.manage');
    Route::get('unit-of-measures/{uom}', [UnitOfMeasureController::class, 'show'])
        ->middleware('dept.permission:products.settings.view|products.manage|products.manage.own');
    Route::put('unit-of-measures/{uom}', [UnitOfMeasureController::class, 'update'])
        ->middleware('can:products.settings.manage');
    Route::delete('unit-of-measures/{uom}', [UnitOfMeasureController::class, 'destroy'])
        ->middleware('can:products.settings.manage');

    // Suppliers - Department-scoped
    // Taxonomies must be registered before {supplier} routes.
    Route::get('suppliers/work-areas', [SupplierWorkAreaController::class, 'index']);
    Route::post('suppliers/work-areas', [SupplierWorkAreaController::class, 'store'])
        ->middleware('dept.permission:supply.settings.manage');
    Route::put('suppliers/work-areas/{workArea}', [SupplierWorkAreaController::class, 'update'])
        ->middleware('dept.permission:supply.settings.manage');
    Route::delete('suppliers/work-areas/{workArea}', [SupplierWorkAreaController::class, 'destroy'])
        ->middleware('dept.permission:supply.settings.manage');

    Route::get('suppliers/categories', [SupplierCategoryController::class, 'index']);
    Route::post('suppliers/categories', [SupplierCategoryController::class, 'store'])
        ->middleware('dept.permission:supply.settings.manage');
    Route::put('suppliers/categories/{category}', [SupplierCategoryController::class, 'update'])
        ->middleware('dept.permission:supply.settings.manage');
    Route::delete('suppliers/categories/{category}', [SupplierCategoryController::class, 'destroy'])
        ->middleware('dept.permission:supply.settings.manage');

    // Supplier bulk import (must be registered before {supplier} routes)
    Route::get('suppliers/import/template', [SupplierImportController::class, 'template'])
        ->middleware('dept.permission:suppliers.create|supply.manager|supply.printed-manager|supply.officer|supply.printed-officer');
    Route::post('suppliers/import', [SupplierImportController::class, 'import'])
        ->middleware('dept.permission:suppliers.create|supply.manager|supply.printed-manager|supply.officer|supply.printed-officer');

    // sady: آمار وضعیت تأمین‌کنندگان باید قبل از apiResource ثبت شود
    Route::get('suppliers/stats', [SupplierController::class, 'stats'])
        ->middleware('dept.permission:suppliers.view|suppliers.create|suppliers.edit|suppliers.delete|supply.manager|supply.printed-manager|supply.officer|supply.printed-officer|approvals.view');

    Route::apiResource('suppliers', SupplierController::class)
        ->middleware('dept.permission:suppliers.view|suppliers.create|suppliers.edit|suppliers.delete|supply.manager|supply.printed-manager|supply.officer|supply.printed-officer|approvals.view'); // index, show
    Route::post('suppliers', [SupplierController::class, 'store'])
        ->middleware('dept.permission:suppliers.create|supply.manager|supply.printed-manager|supply.officer|supply.printed-officer');
    Route::put('suppliers/{supplier}', [SupplierController::class, 'update'])
        ->middleware('dept.permission:suppliers.edit|supply.manager|supply.printed-manager|supply.officer|supply.printed-officer');
    Route::delete('suppliers/{supplier}', [SupplierController::class, 'destroy'])
        ->middleware('dept.permission:suppliers.delete|supply.manager|supply.printed-manager');
    Route::post('suppliers/{supplier}/approve', [SupplierController::class, 'approve'])
        ->middleware('dept.permission:approvals.view|supply.manager|supply.printed-manager');
    Route::post('suppliers/{supplier}/reject', [SupplierController::class, 'reject'])
        ->middleware('dept.permission:approvals.view|supply.manager|supply.printed-manager');

    // Supplier phones
    Route::get('suppliers/{supplier}/phones', [SupplierPhoneController::class, 'index']);
    Route::post('suppliers/{supplier}/phones', [SupplierPhoneController::class, 'store'])
        ->middleware('dept.permission:suppliers.edit|supply.manager|supply.printed-manager|supply.officer|supply.printed-officer');
    Route::put('suppliers/{supplier}/phones/{phone}', [SupplierPhoneController::class, 'update'])
        ->middleware('dept.permission:suppliers.edit|supply.manager|supply.printed-manager|supply.officer|supply.printed-officer');
    Route::delete('suppliers/{supplier}/phones/{phone}', [SupplierPhoneController::class, 'destroy'])
        ->middleware('dept.permission:suppliers.edit|supply.manager|supply.printed-manager');

    // Supplier bank accounts
    Route::get('suppliers/{supplier}/bank-accounts', [SupplierBankAccountController::class, 'index']);
    Route::post('suppliers/{supplier}/bank-accounts', [SupplierBankAccountController::class, 'store'])
        ->middleware('dept.permission:suppliers.edit|supply.manager|supply.printed-manager|supply.officer|supply.printed-officer');
    Route::put('suppliers/{supplier}/bank-accounts/{account}', [SupplierBankAccountController::class, 'update'])
        ->middleware('dept.permission:suppliers.edit|supply.manager|supply.printed-manager|supply.officer|supply.printed-officer');
    Route::delete('suppliers/{supplier}/bank-accounts/{account}', [SupplierBankAccountController::class, 'destroy'])
        ->middleware('dept.permission:suppliers.edit|supply.manager|supply.printed-manager');

    // Supplier connected goods
    Route::get('suppliers/{supplier}/goods', [SupplierController::class, 'indexGoods']);
    Route::post('suppliers/{supplier}/goods', [SupplierController::class, 'attachGoods'])
        ->middleware('dept.permission:suppliers.edit|supply.manager|supply.printed-manager|supply.officer|supply.printed-officer');
    Route::delete('suppliers/{supplier}/goods/{product}', [SupplierController::class, 'detachGood'])
        ->middleware('dept.permission:suppliers.edit|supply.manager|supply.printed-manager');

    // Full quote history of one connected product for this supplier.
    Route::get('suppliers/{supplier}/products/{product}', [SupplierController::class, 'productQuoteHistory']);

    // App settings (DB-backed, overlaid onto config at boot)
    Route::prefix('settings')->group(function () {
        Route::get('/', [AppSettingController::class, 'index'])
            ->middleware('dept.permission:settings.view');
        Route::get('{group}', [AppSettingController::class, 'show'])
            ->middleware('dept.permission:settings.view');
        Route::put('{group}', [AppSettingController::class, 'updateGroup'])
            ->middleware('dept.permission:settings.manage');
        Route::put('{group}/{key}', [AppSettingController::class, 'updateKey'])
            ->middleware('dept.permission:settings.manage');
        Route::post('{group}/reset', [AppSettingController::class, 'reset'])
            ->middleware('dept.permission:settings.manage');
    });

    // Media (general upload — returns media id for later attachment)
    Route::post('media/upload', [MediaController::class, 'upload']);
    Route::delete('media/{media}', [MediaController::class, 'destroy'])
        ->middleware('can:media.delete');

    // Colors - Global, non-hierarchical lookup
    Route::get('colors', [ColorController::class, 'index'])
        ->middleware('dept.permission:products.settings.view|products.manage|products.manage.own');
    Route::post('colors', [ColorController::class, 'store'])
        ->middleware('can:products.settings.manage');
    Route::get('colors/{color}', [ColorController::class, 'show'])
        ->middleware('dept.permission:products.settings.view|products.manage|products.manage.own');
    Route::put('colors/{color}', [ColorController::class, 'update'])
        ->middleware('can:products.settings.manage');
    Route::delete('colors/{color}', [ColorController::class, 'destroy'])
        ->middleware('can:products.settings.manage');

    // Admins - Global (super-admin only typically)
    Route::get('admins', [AdminController::class, 'index'])
        ->middleware('dept.permission:admins.view|supply.manager|supply.printed-manager|supply.officer|supply.printed-officer|design-projects.manage|design-projects.manage.own|warehouses.manage|warehouses.manage.own|marketing.leads.prospector|marketing.leads.prospector-head|marketing.leads.prospector-manager|sales.leads.negotiate|sales.leads.super-negotiator');
    Route::get('admins/picker', [AdminController::class, 'picker']);
    Route::get('admins/{admin}', [AdminController::class, 'show'])
        ->middleware('can:admins.view');
    Route::post('admins', [AdminController::class, 'store'])
        ->middleware('can:admins.create');
    Route::put('admins/{admin}', [AdminController::class, 'update'])
        ->middleware('can:admins.edit');
    Route::delete('admins/{admin}', [AdminController::class, 'destroy'])
        ->middleware('can:admins.delete');
    Route::post('admins/{admin}/toggle-active', [AdminController::class, 'toggleActive'])
        ->middleware('can:admins.edit');

    // Admin permission editor (custom/direct permissions only - role permissions are inherited)
    Route::get('admins/{admin}/permissions', [AdminPermissionController::class, 'show'])
        ->middleware('can:admins.roles.assign');
    Route::put('admins/{admin}/permissions', [AdminPermissionController::class, 'update'])
        ->middleware('can:admins.roles.assign');
    Route::post('admins/{admin}/permissions/sync', [AdminPermissionController::class, 'sync'])
        ->middleware('can:admins.roles.assign');

    // Permissions & Roles - Global (super-admin only)
    Route::get('modules', [ModuleController::class, 'index'])
        ->middleware('dept.permission:admins.roles.view|admins.roles.assign');
    Route::get('permissions', [PermissionController::class, 'index'])
        ->middleware('dept.permission:admins.roles.view|admins.roles.assign');
    Route::get('roles', [RoleController::class, 'index'])
        ->middleware('dept.permission:admins.roles.view|admins.roles.assign');
    Route::get('roles/{role}', [RoleController::class, 'show'])
        ->middleware('dept.permission:admins.roles.view|admins.roles.assign');
    Route::post('roles', [RoleController::class, 'store'])
        ->middleware('can:admins.roles.assign');
    Route::put('roles/{role}', [RoleController::class, 'update'])
        ->middleware('can:admins.roles.assign');
    Route::delete('roles/{role}', [RoleController::class, 'destroy'])
        ->middleware('can:admins.roles.assign');

    // Dashboard: viewer layout, widget catalog, per-role layouts
    Route::get('dashboard', [DashboardController::class, 'show']);
    Route::get('widgets/dashboard', [DashboardController::class, 'catalog']);
    Route::get('roles/{role}/dashboard', [RoleDashboardController::class, 'show'])
        ->middleware('dept.permission:admins.roles.view|admins.roles.assign');
    Route::put('roles/{role}/dashboard', [RoleDashboardController::class, 'update'])
        ->middleware('can:admins.roles.assign');
    Route::delete('roles/{role}/dashboard', [RoleDashboardController::class, 'destroy'])
        ->middleware('can:admins.roles.assign');

    // Departments - Global (super-admin only typically)
    Route::apiResource('departments', DepartmentController::class)
        ->middleware('can:departments.view');
    Route::post('departments', [DepartmentController::class, 'store'])
        ->middleware('can:departments.manage');
    Route::put('departments/{department}', [DepartmentController::class, 'update'])
        ->middleware('can:departments.manage');
    Route::delete('departments/{department}', [DepartmentController::class, 'destroy'])
        ->middleware('can:departments.manage');

    // Products - Department-scoped
    Route::prefix('products')->group(function () {
        Route::get('/', [ProductController::class, 'index']);
        Route::post('/', [ProductController::class, 'store'])
            ->middleware('dept.permission:products.manage|products.manage.own');
        // sady: گزینه‌های انبار پیش‌فرض کالا برای کاربران دارای دسترسی مدیریت کالا
        Route::get('warehouse-options', [ProductController::class, 'warehouseOptions'])
            ->middleware('dept.permission:products.manage|products.manage.own');
        Route::get('{product}', [ProductController::class, 'show']);
        Route::get('{product}/systematic-suppliers', [ProductController::class, 'systematicSuppliers']);
        Route::put('{product}', [ProductController::class, 'update'])
            ->middleware('dept.permission:products.manage|products.manage.own');
        Route::delete('{product}', [ProductController::class, 'destroy'])
            ->middleware('dept.permission:products.manage|products.manage.own');
        Route::post('{product}/archive', [ProductController::class, 'archive'])
            ->middleware('dept.permission:products.manage|products.manage.own');
        Route::post('{product}/unarchive', [ProductController::class, 'unarchive'])
            ->middleware('dept.permission:products.manage|products.manage.own');
        Route::get('{product}/bundle-usage', [ProductController::class, 'bundleUsage'])
            ->middleware('dept.permission:products.manage|products.manage.own');
        Route::put('{product}/owner', [ProductController::class, 'changeOwner'])
            ->middleware('dept.permission:products.manage|products.manage.own');
        Route::post('{product}/supplier-inquiry-preference', [ProductController::class, 'updateSupplierInquiryPreference'])
            ->middleware('dept.permission:supply.manager|supply.printed-manager');
    });

    // Bundles - Department-scoped
    Route::prefix('bundles')->group(function () {
        Route::get('/', [BundleController::class, 'index']);
        Route::post('/', [BundleController::class, 'store'])
            ->middleware('dept.permission:bundles.manage|bundles.manage.own');
        // Variations-only options for the bundle product select field
        Route::get('product-options', [BundleController::class, 'productOptions']);
        // sady: دسته‌بندی/تگ/نشان‌های موجود روی محصولات برای فیلتر فروشگاه
        Route::get('shop-filters', [BundleController::class, 'shopFilters']);
        Route::get('{bundle}', [BundleController::class, 'show']);
        Route::put('{bundle}', [BundleController::class, 'update'])
            ->middleware('dept.permission:bundles.manage|bundles.manage.own');
        Route::delete('{bundle}', [BundleController::class, 'destroy'])
            ->middleware('dept.permission:bundles.manage|bundles.manage.own');
        Route::post('{bundle}/archive', [BundleController::class, 'archive'])
            ->middleware('dept.permission:bundles.manage|bundles.manage.own');
        Route::post('{bundle}/unarchive', [BundleController::class, 'unarchive'])
            ->middleware('dept.permission:bundles.manage|bundles.manage.own');
        Route::put('{bundle}/owner', [BundleController::class, 'changeOwner'])
            ->middleware('dept.permission:bundles.manage|bundles.manage.own');

    });

    // Operation / completion — bundle assembly time & extra fees
    Route::prefix('operation/bundles')->group(function () {
        Route::get('/', [OperationBundleController::class, 'index'])
            ->middleware('dept.permission:operation-bundles.view');
        // sady: آمار وضعیت‌ها برای کارت‌های صفحه عملیات محصولات (قبل از {bundle})
        Route::get('stats', [OperationBundleController::class, 'stats'])
            ->middleware('dept.permission:operation-bundles.view');
        Route::get('{bundle}', [OperationBundleController::class, 'show'])
            ->middleware('dept.permission:operation-bundles.view');
        Route::put('{bundle}', [OperationBundleController::class, 'update'])
            ->middleware('dept.permission:operation-bundles.manage');
    });

    // Inquiries - Department-scoped
    Route::prefix('inquiries')->group(function () {
        Route::get('/', [InquiryController::class, 'index']);
        // sady: آمار وضعیت‌ها باید قبل از {inquiry} ثبت شود
        Route::get('stats', [InquiryController::class, 'stats']);
        Route::get('{inquiry}', [InquiryController::class, 'show']);
        Route::post('{inquiry}/suppliers', [InquiryController::class, 'assignSuppliers'])
            ->middleware('dept.permission:supply.manager|supply.printed-manager');
        Route::put('{inquiry}/suppliers/{supplier}/pricing', [InquiryController::class, 'savePricing'])
            ->middleware('dept.permission:supply.officer|supply.printed-officer');
        Route::post('{inquiry}/finalize-pricing', [InquiryController::class, 'finalizePricing'])
            ->middleware('dept.permission:supply.officer|supply.printed-officer');
        Route::post('{inquiry}/approve', [InquiryController::class, 'approve'])
            ->middleware('dept.permission:supply.manager|supply.printed-manager');
        Route::post('{inquiry}/reject-all', [InquiryController::class, 'rejectAll'])
            ->middleware('dept.permission:supply.manager|supply.printed-manager');
        Route::post('{inquiry}/cancel', [InquiryController::class, 'cancel'])
            ->middleware('dept.permission:supply.manager|supply.printed-manager');
    });

    // Sale price inquiries (manual, 24h, inform-only)
    Route::prefix('sales')->group(function () {
        Route::get('products', [SalePriceInquiryController::class, 'products']);
        Route::get('bundles', [SalePriceInquiryController::class, 'bundles']);
        Route::get('price-inquiries', [SalePriceInquiryController::class, 'index'])
            ->middleware('dept.permission:sales.price-inquiries.view');
        Route::get('products/{product}/price-history', [SalePriceInquiryController::class, 'priceHistory'])
            ->whereNumber('product')
            ->middleware('dept.permission:sales.price-inquiries.view');
        Route::get('products/{product}', [SalePriceInquiryController::class, 'product'])
            ->whereNumber('product')
            ->middleware('dept.permission:sales.price-inquiries.view');
        Route::post('price-inquiries', [SalePriceInquiryController::class, 'storeRequest'])
            ->middleware('dept.permission:sales.price-inquiries.manage');
        Route::get('price-inquiries/{priceInquiryRequest}', [SalePriceInquiryController::class, 'showRequest'])
            ->whereNumber('priceInquiryRequest')
            ->middleware('dept.permission:sales.price-inquiries.view|price-inquiries.view|supply.manager|supply.printed-manager|supply.officer|supply.printed-officer');
    });

    // Supply price inquiry queue
    Route::prefix('supply/price-inquiries')->group(function () {
        Route::get('/', [SupplyPriceInquiryController::class, 'index'])
            ->middleware('dept.permission:price-inquiries.view|supply.manager|supply.printed-manager|supply.officer|supply.printed-officer');
        Route::post('{priceInquiryRequest}/suppliers', [SupplyPriceInquiryController::class, 'attachSupplier'])
            ->whereNumber('priceInquiryRequest')
            ->middleware('dept.permission:price-inquiries.manage|supply.manager|supply.printed-manager');
        Route::delete('{priceInquiryRequest}/suppliers/{supplier}', [SupplyPriceInquiryController::class, 'detachSupplier'])
            ->whereNumber('priceInquiryRequest')
            ->whereNumber('supplier')
            ->middleware('dept.permission:price-inquiries.manage|supply.manager|supply.printed-manager');
        Route::put('{priceInquiryRequest}/suppliers/{supplier}', [SupplyPriceInquiryController::class, 'saveQuote'])
            ->whereNumber('priceInquiryRequest')
            ->whereNumber('supplier')
            ->middleware('dept.permission:price-inquiries.manage|supply.officer|supply.printed-officer');
    });

    // Supplier lookup for inquiry assignment
    Route::get('supplier-bank', [InquiryController::class, 'supplierBank'])
        ->middleware('dept.permission:supply.manager|supply.printed-manager');
    // Sale-side pricing (قیمت‌گذاری از سمت فروش)
    Route::prefix('sale-pricing')->group(function () {
        // sady: آمار وضعیت‌ها برای کارت‌های صفحه قیمت‌گذاری فروش
        Route::get('stats', [SalePricingController::class, 'stats'])
            ->middleware('dept.permission:sale-pricing.view');
        Route::get('products', [SalePricingController::class, 'products'])
            ->middleware('dept.permission:sale-pricing.view');
        Route::get('bundles', [SalePricingController::class, 'bundles'])
            ->middleware('dept.permission:sale-pricing.view');
        Route::get('bundles/{bundle}', [SalePricingController::class, 'showBundle'])
            ->middleware('dept.permission:sale-pricing.view');
        Route::post('bundles/{bundle}/simulate', [SalePricingController::class, 'simulate'])
            ->middleware('dept.permission:sale-pricing.view');
    });

    Route::post('inquiries/{inquiry}/sale-price/preview', [SalePricingController::class, 'preview'])
        ->middleware('dept.permission:sale-pricing.view');
    Route::put('inquiries/{inquiry}/sale-price', [SalePricingController::class, 'save'])
        ->middleware('dept.permission:sale-pricing.manage');

    // Audit logs - read-only (append-only history)
    Route::prefix('audit-logs')->middleware('dept.permission:audit-logs.view')->group(function () {
        Route::get('/', [AuditLogController::class, 'index']);
        Route::get('export', [AuditLogController::class, 'export']);
        Route::get('{auditLog}', [AuditLogController::class, 'show']);
    });

    // Rejection reasons - lookup list for approval steps (admin-managed)
    Route::prefix('rejection-reasons')->group(function () {
        Route::get('/', [RejectionReasonController::class, 'index']);
        Route::post('/', [RejectionReasonController::class, 'store'])
            ->middleware('dept.permission:approvals.reasons.manage');
        Route::put('{rejectionReason}', [RejectionReasonController::class, 'update'])
            ->middleware('dept.permission:approvals.reasons.manage');
        Route::delete('{rejectionReason}', [RejectionReasonController::class, 'destroy'])
            ->middleware('dept.permission:approvals.reasons.manage');
    });

    // Admin notifications - own admin only
    Route::prefix('notifications')->group(function () {
        Route::get('/', [NotificationController::class, 'index']);
        Route::get('/unread-count', [NotificationController::class, 'unreadCount']);
        Route::post('/read-all', [NotificationController::class, 'readAll']);
        Route::post('{notification}/seen', [NotificationController::class, 'markSeen'])
            ->whereUuid('notification');
        Route::post('{notification}/read', [NotificationController::class, 'markRead'])
            ->whereUuid('notification');
        Route::delete('{notification}', [NotificationController::class, 'destroy'])
            ->whereUuid('notification');
    });

    // Notification settings - per-type on/off and audience (roles or all users)
    Route::prefix('notification-settings')->group(function () {
        Route::get('/', [NotificationSettingController::class, 'index'])
            ->middleware('dept.permission:notifications.view');
        Route::put('{key}', [NotificationSettingController::class, 'update'])
            ->middleware('dept.permission:notifications.manage');
    });

    // =====================================================================
    // CRM settings
    // =====================================================================

    Route::prefix('crm/settings')->group(function () {
        Route::get('sla-stages', [CrmSlaStageController::class, 'index'])
            ->middleware('dept.permission:crm.settings.view');
        Route::put('sla-stages/{slaStage}', [CrmSlaStageController::class, 'update'])
            ->middleware('dept.permission:crm.settings.manage');

        Route::get('data-rules', [CrmDataRuleController::class, 'index'])
            ->middleware('dept.permission:crm.settings.view');
        Route::put('data-rules/{dataRule}', [CrmDataRuleController::class, 'update'])
            ->middleware('dept.permission:crm.settings.manage');

        Route::get('qualification-questions', [CrmQualificationQuestionController::class, 'index'])
            ->middleware('dept.permission:crm.settings.view');
        Route::post('qualification-questions', [CrmQualificationQuestionController::class, 'store'])
            ->middleware('dept.permission:crm.settings.manage');
        Route::put('qualification-questions/{qualificationQuestion}', [CrmQualificationQuestionController::class, 'update'])
            ->middleware('dept.permission:crm.settings.manage');
        Route::delete('qualification-questions/{qualificationQuestion}', [CrmQualificationQuestionController::class, 'destroy'])
            ->middleware('dept.permission:crm.settings.manage');
    });

    // States & cities (reference)
    Route::get('states', [StateController::class, 'index']);
    Route::get('cities', [CityController::class, 'index']);

    // Customers
    Route::get('customer-rejection-reasons', [CustomerRejectionReasonController::class, 'index']);

    Route::prefix('customers')->group(function () {
        Route::get('/', [CustomerController::class, 'index']);
        Route::get('{customer}', [CustomerController::class, 'show']);
        Route::get('{customer}/profile', [CustomerController::class, 'profile']);
        Route::get('{customer}/purchases', [CustomerController::class, 'purchases']);
        Route::get('{customer}/purchases/export', [CustomerController::class, 'exportPurchases']);
        Route::get('{customer}/leads', [CustomerController::class, 'leads']);
        Route::get('{customer}/units-with-negotiator', [CustomerLeadController::class, 'unitsWithNegotiator'])
            ->middleware('dept.permission:crm.leads.view|crm.leads.manage|crm.customers.manage|crm.customers.request-lead');
        Route::get('{customer}/crm-specialists', [CustomerCrmSpecialistController::class, 'index']);
        Route::put('{customer}/crm-specialists', [CustomerCrmSpecialistController::class, 'update'])
            ->middleware('dept.permission:crm.customers.manage');
        Route::post('{customer}/leads', [CustomerLeadController::class, 'store'])
            ->middleware('dept.permission:crm.customers.manage|crm.customers.request-lead');
        Route::get('{customer}/scores', [CustomerController::class, 'scores']);
        Route::get('{customer}/notes', [CustomerNoteController::class, 'index']);
        Route::post('{customer}/notes', [CustomerNoteController::class, 'store'])
            ->middleware('dept.permission:crm.customers.manage');
        // sady: ویرایش/حذف یادداشت مشتری غیرفعال شد
        Route::post('/', [CustomerController::class, 'store'])
            ->middleware('dept.permission:crm.customers.manage');
        Route::put('{customer}', [CustomerController::class, 'update'])
            ->middleware('dept.permission:crm.customers.manage|crm.leads.manage');
        Route::delete('{customer}', [CustomerController::class, 'destroy'])
            ->middleware('dept.permission:crm.customers.manage');
        Route::post('{customer}/activate', [CustomerController::class, 'activate'])
            ->middleware('dept.permission:crm.customers.manage');
        Route::post('{customer}/deactivate', [CustomerController::class, 'deactivate'])
            ->middleware('dept.permission:crm.customers.manage');
        Route::get('{customer}/assignments', [CustomerAssignmentController::class, 'index']);
        Route::get('{customer}/wallet', [CustomerWalletController::class, 'show']);
        Route::get('{customer}/wallet/transactions', [CustomerWalletController::class, 'transactions']);
    });

    // CRM — lead cartable
    Route::prefix('crm')->group(function () {
        Route::get('leads/stats', [CrmLeadCartableController::class, 'stats'])
            ->middleware('dept.permission:crm.leads.cartable.view|crm.leads.cartable.manage|crm.leads.cartable.manage.own');
        Route::get('leads/my', [CrmLeadCartableController::class, 'index'])
            ->middleware('dept.permission:crm.leads.cartable.view|crm.leads.cartable.manage|crm.leads.cartable.manage.own');
    });

    // CRM — happy calls (post-delivery evaluation lists)
    Route::prefix('happy-calls')->group(function () {
        Route::get('manager', [HappyCallController::class, 'managerIndex'])
            ->middleware('dept.permission:crm.happy-calls.manage');
        Route::post('{happyCall}/assign', [HappyCallController::class, 'assign'])
            ->middleware('dept.permission:crm.happy-calls.manage');
    });

    // =====================================================================
    // Marketing - input sources
    // =====================================================================

    Route::prefix('input-sources')->group(function () {
        Route::get('/', [InputSourceController::class, 'index']);
        Route::post('/', [InputSourceController::class, 'store'])
            ->middleware('dept.permission:marketing.settings.manage');
        Route::get('{inputSource}', [InputSourceController::class, 'show']);
        Route::put('{inputSource}', [InputSourceController::class, 'update'])
            ->middleware('dept.permission:marketing.settings.manage');
        Route::delete('{inputSource}', [InputSourceController::class, 'destroy'])
            ->middleware('dept.permission:marketing.settings.manage');
    });

    // =====================================================================
    // Marketing - leads & showroom
    // =====================================================================

    Route::get('lead-rejection-reasons', [LeadRejectionReasonController::class, 'index'])
        ->middleware('dept.permission:marketing.leads.view|marketing.leads.manage|marketing.leads.pools.view|marketing.leads.prospector|marketing.leads.prospector-head|marketing.leads.prospector-manager|marketing.input-requests.view|sales.leads.negotiate|sales.leads.super-negotiator');

    Route::prefix('leads')->group(function () {
        Route::get('/', [LeadController::class, 'index']);
        Route::get('stats', [LeadController::class, 'stats'])
            ->middleware('dept.permission:marketing.leads.view|marketing.leads.manage|marketing.leads.pools.view|marketing.leads.prospector|marketing.leads.prospector-head|marketing.leads.prospector-manager|sales.leads.super-negotiator|crm.leads.cartable.view|crm.leads.cartable.manage|crm.leads.cartable.manage.own');
        Route::get('trend', [LeadController::class, 'trend'])
            ->middleware('dept.permission:marketing.leads.view|marketing.leads.manage|marketing.leads.pools.view|marketing.leads.prospector|marketing.leads.prospector-head|marketing.leads.prospector-manager|sales.leads.super-negotiator|crm.leads.cartable.view|crm.leads.cartable.manage|crm.leads.cartable.manage.own');
        Route::get('pool-stats', [LeadController::class, 'poolStats'])
            ->middleware('dept.permission:marketing.leads.pools.view|marketing.leads.view|marketing.leads.manage|sales.leads.super-negotiator');
        Route::get('my', [LeadController::class, 'myLeads'])
            ->middleware('dept.permission:marketing.leads.view|marketing.leads.manage|marketing.leads.prospector|marketing.leads.prospector-head|marketing.leads.prospector-manager');
        Route::post('request', [LeadController::class, 'requestLead'])
            ->middleware('dept.permission:marketing.leads.manage|marketing.leads.prospector');
        Route::get('import/template', [LeadImportController::class, 'template'])
            ->middleware('dept.permission:marketing.leads.manage|marketing.leads.prospector-head|marketing.leads.prospector-manager');
        Route::post('import', [LeadImportController::class, 'import'])
            ->middleware('dept.permission:marketing.leads.manage|marketing.leads.prospector-head|marketing.leads.prospector-manager');
        Route::get('{lead}', [LeadController::class, 'show']);
        Route::post('/', [LeadController::class, 'store'])
            ->middleware('dept.permission:marketing.leads.manage|marketing.leads.prospector|marketing.leads.prospector-head|marketing.leads.prospector-manager');
        Route::put('{lead}', [LeadController::class, 'update']);
        Route::post('{lead}/advance', [LeadController::class, 'advance']);
        Route::post('{lead}/information-gate', [LeadController::class, 'saveInformationGate']);
        Route::post('{lead}/discrepancy-review', [LeadDiscrepancyController::class, 'review']);
        Route::put('{lead}/discrepancy-customer', [LeadDiscrepancyController::class, 'updateCustomer']);
        Route::post('{lead}/take', [LeadController::class, 'take'])
            ->middleware(['dept.permission:marketing.leads.prospector-head']);
        Route::put('{lead}/assignee', [LeadController::class, 'assign'])
            ->middleware(['dept.permission:marketing.leads.prospector-head|marketing.leads.prospector-manager|sales.leads.super-negotiator']);
        Route::get('{lead}/items', [LeadItemController::class, 'index'])
            ->middleware('dept.permission:sales.leads.negotiate');
        Route::get('{lead}/items/{item}', [LeadItemController::class, 'show'])
            ->middleware('dept.permission:sales.leads.negotiate');
        Route::post('{lead}/items', [LeadItemController::class, 'store'])
            ->middleware(['dept.permission:sales.leads.negotiate']);
        Route::put('{lead}/items/{item}', [LeadItemController::class, 'update'])
            ->middleware(['dept.permission:sales.leads.negotiate']);
        Route::delete('{lead}/items/{item}', [LeadItemController::class, 'destroy'])
            ->middleware(['dept.permission:sales.leads.negotiate']);
        Route::post('{lead}/items/proceed', [LeadItemController::class, 'proceed'])
            ->middleware(['dept.permission:sales.leads.negotiate']);
        Route::post('{lead}/items/{item}/sync-price-inquiries', [LeadItemController::class, 'sync'])
            ->middleware(['dept.permission:sales.leads.negotiate']);
        Route::delete('{lead}', [LeadController::class, 'destroy']);
        Route::post('{lead}/reject', [LeadController::class, 'reject']);
        Route::post('{lead}/revive', [LeadController::class, 'revive']);
        Route::post('{lead}/send-to-evaluation', [LeadController::class, 'sendToEvaluation']);
        // sady: ارجاع کولد Funnel 3 به کارشناس فروش دیگر توسط مدیر فروش
        Route::post('{lead}/assign-sales-specialist', [LeadController::class, 'assignColdLeadToSalesSpecialist'])
            ->middleware('dept.permission:sales.leads.super-negotiator');
        // sady: اتصال کولد CRM به کارشناس CRM توسط مدیر CRM
        Route::post('{lead}/assign-crm-specialist', [LeadController::class, 'assignColdLeadToCrmSpecialist']);
        // sady: ارجاع کولد مارکتینگ به کارشناس مارکتینگ توسط سرپرست/مدیر مارکتینگ
        Route::post('{lead}/assign-marketing-specialist', [LeadController::class, 'assignColdLeadToMarketingSpecialist']);
        // sady: اصلاح لید سرد مارکتینگ (ساخت لید جدید در صف ارزیابی و انتقال لید قبلی به استخر مرگ)
        Route::post('{lead}/correct-cold-lead', [LeadController::class, 'correctColdLead']);
        // sady: اصلاح لید سرد CRM توسط مدیر CRM
        Route::post('{lead}/correct-crm-cold-lead', [LeadController::class, 'correctCrmColdLead']);
        // sady: دریافت اطلاعات لید قبلی برای مودال «لید گذاشته»
        Route::get('{lead}/previous-lead', [LeadController::class, 'previousLead']);
        // sady: دریافت کل زنجیره لیدهای گذشته با تمام جزییات
        Route::get('{lead}/previous-leads', [LeadController::class, 'previousLeads']);
        Route::post('{lead}/send-to-death-pool', [LeadController::class, 'sendToDeathPool']);
        Route::post('{lead}/return-to-cold-pool', [LeadController::class, 'returnToColdPool']);
        Route::post('{lead}/return-to-pool', [LeadController::class, 'returnToPool']);
        Route::post('{lead}/complete', [LeadController::class, 'complete']);
        Route::get('{lead}/final-info', [LeadController::class, 'finalInfo']);
        Route::post('{lead}/schedule', [LeadController::class, 'scheduleLead']);
        Route::get('{lead}/schedule', [LeadController::class, 'schedule']);
        Route::post('{lead}/invoice', [LeadController::class, 'invoice']);
        Route::get('{lead}/notes', [LeadController::class, 'notesIndex']);
        Route::get('{lead}/notes-feed', [LeadController::class, 'notesFeed']);
        Route::post('{lead}/notes', [LeadController::class, 'notesStore']);
    });

    Route::prefix('lead-categories')->group(function () {
        Route::get('/', [LeadCategoryController::class, 'index']);
        Route::post('/', [LeadCategoryController::class, 'store'])
            ->middleware('dept.permission:marketing.settings.manage');
        Route::put('{leadCategory}', [LeadCategoryController::class, 'update'])
            ->middleware('dept.permission:marketing.settings.manage');
        Route::delete('{leadCategory}', [LeadCategoryController::class, 'destroy'])
            ->middleware('dept.permission:marketing.settings.manage');
    });

    Route::prefix('lead-options')->group(function () {
        Route::get('/', [LeadOptionController::class, 'index'])
            ->middleware('dept.permission:marketing.settings.view');
        Route::get('types', [LeadOptionController::class, 'types'])
            ->middleware('dept.permission:marketing.settings.view');
        Route::post('/', [LeadOptionController::class, 'store'])
            ->middleware('dept.permission:marketing.settings.manage');
        Route::put('{leadOption}', [LeadOptionController::class, 'update'])
            ->middleware('dept.permission:marketing.settings.manage');
        Route::delete('{leadOption}', [LeadOptionController::class, 'destroy'])
            ->middleware('dept.permission:marketing.settings.manage');
    });

    Route::prefix('data-entry-requests')->group(function () {
        Route::get('/', [DataEntryRequestController::class, 'index'])
            ->middleware('dept.permission:data-entry-requests.view');
        Route::get('{dataEntryRequest}', [DataEntryRequestController::class, 'show'])
            ->middleware('dept.permission:data-entry-requests.view');
        Route::post('{dataEntryRequest}/assign', [DataEntryRequestController::class, 'assign'])
            ->middleware('dept.permission:data-entry-requests.manage');
        Route::post('{dataEntryRequest}/cancel', [DataEntryRequestController::class, 'cancel'])
            ->middleware('dept.permission:data-entry-requests.manage');
    });

    Route::prefix('showroom-slots')->group(function () {
        Route::get('availability', [ShowroomSlotController::class, 'availability']);
        Route::get('/', [ShowroomSlotController::class, 'index'])
            ->middleware('dept.permission:marketing.showroom-slots.view');
        Route::post('/', [ShowroomSlotController::class, 'store'])
            ->middleware('dept.permission:marketing.showroom-slots.manage');
        Route::put('{showroomSlot}', [ShowroomSlotController::class, 'update'])
            ->middleware('dept.permission:marketing.showroom-slots.manage');
        Route::delete('{showroomSlot}', [ShowroomSlotController::class, 'destroy'])
            ->middleware('dept.permission:marketing.showroom-slots.manage');
    });

    // Showroom schedule rules (weekly template + dated exceptions -> generated slots)
    Route::prefix('showroom')->group(function () {
        Route::get('weekly-hours', [ShowroomScheduleController::class, 'weeklyHours'])
            ->middleware('dept.permission:marketing.showroom.view');
        Route::put('weekly-hours', [ShowroomScheduleController::class, 'updateWeeklyHours'])
            ->middleware('dept.permission:marketing.showroom.manage');
        Route::get('rules', [ShowroomScheduleController::class, 'rules'])
            ->middleware('dept.permission:marketing.showroom.view');
        Route::post('rules', [ShowroomScheduleController::class, 'storeRule'])
            ->middleware('dept.permission:marketing.showroom.manage');
        Route::put('rules/{rule}', [ShowroomScheduleController::class, 'updateRule'])
            ->middleware('dept.permission:marketing.showroom.manage');
        Route::delete('rules/{rule}', [ShowroomScheduleController::class, 'destroyRule'])
            ->middleware('dept.permission:marketing.showroom.manage');
    });

    // =====================================================================
    // Sales
    // =====================================================================

    Route::get('sales/request/brief', [LeadController::class, 'salesRequestBrief'])
        ->middleware('dept.permission:sales.leads.negotiate|sales.leads.super-negotiator');
    Route::post('sales/request', [LeadController::class, 'requestSalesLead'])
        ->middleware('dept.permission:sales.leads.negotiate|sales.leads.super-negotiator');

    Route::post('sales/leads/{lead}/final-info', [LeadController::class, 'updateSalesFinalInfo'])
        ->middleware(['dept.permission:sales.leads.negotiate|sales.leads.super-negotiator']);

    Route::post('sales/leads/{lead}/products', [LeadController::class, 'updateSalesProducts'])
        ->middleware(['dept.permission:sales.leads.negotiate|sales.leads.super-negotiator']);

    Route::post('sales/leads/{lead}/finalize', [LeadController::class, 'finalizeSalesLead'])
        ->middleware(['dept.permission:sales.leads.negotiate|sales.leads.super-negotiator']);

    Route::post('sales/leads/{lead}/reject', [LeadController::class, 'rejectSalesLead'])
        ->middleware(['dept.permission:sales.leads.negotiate|sales.leads.super-negotiator']);

    Route::prefix('input-requests')->group(function () {
        Route::get('/', [InputRequestController::class, 'index'])
            ->middleware('dept.permission:marketing.input-requests.view|marketing.input-requests.manage');
        Route::get('{lead}', [InputRequestController::class, 'show'])
            ->middleware('dept.permission:marketing.input-requests.view|marketing.input-requests.manage');
        Route::post('{lead}/approve', [InputRequestController::class, 'approve'])
            ->middleware(['dept.permission:marketing.input-requests.manage']);
        Route::post('{lead}/reject', [InputRequestController::class, 'reject'])
            ->middleware(['dept.permission:marketing.input-requests.manage']);
    });

    // Pre-invoices (sales department) — admin builds the cart and enters the
    // lead's one-time pre-invoice code at checkout.
    Route::prefix('pre-invoices')->group(function () {
        // Literal routes must be registered before the {invoice} binding.
        Route::get('lead', [PreInvoiceController::class, 'resolveLead']);
        Route::get('bank-accounts', [PreInvoiceController::class, 'bankAccounts']);
        Route::get('sale-methods', [PreInvoiceController::class, 'saleMethods']);
        Route::post('preview', [PreInvoiceController::class, 'preview']);
        Route::get('trend', [PreInvoiceController::class, 'trend']);
        Route::get('/', [PreInvoiceController::class, 'index']);
        Route::post('/', [PreInvoiceController::class, 'store']);
        Route::post('{invoice}/status', [PreInvoiceController::class, 'transitionStatus']);
        Route::post('{invoice}/payments', [PreInvoiceController::class, 'addPayment']);
        Route::post('{invoice}/credits', [SaleCreditController::class, 'store']);
        Route::get('{invoice}/commitment-form', [PreInvoiceController::class, 'commitmentForm']);
        Route::get('{invoice}/pdf', [PreInvoiceController::class, 'invoicePdf']);
        Route::post('{invoice}/sla', [PreInvoiceController::class, 'uploadSla']);
        Route::post('{invoice}/cancel', [PreInvoiceController::class, 'cancel']);
        Route::get('{invoice}', [PreInvoiceController::class, 'show']);
    });

    Route::prefix('credits')->group(function () {
        Route::get('{credit}', [SaleCreditController::class, 'show']);
        Route::post('{credit}/customer', [SaleCreditController::class, 'confirmCustomer']);
        Route::post('{credit}/document', [SaleCreditController::class, 'uploadDocument']);
        Route::post('{credit}/consume', [SaleCreditController::class, 'consume']);
        Route::post('{credit}/cancel', [SaleCreditController::class, 'cancel']);
    });

    // Finance — payment approval queue for pre-invoices.
    Route::prefix('finance/pre-invoices')->group(function () {
        Route::get('/', [FinancePreInvoiceController::class, 'index'])
            ->middleware('dept.permission:finance.pre-invoices.view|finance.pre-invoices.manage');
        Route::get('cancellation-requests', [FinancePreInvoiceController::class, 'cancellationRequests'])
            ->middleware('dept.permission:finance.cancellation-requests.view|finance.cancellation-requests.manage');
        Route::get('cancellation-requests/{cancellationRequest}', [FinancePreInvoiceController::class, 'cancellationRequestDetail'])
            ->middleware('dept.permission:finance.cancellation-requests.view|finance.cancellation-requests.manage');
        Route::post('cancellation-requests/{cancellationRequest}/approve', [FinancePreInvoiceController::class, 'approveCancellation'])
            ->middleware('dept.permission:finance.cancellation-requests.manage');
        Route::post('cancellation-requests/{cancellationRequest}/reject', [FinancePreInvoiceController::class, 'rejectCancellation'])
            ->middleware('dept.permission:finance.cancellation-requests.manage');
        Route::get('{invoice}', [FinancePreInvoiceController::class, 'show'])
            ->middleware('dept.permission:finance.pre-invoices.view|finance.pre-invoices.manage|finance.payments.view|finance.payments.manage');
        Route::post('{invoice}/payments/{payment}/approve', [FinancePreInvoiceController::class, 'approve'])
            ->middleware('dept.permission:finance.pre-invoices.manage');
        Route::post('{invoice}/payments/{payment}/reject', [FinancePreInvoiceController::class, 'reject'])
            ->middleware('dept.permission:finance.pre-invoices.manage');
        // Invoice-level approve/reject (no pending payment, e.g. cash-only orders).
        Route::post('{invoice}/approve', [FinancePreInvoiceController::class, 'approveInvoice'])
            ->middleware('dept.permission:finance.pre-invoices.manage');
        Route::post('{invoice}/reject', [FinancePreInvoiceController::class, 'rejectInvoice'])
            ->middleware('dept.permission:finance.pre-invoices.manage');
    });

    Route::prefix('finance/customer-debts')->group(function () {
        Route::get('/', [FinanceCustomerDebtController::class, 'index'])
            ->middleware('dept.permission:finance.customer-debts.view|finance.customer-debts.manage');
        Route::get('{customer}', [FinanceCustomerDebtController::class, 'show'])
            ->middleware('dept.permission:finance.customer-debts.view|finance.customer-debts.manage');
    });

    Route::prefix('finance/coupon-budgets')->group(function () {
        Route::get('/', [FinanceCouponBudgetController::class, 'index'])
            ->middleware('dept.permission:finance.coupon-budgets.view|finance.coupon-budgets.manage');
        Route::post('/', [FinanceCouponBudgetController::class, 'store'])
            ->middleware('dept.permission:finance.coupon-budgets.manage');
        Route::get('summary', [FinanceCouponBudgetController::class, 'summary'])
            ->middleware('dept.permission:finance.coupon-budgets.view|finance.coupon-budgets.manage|sales.coupons.view|sales.coupons.manage');
        Route::get('ledger', [FinanceCouponBudgetController::class, 'ledger'])
            ->middleware('dept.permission:finance.coupon-budgets.view|finance.coupon-budgets.manage');
        Route::get('yearly', [FinanceCouponBudgetController::class, 'yearly'])
            ->middleware('dept.permission:finance.coupon-budgets.view|finance.coupon-budgets.manage');
        Route::get('quarterly', [FinanceCouponBudgetController::class, 'quarterly'])
            ->middleware('dept.permission:finance.coupon-budgets.view|finance.coupon-budgets.manage');
        Route::get('customers', [FinanceCouponBudgetController::class, 'customers'])
            ->middleware('dept.permission:finance.coupon-budgets.view|finance.coupon-budgets.manage');
        Route::put('{couponBudget}/close', [FinanceCouponBudgetController::class, 'close'])
            ->middleware('dept.permission:finance.coupon-budgets.manage');
    });

    Route::prefix('finance/credits')->group(function () {
        Route::get('/', [FinanceCreditController::class, 'index'])
            ->middleware('dept.permission:finance.credits.view|finance.credits.manage');
        Route::get('rejection-reasons', [FinanceCreditController::class, 'rejectionReasons'])
            ->middleware('dept.permission:finance.credits.view|finance.credits.manage');
        Route::get('{credit}', [FinanceCreditController::class, 'show'])
            ->middleware('dept.permission:finance.credits.view|finance.credits.manage');
        Route::post('{credit}/approve', [FinanceCreditController::class, 'approve'])
            ->middleware('dept.permission:finance.credits.manage');
        Route::post('{credit}/reject', [FinanceCreditController::class, 'reject'])
            ->middleware('dept.permission:finance.credits.manage');
    });

    Route::prefix('finance/payments')->group(function () {
        Route::get('/', [FinancePaymentController::class, 'index'])
            ->middleware('dept.permission:finance.payments.view|finance.payments.manage');
        Route::post('{payment}/pay', [FinancePaymentController::class, 'pay'])
            ->middleware('dept.permission:finance.payments.manage');
        Route::post('{payment}/mark-paid', [FinancePaymentController::class, 'markPaid'])
            ->middleware('dept.permission:finance.payments.manage');
        Route::post('{payment}/mark-bounced', [FinancePaymentController::class, 'markBounced'])
            ->middleware('dept.permission:finance.payments.manage');
        Route::post('{payment}/mark-overdue', [FinancePaymentController::class, 'markOverdue'])
            ->middleware('dept.permission:finance.payments.manage');
        Route::post('{payment}/extend', [FinancePaymentController::class, 'extend'])
            ->middleware('dept.permission:finance.payments.manage');
    });

    Route::prefix('finance/supply-order-payment-requests')->group(function () {
        Route::get('/', [FinanceSupplyOrderPaymentRequestController::class, 'index'])
            ->middleware('dept.permission:finance.supply-order-payment-requests.view|finance.supply-order-payment-requests.manage');
        Route::get('mismatch-types', [FinanceSupplyOrderPaymentRequestController::class, 'mismatchTypes'])
            ->middleware('dept.permission:finance.supply-order-payment-requests.view|finance.supply-order-payment-requests.manage');
        Route::get('{supplyOrderRequest}', [FinanceSupplyOrderPaymentRequestController::class, 'show'])
            ->middleware('dept.permission:finance.supply-order-payment-requests.view|finance.supply-order-payment-requests.manage');
        Route::post('{supplyOrderRequest}/payment-orders', [FinanceSupplyOrderPaymentRequestController::class, 'paymentOrders'])
            ->middleware('dept.permission:finance.supply-order-payment-requests.manage');
        Route::post('{supplyOrderRequest}/reject', [FinanceSupplyOrderPaymentRequestController::class, 'reject'])
            ->middleware('dept.permission:finance.supply-order-payment-requests.manage');
    });

    Route::get('finance/supply-order-payment-orders', [FinanceSupplyOrderPaymentRequestController::class, 'paymentOrderIndex'])
        ->middleware('dept.permission:finance.supply-order-payment-orders.view|finance.supply-order-payment-orders.manage');
    Route::get('finance/supply-order-payment-orders/{paymentOrder}', [FinanceSupplyOrderPaymentRequestController::class, 'paymentOrderShow'])
        ->middleware('dept.permission:finance.supply-order-payment-orders.view|finance.supply-order-payment-orders.manage');
    Route::post('finance/supply-order-payment-orders/{paymentOrder}/pay', [FinanceSupplyOrderPaymentRequestController::class, 'payOrder'])
        ->middleware('dept.permission:finance.supply-order-payment-orders.pay');

    Route::prefix('coupons')->group(function () {
        Route::get('/', [CouponController::class, 'index'])
            ->middleware('dept.permission:sales.coupons.view');
        Route::post('/', [CouponController::class, 'store'])
            ->middleware('dept.permission:sales.coupons.manage');
        Route::get('{coupon}', [CouponController::class, 'show'])
            ->middleware('dept.permission:sales.coupons.view');
        Route::put('{coupon}', [CouponController::class, 'update'])
            ->middleware('dept.permission:sales.coupons.manage');
        Route::delete('{coupon}', [CouponController::class, 'destroy'])
            ->middleware('dept.permission:sales.coupons.manage');
        Route::post('{coupon}/use', [CouponController::class, 'use'])
            ->middleware('dept.permission:sales.coupons.manage|sales.shop.manage');
    });

    // Design operations — one project per invoice item.
    Route::prefix('design-projects')->group(function () {
        Route::get('/', [DesignProjectController::class, 'index']);
        Route::get('{project}', [DesignProjectController::class, 'show']);
        Route::get('{project}/files/{media}', [DesignProjectController::class, 'file']);
        Route::put('{project}/items/{item}', [DesignProjectController::class, 'updateItem'])
            ->middleware('dept.permission:design-projects.manage|design-projects.manage.own');
        Route::post('{project}/items/{item}/take', [DesignProjectController::class, 'takeItem'])
            ->middleware('dept.permission:design-projects.manage|design-projects.manage.own');
        Route::put('{project}/items/{item}/assignee', [DesignProjectController::class, 'assignItem'])
            ->middleware('dept.permission:design-projects.manage');
        Route::post('{project}/parts/{part}/approve', [DesignProjectController::class, 'approvePart'])
            ->middleware('dept.permission:design-projects.manage|design-projects.manage.own');
        Route::put('{project}/final-brief', [DesignProjectController::class, 'updateFinalBrief'])
            ->middleware('dept.permission:design-projects.manage|design-projects.manage.own');
        Route::post('{project}/final-brief/take', [DesignProjectController::class, 'takeFinalBrief'])
            ->middleware('dept.permission:design-projects.manage|design-projects.manage.own');
        Route::put('{project}/final-brief/assignee', [DesignProjectController::class, 'assignFinalBrief'])
            ->middleware('dept.permission:design-projects.manage');
    });

    // =====================================================================
    // Production & Warehouse
    // =====================================================================

    Route::get('production/config', [ProductionConfigController::class, 'show'])
        ->middleware('dept.permission:production.slots.view|production.monitoring.view|production.operations.view');

    Route::get('production/monitoring', [ProductionMonitoringController::class, 'show'])
        ->middleware('dept.permission:production.monitoring.view|production.operations.view');

    Route::get('production/finalized-batches', [ProductionFinalizedBatchController::class, 'index'])
        ->middleware('dept.permission:production.finalized-batches.view|production.finalized-batches.manage');

    Route::get('production/stop-reasons', [ProductionConfigController::class, 'stopReasons'])
        ->middleware('dept.permission:production.monitoring.view|production.operations.view');

    Route::get('production/stops/active', [ProductionStopController::class, 'active'])
        ->middleware('dept.permission:production.monitoring.view|production.operations.view');

    Route::post('production/stop', [ProductionStopController::class, 'stop'])
        ->middleware('dept.permission:production.operations.manage');

    Route::post('production-stops/{productionStop}/resume', [ProductionStopController::class, 'resume'])
        ->middleware('dept.permission:production.operations.manage');

    Route::get('warehouse/supply-orders', [SupplyOrderController::class, 'warehouseIncoming'])
        ->middleware('dept.permission:warehouses.view|warehouses.manage|warehouses.manage.own');

    Route::prefix('warehouses')->group(function () {
        Route::get('/', [WarehouseController::class, 'index']);
        Route::post('/', [WarehouseController::class, 'store'])
            ->middleware('dept.permission:warehouses.manage|warehouses.manage.own');
        Route::get('{warehouse}', [WarehouseController::class, 'show']);
        Route::put('{warehouse}', [WarehouseController::class, 'update'])
            ->middleware('dept.permission:warehouses.manage|warehouses.manage.own');
        Route::delete('{warehouse}', [WarehouseController::class, 'destroy'])
            ->middleware('dept.permission:warehouses.manage|warehouses.manage.own');

        // Warehouse users (assigned admins)
        Route::get('{warehouse}/users', [WarehouseUserController::class, 'index']);
        Route::post('{warehouse}/users', [WarehouseUserController::class, 'store'])
            ->middleware('dept.permission:warehouses.manage|warehouses.manage.own');
        Route::delete('{warehouse}/users/{admin}', [WarehouseUserController::class, 'destroy'])
            ->middleware('dept.permission:warehouses.manage|warehouses.manage.own');
    });

    Route::prefix('warehouse-stock')->group(function () {
        Route::get('/', [WarehouseStockController::class, 'index']);
        Route::post('adjust', [WarehouseStockController::class, 'adjust'])
            ->middleware('dept.permission:warehouses.stock.adjust');
    });

    Route::prefix('supply-orders')->group(function () {
        Route::get('/', [SupplyOrderController::class, 'index']);
        Route::post('/', [SupplyOrderController::class, 'store'])
            ->middleware('dept.permission:supply.manager|supply.printed-manager|supply.officer|supply.printed-officer');
        Route::get('{supplyOrder}', [SupplyOrderController::class, 'show']);
        Route::put('{supplyOrder}', [SupplyOrderController::class, 'update'])
            ->middleware('dept.permission:supply.manager|supply.printed-manager|supply.officer|supply.printed-officer');
        Route::post('{supplyOrder}/stages/{stage}', [SupplyOrderController::class, 'updateStage'])
            ->middleware('dept.permission:supply.manager|supply.printed-manager|supply.officer|supply.printed-officer');
        Route::post('{supplyOrder}/stages/{stage}/reject', [SupplyOrderController::class, 'rejectStage'])
            ->middleware('dept.permission:supply.manager|supply.printed-manager|supply.officer|supply.printed-officer');
        // Supplier accept + request (invoice + amount), finance approve/reject + pay.
        Route::post('{supplyOrder}/accept', [SupplyOrderController::class, 'accept'])
            ->middleware('dept.permission:supply.manager|supply.printed-manager|supply.officer|supply.printed-officer');
        Route::patch('{supplyOrder}/payment-requirement', [SupplyOrderController::class, 'setFinanceRequirement'])
            ->middleware('dept.permission:supply.manager|supply.printed-manager|supply.officer|supply.printed-officer');
        Route::post('{supplyOrder}/payment-requests', [SupplyOrderController::class, 'createPaymentRequest'])
            ->middleware('dept.permission:supply.manager|supply.printed-manager|supply.officer|supply.printed-officer');
        Route::put('{supplyOrder}/payment-requests/{supplyOrderRequest}/receipt', [SupplyOrderController::class, 'updatePaymentRequestReceipt'])
            ->middleware('dept.permission:supply.manager|supply.printed-manager|supply.officer|supply.printed-officer');
        Route::post('{supplyOrder}/requests', [SupplyOrderController::class, 'submitRequest'])
            ->middleware('dept.permission:supply.manager|supply.printed-manager|supply.officer|supply.printed-officer');
        Route::post('{supplyOrder}/requests/{supplyOrderRequest}/approve', [SupplyOrderController::class, 'approveRequest'])
            ->middleware('dept.permission:supply.manager|supply.printed-manager|supply.officer|supply.printed-officer');
        Route::post('{supplyOrder}/requests/{supplyOrderRequest}/reject', [SupplyOrderController::class, 'rejectRequest'])
            ->middleware('dept.permission:supply.manager|supply.printed-manager|supply.officer|supply.printed-officer');
        Route::post('{supplyOrder}/payments', [SupplyOrderController::class, 'recordPayment'])
            ->middleware('dept.permission:supply.manager|supply.printed-manager|supply.officer|supply.printed-officer');
        Route::post('{supplyOrder}/payment-orders/{paymentOrder}/approve', [SupplyOrderController::class, 'approvePaymentOrder'])
            ->middleware('dept.permission:supply.manager|supply.printed-manager|supply.officer|supply.printed-officer');
        Route::post('{supplyOrder}/payment-orders/{paymentOrder}/reject', [SupplyOrderController::class, 'rejectPaymentOrder'])
            ->middleware('dept.permission:supply.manager|supply.printed-manager|supply.officer|supply.printed-officer');
        Route::post('{supplyOrder}/cancel', [SupplyOrderController::class, 'cancel'])
            ->middleware('dept.permission:supply.manager|supply.printed-manager|supply.officer|supply.printed-officer');
        Route::post('{supplyOrder}/delivery-date', [SupplyOrderController::class, 'setDeliveryDate'])
            ->middleware('dept.permission:supply.manager|supply.printed-manager|supply.officer|supply.printed-officer');
        Route::post('{supplyOrder}/delay', [SupplyOrderController::class, 'delay'])
            ->middleware('dept.permission:supply.manager|supply.printed-manager|supply.officer|supply.printed-officer');
        Route::post('{supplyOrder}/warehouse-approve', [SupplyOrderController::class, 'warehouseApprove'])
            ->middleware('dept.permission:warehouses.manage|warehouses.manage.own|warehouses.view');
        Route::post('{supplyOrder}/decide-issue', [SupplyOrderController::class, 'decideIssue'])
            ->middleware('dept.permission:supply.manager|supply.printed-manager|supply.officer|supply.printed-officer');
        Route::post('{supplyOrder}/operation-decision', [OperationDecisionController::class, 'storeForSupplyOrder'])
            ->middleware('dept.permission:operation-decisions.manage');
        Route::get('{supplyOrder}/operation-shifts', [OperationDecisionController::class, 'shiftsForSupplyOrder'])
            ->middleware('dept.permission:operation-decisions.view');
        Route::post('{supplyOrder}/delayed-receipt', [SupplyOrderController::class, 'updateDelayedReceipt'])
            ->middleware('dept.permission:supply.manager|supply.printed-manager|supply.officer|supply.printed-officer');
        // Supplier two-step approval: design review, then the supply line.
        Route::post('{supplyOrder}/components/{component}/design-approve', [SupplyOrderController::class, 'approveDesign'])
            ->middleware('dept.permission:supply.manager|supply.printed-manager|supply.officer|supply.printed-officer');
        Route::post('{supplyOrder}/components/{component}/approve', [SupplyOrderController::class, 'approve'])
            ->middleware('dept.permission:supply.manager|supply.printed-manager|supply.officer|supply.printed-officer');
    });

    Route::prefix('supplier-accounting')->group(function () {
        Route::get('/', [SupplierAccountingController::class, 'index'])
            ->middleware('dept.permission:supplier-accounting.view|supply.manager|supply.printed-manager|supply.officer|supply.printed-officer');
        Route::get('{supplier}', [SupplierAccountingController::class, 'show'])
            ->middleware('dept.permission:supplier-accounting.view|supply.manager|supply.printed-manager|supply.officer|supply.printed-officer');
        Route::get('{supplier}/orders/{order}', [SupplierAccountingController::class, 'order'])
            ->middleware('dept.permission:supplier-accounting.view|supply.manager|supply.printed-manager|supply.officer|supply.printed-officer');
        Route::get('{supplier}/credits', [SupplierAccountingController::class, 'credits'])
            ->middleware('dept.permission:supplier-accounting.view|supply.manager|supply.printed-manager|supply.officer|supply.printed-officer');
    });

    Route::prefix('production-slots')->group(function () {
        Route::get('/', [ProductionSlotController::class, 'index'])
            ->middleware('dept.permission:production.slots.view');
        Route::post('/', [ProductionSlotController::class, 'store'])
            ->middleware('dept.permission:production.slots.manage');
        Route::put('{productionSlot}', [ProductionSlotController::class, 'update'])
            ->middleware('dept.permission:production.slots.manage');
    });

    Route::prefix('production-batches')->group(function () {
        Route::get('/', [ProductionBatchController::class, 'index'])
            ->middleware('dept.permission:production.batches.view|production.batches.manage');
        // sady: آمار وضعیت‌ها برای کارت‌های صفحه (قبل از {productionBatch})
        Route::get('stats', [ProductionBatchController::class, 'stats'])
            ->middleware('dept.permission:production.batches.view|production.batches.manage');
        Route::get('trend', [ProductionBatchController::class, 'trend'])
            ->middleware('dept.permission:production.batches.view|production.batches.manage');
        Route::get('{productionBatch}', [ProductionBatchController::class, 'show'])
            ->middleware('dept.permission:production.batches.view|production.batches.manage');
        Route::get('{productionBatch}/barcodes', [ProductionBatchController::class, 'barcodes'])
            ->middleware('dept.permission:production.batches.view|production.batches.manage');
        Route::post('{productionBatch}/line', [ProductionBatchController::class, 'assignLine'])
            ->middleware('dept.permission:production.operations.manage');
        Route::post('{productionBatch}/start', [ProductionBatchController::class, 'start'])
            ->middleware('dept.permission:production.operations.manage');
        Route::post('{productionBatch}/split', [ProductionBatchController::class, 'split'])
            ->middleware('dept.permission:production.operations.manage');
        Route::post('{productionBatch}/approve-items', [ProductionBatchController::class, 'approveItems'])
            ->middleware('dept.permission:production.operations.manage');
        Route::post('{productionBatch}/scrap', [ProductionBatchController::class, 'scrap'])
            ->middleware('dept.permission:production.operations.manage');
        Route::post('{productionBatch}/scraps', [ProductionBatchController::class, 'scraps'])
            ->middleware('dept.permission:production.operations.manage');
        Route::post('{productionBatch}/operation-decision', [OperationDecisionController::class, 'storeForProductionBatch'])
            ->middleware('dept.permission:operation-decisions.manage');
        Route::get('{productionBatch}/operation-shifts', [OperationDecisionController::class, 'shiftsForProductionBatch'])
            ->middleware('dept.permission:operation-decisions.view');
        Route::post('{productionBatch}/qc-scan', [ProductionBatchController::class, 'scanQc'])
            ->middleware('dept.permission:production.operations.manage');
        // TEMP: mark all units as QC-passed for testing. Remove before production.
        Route::post('{productionBatch}/qc-scan-all', [ProductionBatchController::class, 'scanQcAll'])
            ->middleware('dept.permission:production.operations.manage');
        Route::post('{productionBatch}/complete', [ProductionBatchController::class, 'complete'])
            ->middleware('dept.permission:production.operations.manage');
        Route::post('{productionBatch}/send-to-delivery', [ProductionBatchController::class, 'sendToDelivery'])
            ->middleware('dept.permission:production.finalized-batches.manage');
    });

    Route::get('operation-decisions', [OperationDecisionController::class, 'index'])
        ->middleware('dept.permission:operation-decisions.view');
    // sady: آمار وضعیت تصمیم‌ها برای کارت‌های صفحه
    Route::get('operation-decisions/stats', [OperationDecisionController::class, 'stats'])
        ->middleware('dept.permission:operation-decisions.view');

    Route::prefix('production-scrap-requests')->group(function () {
        Route::get('/', [ProductionScrapRequestController::class, 'index'])
            ->middleware('dept.permission:warehouses.view');
        Route::get('{scrapRequest}', [ProductionScrapRequestController::class, 'show'])
            ->middleware('dept.permission:warehouses.view');
        Route::post('{scrapRequest}/resolve', [ProductionScrapRequestController::class, 'resolve'])
            ->middleware('dept.permission:warehouses.manage');
    });

    Route::post('production-units/{productionUnit}/status', [ProductionBatchController::class, 'updateUnit'])
        ->middleware('dept.permission:production.operations.manage');

    Route::prefix('deliveries')->group(function () {
        Route::get('/', [DeliveryController::class, 'index'])
            ->middleware('dept.permission:production.deliveries.view|production.deliveries.manage|crm.happy-calls.view|crm.happy-calls.evaluate');
        Route::get('qualification-stats', [DeliveryController::class, 'qualificationStats'])
            ->middleware('dept.permission:production.deliveries.view|production.deliveries.manage|crm.happy-calls.view|crm.happy-calls.evaluate');
        Route::get('{invoice}', [DeliveryController::class, 'show'])
            ->middleware('dept.permission:production.deliveries.view|production.deliveries.manage|crm.happy-calls.view|crm.happy-calls.evaluate');
        Route::post('{invoice}', [DeliveryController::class, 'store'])
            ->middleware('dept.permission:production.deliveries.manage');

        Route::get('{invoice}/lead-history', [OrderQualificationController::class, 'leadHistory'])
            ->middleware('dept.permission:production.deliveries.view|production.deliveries.manage|crm.happy-calls.view|crm.happy-calls.evaluate');
        Route::get('{invoice}/qualification', [OrderQualificationController::class, 'show'])
            ->middleware('dept.permission:production.deliveries.view|production.deliveries.manage|crm.happy-calls.view|crm.happy-calls.evaluate');
        Route::post('{invoice}/qualification', [OrderQualificationController::class, 'store'])
            ->middleware('dept.permission:production.deliveries.manage|crm.happy-calls.evaluate');
    });

    Route::prefix('sales-meetings')->group(function () {
        Route::get('/', [SalesMeetingController::class, 'index'])
            ->middleware('dept.permission:sales.leads.negotiate|sales.leads.super-negotiator');
        Route::get('stats', [SalesMeetingController::class, 'stats'])
            ->middleware('dept.permission:sales.leads.negotiate|sales.leads.super-negotiator');
        Route::get('my', [SalesMeetingController::class, 'myMeetings'])
            ->middleware('dept.permission:sales.leads.negotiate|sales.leads.super-negotiator');
        Route::post('{salesMeeting}/take', [SalesMeetingController::class, 'take'])
            ->middleware(['dept.permission:sales.leads.super-negotiator']);
        Route::put('{salesMeeting}/assignee', [SalesMeetingController::class, 'assign'])
            ->middleware(['dept.permission:sales.leads.super-negotiator']);
        // sady: ثبت حضور یافت و فعال‌سازی تایمر SLA
        Route::post('{salesMeeting}/attend', [SalesMeetingController::class, 'attend'])
            ->middleware(['dept.permission:sales.leads.negotiate|sales.leads.super-negotiator']);
        Route::post('{salesMeeting}/no-show', [SalesMeetingController::class, 'noShow'])
            ->middleware(['dept.permission:sales.leads.negotiate|sales.leads.super-negotiator']);
    });
});
