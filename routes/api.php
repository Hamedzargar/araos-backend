<?php

use App\Http\Controllers\Admin\AdminController;
use App\Http\Controllers\Admin\AdminPermissionController;
use App\Http\Controllers\Admin\ApprovalRequestController;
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
use App\Http\Controllers\Admin\CrmSecondLeadController;
use App\Http\Controllers\Admin\CrmSlaStageController;
use App\Http\Controllers\Admin\CustomerAssignmentController;
use App\Http\Controllers\Admin\CustomerController;
use App\Http\Controllers\Admin\CustomerLeadController;
use App\Http\Controllers\Admin\CustomerNoteController;
use App\Http\Controllers\Admin\CustomerRejectionReasonController;
use App\Http\Controllers\Admin\CustomerWalletController;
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
use App\Http\Controllers\Admin\InputRequestController;
use App\Http\Controllers\Admin\InputSourceController;
use App\Http\Controllers\Admin\InquiryController;
use App\Http\Controllers\Admin\LeadCategoryController;
use App\Http\Controllers\Admin\LeadController;
use App\Http\Controllers\Admin\LeadImportController;
use App\Http\Controllers\Admin\LeadItemController;
use App\Http\Controllers\Admin\LeadRejectionReasonController;
use App\Http\Controllers\Admin\MediaController;
use App\Http\Controllers\Admin\ModuleController;
use App\Http\Controllers\Admin\NotificationController;
use App\Http\Controllers\Admin\OperationBundleController;
use App\Http\Controllers\Admin\OperationController;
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
use Illuminate\Support\Facades\Route;

Route::prefix('admin/auth')->group(function () {
    Route::post('/login', [AdminAuthController::class, 'login']);

    // Protect using Sanctum auth bound to the 'admins' provider
    Route::middleware('auth:admin-api')->group(function () {
        Route::get('/me', [AdminAuthController::class, 'me']);
        Route::get('/permissions', [AdminAuthController::class, 'permissions']);
        Route::post('/logout', [AdminAuthController::class, 'logout']);
    });
});

// =====================================================================
// Admin Catalog API (Dashboard only — no public part yet)
// All routes are protected by the 'admin-api' Sanctum guard.
// =====================================================================
Route::prefix('admin')->middleware('auth:admin-api')->group(function () {

    // Reference data - Global permissions (no department context needed)
    Route::get('product-categories', [CategoryController::class, 'index'])
        ->middleware('can:categories.view');
    Route::post('product-categories', [CategoryController::class, 'store'])
        ->middleware('can:categories.create');
    Route::get('product-categories/{category}', [CategoryController::class, 'show'])
        ->middleware('can:categories.view');
    Route::put('product-categories/{category}', [CategoryController::class, 'update'])
        ->middleware('can:categories.edit');
    Route::delete('product-categories/{category}', [CategoryController::class, 'destroy'])
        ->middleware('can:categories.delete');

    Route::get('bundle-categories', [BundleCategoryController::class, 'index'])
        ->middleware('can:categories.view');
    Route::post('bundle-categories', [BundleCategoryController::class, 'store'])
        ->middleware('can:categories.create');
    Route::get('bundle-categories/{category}', [BundleCategoryController::class, 'show'])
        ->middleware('can:categories.view');
    Route::put('bundle-categories/{category}', [BundleCategoryController::class, 'update'])
        ->middleware('can:categories.edit');
    Route::delete('bundle-categories/{category}', [BundleCategoryController::class, 'destroy'])
        ->middleware('can:categories.delete');

    Route::get('product-brands', [BrandController::class, 'index'])
        ->middleware('can:brands.view');
    Route::post('product-brands', [BrandController::class, 'store'])
        ->middleware('can:brands.create');
    Route::get('product-brands/{brand}', [BrandController::class, 'show'])
        ->middleware('can:brands.view');
    Route::put('product-brands/{brand}', [BrandController::class, 'update'])
        ->middleware('can:brands.edit');
    Route::delete('product-brands/{brand}', [BrandController::class, 'destroy'])
        ->middleware('can:brands.delete');

    // Bundle Tags - Global lookup
    Route::get('bundle-tags', [BundleTagController::class, 'index'])
        ->middleware('can:tags.view');
    Route::post('bundle-tags', [BundleTagController::class, 'store'])
        ->middleware('can:tags.create');
    Route::get('bundle-tags/{tag}', [BundleTagController::class, 'show'])
        ->middleware('can:tags.view');
    Route::put('bundle-tags/{tag}', [BundleTagController::class, 'update'])
        ->middleware('can:tags.edit');
    Route::delete('bundle-tags/{tag}', [BundleTagController::class, 'destroy'])
        ->middleware('can:tags.delete');

    // Bundle Badges - Global lookup
    Route::get('bundle-badges', [BundleBadgeController::class, 'index'])
        ->middleware('can:badges.view');
    Route::post('bundle-badges', [BundleBadgeController::class, 'store'])
        ->middleware('can:badges.create');
    Route::get('bundle-badges/{badge}', [BundleBadgeController::class, 'show'])
        ->middleware('can:badges.view');
    Route::put('bundle-badges/{badge}', [BundleBadgeController::class, 'update'])
        ->middleware('can:badges.edit');
    Route::delete('bundle-badges/{badge}', [BundleBadgeController::class, 'destroy'])
        ->middleware('can:badges.delete');

    Route::get('unit-of-measures', [UnitOfMeasureController::class, 'index'])
        ->middleware('can:unit-of-measures.view');
    Route::post('unit-of-measures', [UnitOfMeasureController::class, 'store'])
        ->middleware('can:unit-of-measures.create');
    Route::get('unit-of-measures/{uom}', [UnitOfMeasureController::class, 'show'])
        ->middleware('can:unit-of-measures.view');
    Route::put('unit-of-measures/{uom}', [UnitOfMeasureController::class, 'update'])
        ->middleware('can:unit-of-measures.edit');
    Route::delete('unit-of-measures/{uom}', [UnitOfMeasureController::class, 'destroy'])
        ->middleware('can:unit-of-measures.delete');

    // Suppliers - Department-scoped
    // Taxonomies must be registered before {supplier} routes.
    Route::get('suppliers/work-areas', [SupplierWorkAreaController::class, 'index'])
        ->middleware('dept.permission:suppliers.view|supply.manager|supply.printed-manager|supply.officer|supply.printed-officer');
    Route::post('suppliers/work-areas', [SupplierWorkAreaController::class, 'store'])
        ->middleware('dept.permission:suppliers.edit|supply.manager|supply.printed-manager|supply.officer|supply.printed-officer');
    Route::put('suppliers/work-areas/{workArea}', [SupplierWorkAreaController::class, 'update'])
        ->middleware('dept.permission:suppliers.edit|supply.manager|supply.printed-manager');
    Route::delete('suppliers/work-areas/{workArea}', [SupplierWorkAreaController::class, 'destroy'])
        ->middleware('dept.permission:suppliers.edit|supply.manager|supply.printed-manager');

    Route::get('suppliers/categories', [SupplierCategoryController::class, 'index'])
        ->middleware('dept.permission:suppliers.view|supply.manager|supply.printed-manager|supply.officer|supply.printed-officer');
    Route::post('suppliers/categories', [SupplierCategoryController::class, 'store'])
        ->middleware('dept.permission:suppliers.edit|supply.manager|supply.printed-manager|supply.officer|supply.printed-officer');
    Route::put('suppliers/categories/{category}', [SupplierCategoryController::class, 'update'])
        ->middleware('dept.permission:suppliers.edit|supply.manager|supply.printed-manager');
    Route::delete('suppliers/categories/{category}', [SupplierCategoryController::class, 'destroy'])
        ->middleware('dept.permission:suppliers.edit|supply.manager|supply.printed-manager');

    // Supplier bulk import (must be registered before {supplier} routes)
    Route::get('suppliers/import/template', [SupplierImportController::class, 'template'])
        ->middleware('dept.permission:suppliers.create|supply.manager|supply.printed-manager|supply.officer|supply.printed-officer');
    Route::post('suppliers/import', [SupplierImportController::class, 'import'])
        ->middleware('dept.permission:suppliers.create|supply.manager|supply.printed-manager|supply.officer|supply.printed-officer');

    Route::apiResource('suppliers', SupplierController::class)
        ->middleware('dept.permission:suppliers.view|supply.manager|supply.printed-manager|supply.officer|supply.printed-officer'); // index, show
    Route::post('suppliers', [SupplierController::class, 'store'])
        ->middleware('dept.permission:suppliers.create|supply.manager|supply.printed-manager|supply.officer|supply.printed-officer');
    Route::put('suppliers/{supplier}', [SupplierController::class, 'update'])
        ->middleware('dept.permission:suppliers.edit|supply.manager|supply.printed-manager|supply.officer|supply.printed-officer');
    Route::delete('suppliers/{supplier}', [SupplierController::class, 'destroy'])
        ->middleware('dept.permission:suppliers.delete|supply.manager|supply.printed-manager');

    // Supplier phones
    Route::get('suppliers/{supplier}/phones', [SupplierPhoneController::class, 'index'])
        ->middleware('dept.permission:suppliers.view|supply.manager|supply.printed-manager|supply.officer|supply.printed-officer');
    Route::post('suppliers/{supplier}/phones', [SupplierPhoneController::class, 'store'])
        ->middleware('dept.permission:suppliers.edit|supply.manager|supply.printed-manager|supply.officer|supply.printed-officer');
    Route::put('suppliers/{supplier}/phones/{phone}', [SupplierPhoneController::class, 'update'])
        ->middleware('dept.permission:suppliers.edit|supply.manager|supply.printed-manager|supply.officer|supply.printed-officer');
    Route::delete('suppliers/{supplier}/phones/{phone}', [SupplierPhoneController::class, 'destroy'])
        ->middleware('dept.permission:suppliers.edit|supply.manager|supply.printed-manager');

    // Supplier bank accounts
    Route::get('suppliers/{supplier}/bank-accounts', [SupplierBankAccountController::class, 'index'])
        ->middleware('dept.permission:suppliers.view|supply.manager|supply.printed-manager|supply.officer|supply.printed-officer');
    Route::post('suppliers/{supplier}/bank-accounts', [SupplierBankAccountController::class, 'store'])
        ->middleware('dept.permission:suppliers.edit|supply.manager|supply.printed-manager|supply.officer|supply.printed-officer');
    Route::put('suppliers/{supplier}/bank-accounts/{account}', [SupplierBankAccountController::class, 'update'])
        ->middleware('dept.permission:suppliers.edit|supply.manager|supply.printed-manager|supply.officer|supply.printed-officer');
    Route::delete('suppliers/{supplier}/bank-accounts/{account}', [SupplierBankAccountController::class, 'destroy'])
        ->middleware('dept.permission:suppliers.edit|supply.manager|supply.printed-manager');

    // Supplier connected goods
    Route::get('suppliers/{supplier}/goods', [SupplierController::class, 'indexGoods'])
        ->middleware('dept.permission:suppliers.view|supply.manager|supply.printed-manager|supply.officer|supply.printed-officer');
    Route::post('suppliers/{supplier}/goods', [SupplierController::class, 'attachGoods'])
        ->middleware('dept.permission:suppliers.edit|supply.manager|supply.printed-manager|supply.officer|supply.printed-officer');
    Route::delete('suppliers/{supplier}/goods/{product}', [SupplierController::class, 'detachGood'])
        ->middleware('dept.permission:suppliers.edit|supply.manager|supply.printed-manager');

    // Full quote history of one connected product for this supplier.
    Route::get('suppliers/{supplier}/products/{product}', [SupplierController::class, 'productQuoteHistory'])
        ->middleware('dept.permission:suppliers.view|supply.manager|supply.printed-manager|supply.officer|supply.printed-officer');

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
    Route::post('media/upload', [MediaController::class, 'upload'])
        ->middleware('can:media.upload');
    Route::delete('media/{media}', [MediaController::class, 'destroy'])
        ->middleware('can:media.delete');

    // Colors - Global, non-hierarchical lookup
    Route::get('colors', [ColorController::class, 'index'])
        ->middleware('can:colors.view');
    Route::post('colors', [ColorController::class, 'store'])
        ->middleware('can:colors.create');
    Route::get('colors/{color}', [ColorController::class, 'show'])
        ->middleware('can:colors.view');
    Route::put('colors/{color}', [ColorController::class, 'update'])
        ->middleware('can:colors.edit');
    Route::delete('colors/{color}', [ColorController::class, 'destroy'])
        ->middleware('can:colors.delete');

    // Admins - Global (super-admin only typically)
    Route::get('admins', [AdminController::class, 'index'])
        ->middleware('dept.permission:admins.view|supply.manager|supply.printed-manager|supply.officer|supply.printed-officer');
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
        ->middleware('can:admins.roles.assign');
    Route::get('permissions', [PermissionController::class, 'index'])
        ->middleware('can:admins.roles.assign');
    Route::get('roles', [RoleController::class, 'index'])
        ->middleware('can:admins.roles.assign');
    Route::get('roles/{role}', [RoleController::class, 'show'])
        ->middleware('can:admins.roles.assign');
    Route::post('roles', [RoleController::class, 'store'])
        ->middleware('can:admins.roles.assign');
    Route::put('roles/{role}', [RoleController::class, 'update'])
        ->middleware('can:admins.roles.assign');
    Route::delete('roles/{role}', [RoleController::class, 'destroy'])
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
        Route::get('/', [ProductController::class, 'index'])
            ->middleware('dept.permission:products.view');
        Route::post('/', [ProductController::class, 'store'])
            ->middleware('dept.permission:products.create');
        Route::get('{product}', [ProductController::class, 'show'])
            ->middleware('dept.permission:products.view');
        Route::get('{product}/systematic-suppliers', [ProductController::class, 'systematicSuppliers'])
            ->middleware('dept.permission:products.view');
        Route::put('{product}', [ProductController::class, 'update'])
            ->middleware('dept.permission:products.edit');
        Route::delete('{product}', [ProductController::class, 'destroy'])
            ->middleware('dept.permission:products.delete');
        Route::post('{product}/archive', [ProductController::class, 'archive'])
            ->middleware('dept.permission:products.archive');
        Route::post('{product}/supplier-inquiry-preference', [ProductController::class, 'updateSupplierInquiryPreference'])
            ->middleware('dept.permission:products.supplier-inquiry.manage');
    });

    // Bundles - Department-scoped
    Route::prefix('bundles')->group(function () {
        Route::get('/', [BundleController::class, 'index'])
            ->middleware('dept.permission:bundles.view');
        Route::post('/', [BundleController::class, 'store'])
            ->middleware('dept.permission:bundles.create');
        // Variations-only options for the bundle product select field
        Route::get('product-options', [BundleController::class, 'productOptions'])
            ->middleware('dept.permission:bundles.view');
        Route::get('{bundle}', [BundleController::class, 'show'])
            ->middleware('dept.permission:bundles.view');
        Route::put('{bundle}', [BundleController::class, 'update'])
            ->middleware('dept.permission:bundles.edit');
        Route::delete('{bundle}', [BundleController::class, 'destroy'])
            ->middleware('dept.permission:bundles.delete');
        Route::post('{bundle}/archive', [BundleController::class, 'archive'])
            ->middleware('dept.permission:bundles.archive');

    });

    // Operations - Department-scoped
    Route::prefix('operations')->group(function () {
        Route::get('/', [OperationController::class, 'index'])
            ->middleware('dept.permission:operations.view');
        Route::post('/', [OperationController::class, 'store'])
            ->middleware('dept.permission:operations.create');
        Route::put('{operation}', [OperationController::class, 'update'])
            ->middleware('dept.permission:operations.edit');
        Route::delete('{operation}', [OperationController::class, 'destroy'])
            ->middleware('dept.permission:operations.delete');

        Route::get('groups', [OperationController::class, 'groups'])
            ->middleware('dept.permission:operations.groups.manage');
        Route::post('groups', [OperationController::class, 'storeGroup'])
            ->middleware('dept.permission:operations.groups.manage');
        Route::post('bulk-update-price', [OperationController::class, 'bulkUpdatePrice'])
            ->middleware('dept.permission:operations.pricing.bulk-update');
        Route::post('groups/{group}/deactivate', [OperationController::class, 'deactivateGroup'])
            ->middleware('dept.permission:operations.groups.manage');
    });

    // Operation / completion — bundle assembly time & extra fees
    Route::prefix('operation/bundles')->group(function () {
        Route::get('/', [OperationBundleController::class, 'index'])
            ->middleware('dept.permission:operations.view');
        Route::get('{bundle}', [OperationBundleController::class, 'show'])
            ->middleware('dept.permission:operations.view');
        Route::put('{bundle}', [OperationBundleController::class, 'update'])
            ->middleware('dept.permission:operations.edit');
    });

    // Inquiries - Department-scoped
    Route::prefix('inquiries')->group(function () {
        Route::get('/', [InquiryController::class, 'index'])
            ->middleware('dept.permission:inquiries.view|supply.manager|supply.printed-manager|supply.officer|supply.printed-officer');
        Route::get('{inquiry}', [InquiryController::class, 'show'])
            ->middleware('dept.permission:inquiries.view|supply.manager|supply.printed-manager|supply.officer|supply.printed-officer');
        Route::post('{inquiry}/suppliers', [InquiryController::class, 'assignSuppliers'])
            ->middleware('dept.permission:inquiries.edit|supply.manager|supply.printed-manager');
        Route::put('{inquiry}/suppliers/{supplier}/pricing', [InquiryController::class, 'savePricing'])
            ->middleware('dept.permission:inquiries.submit|supply.officer|supply.printed-officer');
        Route::post('{inquiry}/finalize-pricing', [InquiryController::class, 'finalizePricing'])
            ->middleware('dept.permission:inquiries.submit|supply.officer|supply.printed-officer');
        Route::post('{inquiry}/approve', [InquiryController::class, 'approve'])
            ->middleware('dept.permission:inquiries.edit|supply.manager|supply.printed-manager');
        Route::post('{inquiry}/reject-all', [InquiryController::class, 'rejectAll'])
            ->middleware('dept.permission:inquiries.edit|supply.manager|supply.printed-manager');
        Route::post('{inquiry}/cancel', [InquiryController::class, 'cancel'])
            ->middleware('dept.permission:inquiries.cancel|supply.manager|supply.printed-manager');
    });

    // Sale price inquiries (manual, 24h, inform-only)
    Route::prefix('sales')->group(function () {
        Route::get('products', [SalePriceInquiryController::class, 'products'])
            ->middleware('dept.permission:price-inquiries.view');
        Route::get('bundles', [SalePriceInquiryController::class, 'bundles'])
            ->middleware('dept.permission:sales.leads.negotiate');
        Route::get('price-inquiries', [SalePriceInquiryController::class, 'index'])
            ->middleware('dept.permission:price-inquiries.view');
        Route::get('products/{product}/price-history', [SalePriceInquiryController::class, 'priceHistory'])
            ->whereNumber('product')
            ->middleware('dept.permission:price-inquiries.view');
        Route::get('products/{product}', [SalePriceInquiryController::class, 'product'])
            ->whereNumber('product')
            ->middleware('dept.permission:price-inquiries.view');
        Route::post('price-inquiries', [SalePriceInquiryController::class, 'storeRequest'])
            ->middleware('dept.permission:price-inquiries.request');
        Route::get('price-inquiries/{priceInquiryRequest}', [SalePriceInquiryController::class, 'showRequest'])
            ->whereNumber('priceInquiryRequest')
            ->middleware('dept.permission:price-inquiries.view');
    });

    // Supply price inquiry queue
    Route::prefix('supply/price-inquiries')->group(function () {
        Route::get('/', [SupplyPriceInquiryController::class, 'index'])
            ->middleware('dept.permission:price-inquiries.view');
        Route::post('{priceInquiryRequest}/suppliers', [SupplyPriceInquiryController::class, 'attachSupplier'])
            ->whereNumber('priceInquiryRequest')
            ->middleware('dept.permission:price-inquiries.manage');
        Route::delete('{priceInquiryRequest}/suppliers/{supplier}', [SupplyPriceInquiryController::class, 'detachSupplier'])
            ->whereNumber('priceInquiryRequest')
            ->whereNumber('supplier')
            ->middleware('dept.permission:price-inquiries.manage');
        Route::put('{priceInquiryRequest}/suppliers/{supplier}', [SupplyPriceInquiryController::class, 'saveQuote'])
            ->whereNumber('priceInquiryRequest')
            ->whereNumber('supplier')
            ->middleware('dept.permission:price-inquiries.manage');
    });

    // Supplier lookup for inquiry assignment
    Route::get('supplier-bank', [InquiryController::class, 'supplierBank'])
        ->middleware('dept.permission:inquiries.view|supply.manager|supply.printed-manager');
    // Sale-side pricing (قیمت‌گذاری از سمت فروش)
    Route::prefix('sale-pricing')->group(function () {
        Route::get('products', [SalePricingController::class, 'products'])
            ->middleware('dept.permission:sale-pricing.view');
        Route::get('bundles', [SalePricingController::class, 'bundles'])
            ->middleware('dept.permission:sale-pricing.view');
        Route::get('bundles/{bundle}', [SalePricingController::class, 'showBundle'])
            ->middleware('dept.permission:sale-pricing.view');
    });

    Route::post('inquiries/{inquiry}/sale-price/preview', [SalePricingController::class, 'preview'])
        ->middleware('dept.permission:sale-pricing.view');
    Route::put('inquiries/{inquiry}/sale-price', [SalePricingController::class, 'save'])
        ->middleware('dept.permission:sale-pricing.edit');

    // Audit logs - read-only (append-only history)
    Route::prefix('audit-logs')->middleware('dept.permission:audit-logs.view')->group(function () {
        Route::get('/', [AuditLogController::class, 'index']);
        Route::get('export', [AuditLogController::class, 'export']);
        Route::get('{auditLog}', [AuditLogController::class, 'show']);
    });

    // Approval requests - read-only for now (decision endpoints come later)
    Route::prefix('approval-requests')->middleware('dept.permission:approvals.view|supply.manager|supply.printed-manager')->group(function () {
        Route::get('/', [ApprovalRequestController::class, 'index']);
        Route::get('{approvalRequest}', [ApprovalRequestController::class, 'show']);
        Route::post('{approvalRequest}/decide', [ApprovalRequestController::class, 'decide']);
    });

    // Rejection reasons - lookup list for approval steps (admin-managed)
    Route::prefix('rejection-reasons')->group(function () {
        Route::get('/', [RejectionReasonController::class, 'index'])
            ->middleware('dept.permission:approvals.view');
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
        Route::post('{notification}/seen', [NotificationController::class, 'markSeen']);
        Route::post('{notification}/read', [NotificationController::class, 'markRead']);
        Route::delete('{notification}', [NotificationController::class, 'destroy']);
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
    Route::get('states', [StateController::class, 'index'])
        ->middleware('dept.permission:crm.customers.view');
    Route::get('cities', [CityController::class, 'index'])
        ->middleware('dept.permission:crm.customers.view');

    // Customers
    Route::get('customer-rejection-reasons', [CustomerRejectionReasonController::class, 'index'])
        ->middleware('dept.permission:crm.customers.view');

    Route::prefix('customers')->group(function () {
        Route::get('/', [CustomerController::class, 'index'])
            ->middleware('dept.permission:crm.customers.view');
        Route::get('{customer}', [CustomerController::class, 'show'])
            ->middleware('dept.permission:crm.customers.view');
        Route::get('{customer}/profile', [CustomerController::class, 'profile'])
            ->middleware('dept.permission:crm.customers.view');
        Route::get('{customer}/purchases', [CustomerController::class, 'purchases'])
            ->middleware('dept.permission:crm.customers.view');
        Route::get('{customer}/purchases/export', [CustomerController::class, 'exportPurchases'])
            ->middleware('dept.permission:crm.customers.view');
        Route::get('{customer}/leads', [CustomerController::class, 'leads'])
            ->middleware('dept.permission:crm.customers.view');
        Route::get('{customer}/units-with-negotiator', [CustomerLeadController::class, 'unitsWithNegotiator'])
            ->middleware('dept.permission:crm.leads.view');
        Route::post('{customer}/leads', [CustomerLeadController::class, 'store'])
            ->middleware('dept.permission:crm.leads.create');
        Route::get('{customer}/scores', [CustomerController::class, 'scores'])
            ->middleware('dept.permission:crm.customers.view');
        Route::get('{customer}/notes', [CustomerNoteController::class, 'index'])
            ->middleware('dept.permission:crm.customers.view');
        Route::post('{customer}/notes', [CustomerNoteController::class, 'store'])
            ->middleware('dept.permission:crm.customers.edit');
        Route::put('{customer}/notes/{note}', [CustomerNoteController::class, 'update'])
            ->middleware('dept.permission:crm.customers.edit');
        Route::delete('{customer}/notes/{note}', [CustomerNoteController::class, 'destroy'])
            ->middleware('dept.permission:crm.customers.edit');
        Route::post('/', [CustomerController::class, 'store'])
            ->middleware('dept.permission:crm.customers.create');
        Route::put('{customer}', [CustomerController::class, 'update'])
            ->middleware('dept.permission:crm.customers.edit');
        Route::delete('{customer}', [CustomerController::class, 'destroy'])
            ->middleware('dept.permission:crm.customers.delete');
        Route::post('{customer}/activate', [CustomerController::class, 'activate'])
            ->middleware('dept.permission:crm.customers.edit');
        Route::post('{customer}/deactivate', [CustomerController::class, 'deactivate'])
            ->middleware('dept.permission:crm.customers.edit');
        Route::get('{customer}/assignments', [CustomerAssignmentController::class, 'index'])
            ->middleware('dept.permission:crm.customers.view');
        Route::get('{customer}/wallet', [CustomerWalletController::class, 'show'])
            ->middleware('dept.permission:crm.customers.view');
        Route::get('{customer}/wallet/transactions', [CustomerWalletController::class, 'transactions'])
            ->middleware('dept.permission:crm.customers.view');
    });

    // CRM — second leads
    Route::prefix('crm')->group(function () {
        Route::get('second-leads', [CrmSecondLeadController::class, 'index'])
            ->middleware('dept.permission:crm.leads.view');
        Route::get('second-leads/{lead}/brief', [CrmSecondLeadController::class, 'brief'])
            ->middleware('dept.permission:crm.leads.view');
        Route::post('second-leads/{lead}/evaluate', [CrmSecondLeadController::class, 'evaluate'])
            ->middleware('dept.permission:crm.leads.manage');
        Route::get('leads/my', [CrmLeadCartableController::class, 'index'])
            ->middleware('dept.permission:crm.leads.prospect');
    });

    // =====================================================================
    // Marketing - input sources
    // =====================================================================

    Route::prefix('input-sources')->group(function () {
        Route::get('/', [InputSourceController::class, 'index'])
            ->middleware('dept.permission:marketing.input-sources.view');
        Route::post('/', [InputSourceController::class, 'store'])
            ->middleware('dept.permission:marketing.input-sources.manage');
        Route::get('{inputSource}', [InputSourceController::class, 'show'])
            ->middleware('dept.permission:marketing.input-sources.view');
        Route::put('{inputSource}', [InputSourceController::class, 'update'])
            ->middleware('dept.permission:marketing.input-sources.manage');
        Route::delete('{inputSource}', [InputSourceController::class, 'destroy'])
            ->middleware('dept.permission:marketing.input-sources.manage');
    });

    // =====================================================================
    // Marketing - leads & showroom
    // =====================================================================

    Route::get('lead-rejection-reasons', [LeadRejectionReasonController::class, 'index'])
        ->middleware('dept.permission:marketing.leads.view');

    Route::prefix('leads')->group(function () {
        Route::get('/', [LeadController::class, 'index'])
            ->middleware('dept.permission:marketing.leads.view');
        Route::get('stats', [LeadController::class, 'stats'])
            ->middleware('dept.permission:marketing.leads.view');
        Route::get('pool-stats', [LeadController::class, 'poolStats'])
            ->middleware('dept.permission:marketing.leads.view');
        Route::get('my', [LeadController::class, 'myLeads'])
            ->middleware('dept.permission:marketing.leads.view');
        Route::post('request', [LeadController::class, 'requestLead'])
            ->middleware('dept.permission:marketing.leads.evaluate');
        Route::get('import/template', [LeadImportController::class, 'template'])
            ->middleware('dept.permission:marketing.leads.create');
        Route::post('import', [LeadImportController::class, 'import'])
            ->middleware('dept.permission:marketing.leads.create');
        Route::get('{lead}', [LeadController::class, 'show'])
            ->middleware('dept.permission:marketing.leads.view');
        Route::post('/', [LeadController::class, 'store'])
            ->middleware('dept.permission:marketing.leads.create');
        Route::put('{lead}', [LeadController::class, 'update'])
            ->middleware('dept.permission:marketing.leads.edit');
        Route::post('{lead}/advance', [LeadController::class, 'advance'])
            ->middleware('dept.permission:marketing.leads.edit');
        Route::get('{lead}/items', [LeadItemController::class, 'index'])
            ->middleware('dept.permission:sales.leads.negotiate');
        Route::get('{lead}/items/{item}', [LeadItemController::class, 'show'])
            ->middleware('dept.permission:sales.leads.negotiate');
        Route::post('{lead}/items', [LeadItemController::class, 'store'])
            ->middleware('dept.permission:sales.leads.negotiate');
        Route::put('{lead}/items/{item}', [LeadItemController::class, 'update'])
            ->middleware('dept.permission:sales.leads.negotiate');
        Route::delete('{lead}/items/{item}', [LeadItemController::class, 'destroy'])
            ->middleware('dept.permission:sales.leads.negotiate');
        Route::post('{lead}/items/proceed', [LeadItemController::class, 'proceed'])
            ->middleware('dept.permission:sales.leads.negotiate');
        Route::post('{lead}/items/{item}/sync-price-inquiries', [LeadItemController::class, 'sync'])
            ->middleware('dept.permission:sales.leads.negotiate');
        Route::delete('{lead}', [LeadController::class, 'destroy'])
            ->middleware('dept.permission:marketing.leads.delete');
        Route::post('{lead}/reject', [LeadController::class, 'reject'])
            ->middleware('dept.permission:marketing.leads.evaluate');
        Route::post('{lead}/revive', [LeadController::class, 'revive'])
            ->middleware('dept.permission:marketing.leads.edit');
        Route::post('{lead}/return-to-pool', [LeadController::class, 'returnToPool'])
            ->middleware('dept.permission:marketing.leads.edit');
        Route::post('{lead}/complete', [LeadController::class, 'complete'])
            ->middleware('dept.permission:marketing.leads.edit');
        Route::get('{lead}/final-info', [LeadController::class, 'finalInfo'])
            ->middleware('dept.permission:marketing.leads.view');
        Route::post('{lead}/schedule', [LeadController::class, 'scheduleLead'])
            ->middleware('dept.permission:marketing.leads.edit');
        Route::get('{lead}/schedule', [LeadController::class, 'schedule'])
            ->middleware('dept.permission:marketing.leads.view');
        Route::post('{lead}/invoice', [LeadController::class, 'invoice'])
            ->middleware('dept.permission:marketing.leads.edit');
        Route::get('{lead}/notes', [LeadController::class, 'notesIndex'])
            ->middleware('dept.permission:marketing.leads.view');
        Route::post('{lead}/notes', [LeadController::class, 'notesStore'])
            ->middleware('dept.permission:marketing.leads.edit');
    });

    Route::prefix('lead-categories')->group(function () {
        Route::get('/', [LeadCategoryController::class, 'index'])
            ->middleware('dept.permission:marketing.lead-categories.view');
        Route::post('/', [LeadCategoryController::class, 'store'])
            ->middleware('dept.permission:marketing.lead-categories.create');
        Route::put('{leadCategory}', [LeadCategoryController::class, 'update'])
            ->middleware('dept.permission:marketing.lead-categories.edit');
        Route::delete('{leadCategory}', [LeadCategoryController::class, 'destroy'])
            ->middleware('dept.permission:marketing.lead-categories.delete');
    });

    Route::prefix('data-entry-requests')->group(function () {
        Route::get('/', [DataEntryRequestController::class, 'index'])
            ->middleware('dept.permission:products.view');
        Route::get('{dataEntryRequest}', [DataEntryRequestController::class, 'show'])
            ->middleware('dept.permission:products.view');
        Route::post('{dataEntryRequest}/assign', [DataEntryRequestController::class, 'assign'])
            ->middleware('dept.permission:products.create');
        Route::post('{dataEntryRequest}/cancel', [DataEntryRequestController::class, 'cancel'])
            ->middleware('dept.permission:products.create');
    });

    Route::prefix('showroom-slots')->group(function () {
        Route::get('availability', [ShowroomSlotController::class, 'availability'])
            ->middleware('dept.permission:marketing.showroom.view');
        Route::get('/', [ShowroomSlotController::class, 'index'])
            ->middleware('dept.permission:marketing.showroom.view');
        Route::post('/', [ShowroomSlotController::class, 'store'])
            ->middleware('dept.permission:marketing.showroom.manage');
        Route::put('{showroomSlot}', [ShowroomSlotController::class, 'update'])
            ->middleware('dept.permission:marketing.showroom.manage');
        Route::delete('{showroomSlot}', [ShowroomSlotController::class, 'destroy'])
            ->middleware('dept.permission:marketing.showroom.manage');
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

    Route::post('sales/request', [LeadController::class, 'requestSalesLead'])
        ->middleware('dept.permission:sales.input-requests.manage');

    Route::post('sales/leads/{lead}/final-info', [LeadController::class, 'updateSalesFinalInfo'])
        ->middleware('dept.permission:sales.input-requests.manage');

    Route::post('sales/leads/{lead}/products', [LeadController::class, 'updateSalesProducts'])
        ->middleware('dept.permission:sales.input-requests.manage');

    Route::post('sales/leads/{lead}/finalize', [LeadController::class, 'finalizeSalesLead'])
        ->middleware('dept.permission:sales.input-requests.manage');

    Route::post('sales/leads/{lead}/reject', [LeadController::class, 'rejectSalesLead'])
        ->middleware('dept.permission:sales.input-requests.manage');

    Route::prefix('input-requests')->group(function () {
        Route::get('/', [InputRequestController::class, 'index'])
            ->middleware('dept.permission:marketing.leads.view');
        Route::get('{lead}', [InputRequestController::class, 'show'])
            ->middleware('dept.permission:marketing.leads.view');
        Route::post('{lead}/approve', [InputRequestController::class, 'approve'])
            ->middleware('dept.permission:marketing.leads.evaluate');
        Route::post('{lead}/reject', [InputRequestController::class, 'reject'])
            ->middleware('dept.permission:marketing.leads.evaluate');
    });

    // Pre-invoices (sales department) — admin builds the cart and enters the
    // lead's one-time pre-invoice code at checkout.
    Route::prefix('pre-invoices')->group(function () {
        // Literal routes must be registered before the {invoice} binding.
        Route::get('lead', [PreInvoiceController::class, 'resolveLead'])
            ->middleware('dept.permission:sales.pre-invoices.manage');
        Route::get('bank-accounts', [PreInvoiceController::class, 'bankAccounts'])
            ->middleware('dept.permission:sales.pre-invoices.manage');
        Route::post('preview', [PreInvoiceController::class, 'preview'])
            ->middleware('dept.permission:sales.pre-invoices.manage');
        Route::get('/', [PreInvoiceController::class, 'index'])
            ->middleware('dept.permission:sales.pre-invoices.manage');
        Route::post('/', [PreInvoiceController::class, 'store'])
            ->middleware('dept.permission:sales.pre-invoices.manage');
        Route::post('{invoice}/status', [PreInvoiceController::class, 'transitionStatus'])
            ->middleware('dept.permission:sales.pre-invoices.manage');
        Route::post('{invoice}/payments', [PreInvoiceController::class, 'addPayment'])
            ->middleware('dept.permission:sales.pre-invoices.manage');
        Route::post('{invoice}/credits', [SaleCreditController::class, 'store'])
            ->middleware('dept.permission:sales.credits.manage');
        Route::get('{invoice}/commitment-form', [PreInvoiceController::class, 'commitmentForm'])
            ->middleware('dept.permission:sales.pre-invoices.manage');
        Route::get('{invoice}/pdf', [PreInvoiceController::class, 'invoicePdf'])
            ->middleware('dept.permission:sales.pre-invoices.manage');
        Route::post('{invoice}/sla', [PreInvoiceController::class, 'uploadSla'])
            ->middleware('dept.permission:sales.pre-invoices.manage');
        Route::post('{invoice}/cancel', [PreInvoiceController::class, 'cancel'])
            ->middleware('dept.permission:sales.pre-invoices.manage');
        Route::get('{invoice}', [PreInvoiceController::class, 'show'])
            ->middleware('dept.permission:sales.pre-invoices.manage');
    });

    Route::prefix('credits')->group(function () {
        Route::get('{credit}', [SaleCreditController::class, 'show'])
            ->middleware('dept.permission:sales.credits.view');
        Route::post('{credit}/customer', [SaleCreditController::class, 'confirmCustomer'])
            ->middleware('dept.permission:sales.credits.manage');
        Route::post('{credit}/document', [SaleCreditController::class, 'uploadDocument'])
            ->middleware('dept.permission:sales.credits.manage');
        Route::post('{credit}/consume', [SaleCreditController::class, 'consume'])
            ->middleware('dept.permission:sales.credits.manage');
        Route::post('{credit}/cancel', [SaleCreditController::class, 'cancel'])
            ->middleware('dept.permission:sales.credits.manage');
    });

    // Finance — payment approval queue for pre-invoices.
    Route::prefix('finance/pre-invoices')->group(function () {
        Route::get('/', [FinancePreInvoiceController::class, 'index'])
            ->middleware('dept.permission:finance.pre-invoices.view');
        Route::get('cancellation-requests', [FinancePreInvoiceController::class, 'cancellationRequests'])
            ->middleware('dept.permission:finance.pre-invoices.view');
        Route::get('cancellation-requests/{cancellationRequest}', [FinancePreInvoiceController::class, 'cancellationRequestDetail'])
            ->middleware('dept.permission:finance.pre-invoices.view');
        Route::post('cancellation-requests/{cancellationRequest}/approve', [FinancePreInvoiceController::class, 'approveCancellation'])
            ->middleware('dept.permission:finance.pre-invoices.approve');
        Route::post('cancellation-requests/{cancellationRequest}/reject', [FinancePreInvoiceController::class, 'rejectCancellation'])
            ->middleware('dept.permission:finance.pre-invoices.approve');
        Route::get('{invoice}', [FinancePreInvoiceController::class, 'show'])
            ->middleware('dept.permission:finance.pre-invoices.view');
        Route::post('{invoice}/payments/{payment}/approve', [FinancePreInvoiceController::class, 'approve'])
            ->middleware('dept.permission:finance.pre-invoices.approve');
        Route::post('{invoice}/payments/{payment}/reject', [FinancePreInvoiceController::class, 'reject'])
            ->middleware('dept.permission:finance.pre-invoices.approve');
        // Invoice-level approve/reject (no pending payment, e.g. cash-only orders).
        Route::post('{invoice}/approve', [FinancePreInvoiceController::class, 'approveInvoice'])
            ->middleware('dept.permission:finance.pre-invoices.approve');
        Route::post('{invoice}/reject', [FinancePreInvoiceController::class, 'rejectInvoice'])
            ->middleware('dept.permission:finance.pre-invoices.approve');
    });

    Route::prefix('finance/customer-debts')->group(function () {
        Route::get('/', [FinanceCustomerDebtController::class, 'index'])
            ->middleware('dept.permission:finance.payments.view');
        Route::get('{customer}', [FinanceCustomerDebtController::class, 'show'])
            ->middleware('dept.permission:finance.payments.view');
    });

    Route::prefix('finance/coupon-budgets')->group(function () {
        Route::get('/', [FinanceCouponBudgetController::class, 'index'])
            ->middleware('dept.permission:finance.coupons.view');
        Route::post('/', [FinanceCouponBudgetController::class, 'store'])
            ->middleware('dept.permission:finance.coupons.manage');
        Route::get('summary', [FinanceCouponBudgetController::class, 'summary'])
            ->middleware('dept.permission:finance.coupons.view');
        Route::get('ledger', [FinanceCouponBudgetController::class, 'ledger'])
            ->middleware('dept.permission:finance.coupons.view');
        Route::get('yearly', [FinanceCouponBudgetController::class, 'yearly'])
            ->middleware('dept.permission:finance.coupons.view');
        Route::get('quarterly', [FinanceCouponBudgetController::class, 'quarterly'])
            ->middleware('dept.permission:finance.coupons.view');
        Route::get('customers', [FinanceCouponBudgetController::class, 'customers'])
            ->middleware('dept.permission:finance.coupons.view');
        Route::put('{couponBudget}/close', [FinanceCouponBudgetController::class, 'close'])
            ->middleware('dept.permission:finance.coupons.manage');
    });

    Route::prefix('finance/credits')->group(function () {
        Route::get('/', [FinanceCreditController::class, 'index'])
            ->middleware('dept.permission:finance.credits.view');
        Route::get('rejection-reasons', [FinanceCreditController::class, 'rejectionReasons'])
            ->middleware('dept.permission:finance.credits.view');
        Route::get('{credit}', [FinanceCreditController::class, 'show'])
            ->middleware('dept.permission:finance.credits.view');
        Route::post('{credit}/approve', [FinanceCreditController::class, 'approve'])
            ->middleware('dept.permission:finance.credits.approve');
        Route::post('{credit}/reject', [FinanceCreditController::class, 'reject'])
            ->middleware('dept.permission:finance.credits.approve');
    });

    Route::prefix('finance/payments')->group(function () {
        Route::get('/', [FinancePaymentController::class, 'index'])
            ->middleware('dept.permission:finance.payments.view');
        Route::post('{payment}/pay', [FinancePaymentController::class, 'pay'])
            ->middleware('dept.permission:finance.payments.pay');
        Route::post('{payment}/mark-paid', [FinancePaymentController::class, 'markPaid'])
            ->middleware('dept.permission:finance.payments.pay');
        Route::post('{payment}/mark-bounced', [FinancePaymentController::class, 'markBounced'])
            ->middleware('dept.permission:finance.payments.pay');
        Route::post('{payment}/mark-overdue', [FinancePaymentController::class, 'markOverdue'])
            ->middleware('dept.permission:finance.payments.pay');
        Route::post('{payment}/extend', [FinancePaymentController::class, 'extend'])
            ->middleware('dept.permission:finance.payments.pay');
    });

    Route::prefix('finance/supply-order-payment-requests')->group(function () {
        Route::get('/', [FinanceSupplyOrderPaymentRequestController::class, 'index'])
            ->middleware('dept.permission:finance.supply-orders.view');
        Route::get('mismatch-types', [FinanceSupplyOrderPaymentRequestController::class, 'mismatchTypes'])
            ->middleware('dept.permission:finance.supply-orders.view');
        Route::get('{supplyOrderRequest}', [FinanceSupplyOrderPaymentRequestController::class, 'show'])
            ->middleware('dept.permission:finance.supply-orders.view');
        Route::post('{supplyOrderRequest}/payment-orders', [FinanceSupplyOrderPaymentRequestController::class, 'paymentOrders'])
            ->middleware('dept.permission:finance.supply-orders.approve');
        Route::post('{supplyOrderRequest}/reject', [FinanceSupplyOrderPaymentRequestController::class, 'reject'])
            ->middleware('dept.permission:finance.supply-orders.approve');
    });

    Route::get('finance/supply-order-payment-orders', [FinanceSupplyOrderPaymentRequestController::class, 'paymentOrderIndex'])
        ->middleware('dept.permission:finance.supply-orders.view');
    Route::get('finance/supply-order-payment-orders/{paymentOrder}', [FinanceSupplyOrderPaymentRequestController::class, 'paymentOrderShow'])
        ->middleware('dept.permission:finance.supply-orders.view');
    Route::post('finance/supply-order-payment-orders/{paymentOrder}/pay', [FinanceSupplyOrderPaymentRequestController::class, 'payOrder'])
        ->middleware('dept.permission:finance.supply-orders.approve');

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
            ->middleware('dept.permission:sales.coupons.manage');
    });

    // Design operations — one project per invoice item.
    Route::prefix('design-projects')->group(function () {
        Route::get('/', [DesignProjectController::class, 'index'])
            ->middleware('dept.permission:design.projects.view');
        Route::get('{project}', [DesignProjectController::class, 'show'])
            ->middleware('dept.permission:design.projects.view');
        Route::get('{project}/files/{media}', [DesignProjectController::class, 'file'])
            ->middleware('dept.permission:design.projects.view');
        Route::put('{project}/items/{item}', [DesignProjectController::class, 'updateItem'])
            ->middleware('dept.permission:design.projects.manage');
        Route::post('{project}/parts/{part}/approve', [DesignProjectController::class, 'approvePart'])
            ->middleware('dept.permission:design.projects.manage');
        Route::put('{project}/final-brief', [DesignProjectController::class, 'updateFinalBrief'])
            ->middleware('dept.permission:design.projects.manage');
    });

    // =====================================================================
    // Production & Warehouse
    // =====================================================================

    Route::get('production/config', [ProductionConfigController::class, 'show'])
        ->middleware('dept.permission:production.slots.view');

    Route::get('production/monitoring', [ProductionMonitoringController::class, 'show'])
        ->middleware('dept.permission:production.batches.view');

    Route::get('production/finalized-batches', [ProductionFinalizedBatchController::class, 'index'])
        ->middleware('dept.permission:production.batches.view');

    Route::get('production/stop-reasons', [ProductionConfigController::class, 'stopReasons'])
        ->middleware('dept.permission:production.batches.view');

    Route::get('production/stops/active', [ProductionStopController::class, 'active'])
        ->middleware('dept.permission:production.batches.view');

    Route::post('production/stop', [ProductionStopController::class, 'stop'])
        ->middleware('dept.permission:production.batches.manage');

    Route::post('production-stops/{productionStop}/resume', [ProductionStopController::class, 'resume'])
        ->middleware('dept.permission:production.batches.manage');

    Route::get('warehouse/supply-orders', [SupplyOrderController::class, 'warehouseIncoming'])
        ->middleware('dept.permission:production.supply-orders.view');

    Route::prefix('warehouses')->group(function () {
        Route::get('/', [WarehouseController::class, 'index'])
            ->middleware('dept.permission:production.warehouses.view');
        Route::post('/', [WarehouseController::class, 'store'])
            ->middleware('dept.permission:production.warehouses.manage');
        Route::get('{warehouse}', [WarehouseController::class, 'show'])
            ->middleware('dept.permission:production.warehouses.view');
        Route::put('{warehouse}', [WarehouseController::class, 'update'])
            ->middleware('dept.permission:production.warehouses.manage');
        Route::delete('{warehouse}', [WarehouseController::class, 'destroy'])
            ->middleware('dept.permission:production.warehouses.manage');

        // Warehouse users (assigned admins)
        Route::get('{warehouse}/users', [WarehouseUserController::class, 'index'])
            ->middleware('dept.permission:production.warehouses.view');
        Route::post('{warehouse}/users', [WarehouseUserController::class, 'store'])
            ->middleware('dept.permission:production.warehouses.manage');
        Route::delete('{warehouse}/users/{admin}', [WarehouseUserController::class, 'destroy'])
            ->middleware('dept.permission:production.warehouses.manage');
    });

    Route::prefix('warehouse-stock')->group(function () {
        Route::get('/', [WarehouseStockController::class, 'index'])
            ->middleware('dept.permission:production.warehouses.view');
        Route::post('adjust', [WarehouseStockController::class, 'adjust'])
            ->middleware('dept.permission:production.warehouses.manage');
    });

    Route::prefix('supply-orders')->group(function () {
        Route::get('/', [SupplyOrderController::class, 'index'])
            ->middleware('dept.permission:production.supply-orders.view|supply.manager|supply.printed-manager|supply.officer|supply.printed-officer');
        Route::post('/', [SupplyOrderController::class, 'store'])
            ->middleware('dept.permission:production.supply-orders.manage|supply.manager|supply.printed-manager|supply.officer|supply.printed-officer');
        Route::get('{supplyOrder}', [SupplyOrderController::class, 'show'])
            ->middleware('dept.permission:production.supply-orders.view|supply.manager|supply.printed-manager|supply.officer|supply.printed-officer');
        Route::put('{supplyOrder}', [SupplyOrderController::class, 'update'])
            ->middleware('dept.permission:production.supply-orders.manage|supply.manager|supply.printed-manager|supply.officer|supply.printed-officer');
        Route::post('{supplyOrder}/stages/{stage}', [SupplyOrderController::class, 'updateStage'])
            ->middleware('dept.permission:production.supply-orders.manage|supply.manager|supply.printed-manager|supply.officer|supply.printed-officer');
        Route::post('{supplyOrder}/stages/{stage}/reject', [SupplyOrderController::class, 'rejectStage'])
            ->middleware('dept.permission:production.supply-orders.manage|supply.manager|supply.printed-manager|supply.officer|supply.printed-officer');
        // Supplier accept + request (invoice + amount), finance approve/reject + pay.
        Route::post('{supplyOrder}/accept', [SupplyOrderController::class, 'accept'])
            ->middleware('dept.permission:production.supply-orders.manage|supply.manager|supply.printed-manager|supply.officer|supply.printed-officer');
        Route::patch('{supplyOrder}/payment-requirement', [SupplyOrderController::class, 'setFinanceRequirement'])
            ->middleware('dept.permission:production.supply-orders.manage|supply.manager|supply.printed-manager|supply.officer|supply.printed-officer');
        Route::post('{supplyOrder}/payment-requests', [SupplyOrderController::class, 'createPaymentRequest'])
            ->middleware('dept.permission:production.supply-orders.manage|supply.manager|supply.printed-manager|supply.officer|supply.printed-officer');
        Route::put('{supplyOrder}/payment-requests/{supplyOrderRequest}/receipt', [SupplyOrderController::class, 'updatePaymentRequestReceipt'])
            ->middleware('dept.permission:production.supply-orders.manage|supply.manager|supply.printed-manager|supply.officer|supply.printed-officer');
        Route::post('{supplyOrder}/requests', [SupplyOrderController::class, 'submitRequest'])
            ->middleware('dept.permission:production.supply-orders.manage|supply.manager|supply.printed-manager|supply.officer|supply.printed-officer');
        Route::post('{supplyOrder}/requests/{supplyOrderRequest}/approve', [SupplyOrderController::class, 'approveRequest'])
            ->middleware('dept.permission:production.supply-orders.manage|supply.manager|supply.printed-manager|supply.officer|supply.printed-officer');
        Route::post('{supplyOrder}/requests/{supplyOrderRequest}/reject', [SupplyOrderController::class, 'rejectRequest'])
            ->middleware('dept.permission:production.supply-orders.manage|supply.manager|supply.printed-manager|supply.officer|supply.printed-officer');
        Route::post('{supplyOrder}/payments', [SupplyOrderController::class, 'recordPayment'])
            ->middleware('dept.permission:production.supply-orders.manage|supply.manager|supply.printed-manager|supply.officer|supply.printed-officer');
        Route::post('{supplyOrder}/payment-orders/{paymentOrder}/approve', [SupplyOrderController::class, 'approvePaymentOrder'])
            ->middleware('dept.permission:production.supply-orders.manage|supply.manager|supply.printed-manager|supply.officer|supply.printed-officer');
        Route::post('{supplyOrder}/payment-orders/{paymentOrder}/reject', [SupplyOrderController::class, 'rejectPaymentOrder'])
            ->middleware('dept.permission:production.supply-orders.manage|supply.manager|supply.printed-manager|supply.officer|supply.printed-officer');
        Route::post('{supplyOrder}/cancel', [SupplyOrderController::class, 'cancel'])
            ->middleware('dept.permission:production.supply-orders.manage|supply.manager|supply.printed-manager|supply.officer|supply.printed-officer');
        Route::post('{supplyOrder}/delivery-date', [SupplyOrderController::class, 'setDeliveryDate'])
            ->middleware('dept.permission:production.supply-orders.manage|supply.manager|supply.printed-manager|supply.officer|supply.printed-officer');
        Route::post('{supplyOrder}/delay', [SupplyOrderController::class, 'delay'])
            ->middleware('dept.permission:production.supply-orders.manage|supply.manager|supply.printed-manager|supply.officer|supply.printed-officer');
        Route::post('{supplyOrder}/warehouse-approve', [SupplyOrderController::class, 'warehouseApprove'])
            ->middleware('dept.permission:production.supply-orders.manage');
        Route::post('{supplyOrder}/decide-issue', [SupplyOrderController::class, 'decideIssue'])
            ->middleware('dept.permission:production.supply-orders.manage|supply.manager|supply.printed-manager|supply.officer|supply.printed-officer');
        Route::post('{supplyOrder}/operation-decision', [OperationDecisionController::class, 'storeForSupplyOrder'])
            ->middleware('dept.permission:production.supply-orders.manage');
        Route::get('{supplyOrder}/operation-shifts', [OperationDecisionController::class, 'shiftsForSupplyOrder'])
            ->middleware('dept.permission:production.supply-orders.view');
        Route::post('{supplyOrder}/delayed-receipt', [SupplyOrderController::class, 'updateDelayedReceipt'])
            ->middleware('dept.permission:production.supply-orders.manage|supply.manager|supply.printed-manager|supply.officer|supply.printed-officer');
        // Supplier two-step approval: design review, then the supply line.
        Route::post('{supplyOrder}/components/{component}/design-approve', [SupplyOrderController::class, 'approveDesign'])
            ->middleware('dept.permission:production.supply-orders.manage|supply.manager|supply.printed-manager|supply.officer|supply.printed-officer');
        Route::post('{supplyOrder}/components/{component}/approve', [SupplyOrderController::class, 'approve'])
            ->middleware('dept.permission:production.supply-orders.manage|supply.manager|supply.printed-manager|supply.officer|supply.printed-officer');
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
            ->middleware('dept.permission:production.batches.view');
        Route::get('{productionBatch}', [ProductionBatchController::class, 'show'])
            ->middleware('dept.permission:production.batches.view');
        Route::get('{productionBatch}/barcodes', [ProductionBatchController::class, 'barcodes'])
            ->middleware('dept.permission:production.batches.view');
        Route::post('{productionBatch}/line', [ProductionBatchController::class, 'assignLine'])
            ->middleware('dept.permission:production.batches.manage');
        Route::post('{productionBatch}/start', [ProductionBatchController::class, 'start'])
            ->middleware('dept.permission:production.batches.manage');
        Route::post('{productionBatch}/split', [ProductionBatchController::class, 'split'])
            ->middleware('dept.permission:production.batches.manage');
        Route::post('{productionBatch}/approve-items', [ProductionBatchController::class, 'approveItems'])
            ->middleware('dept.permission:production.batches.manage');
        Route::post('{productionBatch}/scrap', [ProductionBatchController::class, 'scrap'])
            ->middleware('dept.permission:production.batches.manage');
        Route::post('{productionBatch}/scraps', [ProductionBatchController::class, 'scraps'])
            ->middleware('dept.permission:production.batches.manage');
        Route::post('{productionBatch}/operation-decision', [OperationDecisionController::class, 'storeForProductionBatch'])
            ->middleware('dept.permission:production.batches.manage');
        Route::get('{productionBatch}/operation-shifts', [OperationDecisionController::class, 'shiftsForProductionBatch'])
            ->middleware('dept.permission:production.batches.view');
        Route::post('{productionBatch}/qc-scan', [ProductionBatchController::class, 'scanQc'])
            ->middleware('dept.permission:production.batches.manage');
        // TEMP: mark all units as QC-passed for testing. Remove before production.
        Route::post('{productionBatch}/qc-scan-all', [ProductionBatchController::class, 'scanQcAll'])
            ->middleware('dept.permission:production.batches.manage');
        Route::post('{productionBatch}/complete', [ProductionBatchController::class, 'complete'])
            ->middleware('dept.permission:production.batches.manage');
        Route::post('{productionBatch}/send-to-delivery', [ProductionBatchController::class, 'sendToDelivery'])
            ->middleware('dept.permission:production.batches.manage');
    });

    Route::get('operation-decisions', [OperationDecisionController::class, 'index'])
        ->middleware('dept.permission:production.supply-orders.view');

    Route::prefix('production-scrap-requests')->group(function () {
        Route::get('/', [ProductionScrapRequestController::class, 'index'])
            ->middleware('dept.permission:production.warehouses.view');
        Route::get('{scrapRequest}', [ProductionScrapRequestController::class, 'show'])
            ->middleware('dept.permission:production.warehouses.view');
        Route::post('{scrapRequest}/resolve', [ProductionScrapRequestController::class, 'resolve'])
            ->middleware('dept.permission:production.warehouses.manage');
    });

    Route::post('production-units/{productionUnit}/status', [ProductionBatchController::class, 'updateUnit'])
        ->middleware('dept.permission:production.batches.manage');

    Route::prefix('deliveries')->group(function () {
        Route::get('/', [DeliveryController::class, 'index'])
            ->middleware('dept.permission:production.batches.view');
        Route::get('{invoice}', [DeliveryController::class, 'show'])
            ->middleware('dept.permission:production.batches.view');
        Route::post('{invoice}', [DeliveryController::class, 'store'])
            ->middleware('dept.permission:production.batches.manage');

        Route::get('{invoice}/qualification', [OrderQualificationController::class, 'show'])
            ->middleware('dept.permission:production.batches.view');
        Route::post('{invoice}/qualification', [OrderQualificationController::class, 'store'])
            ->middleware('dept.permission:production.batches.manage');
    });

    Route::prefix('sales-meetings')->group(function () {
        Route::get('/', [SalesMeetingController::class, 'index'])
            ->middleware('dept.permission:sales.meetings.view');
        Route::get('stats', [SalesMeetingController::class, 'stats'])
            ->middleware('dept.permission:sales.meetings.view');
        Route::get('my', [SalesMeetingController::class, 'myMeetings'])
            ->middleware('dept.permission:sales.meetings.view');
        Route::post('{salesMeeting}/no-show', [SalesMeetingController::class, 'noShow'])
            ->middleware('dept.permission:sales.meetings.manage');
    });
});
