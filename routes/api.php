<?php

use App\Http\Controllers\Admin\AdminController;
use App\Http\Controllers\Admin\AdminPermissionController;
use App\Http\Controllers\Admin\ApprovalRequestController;
use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\BrandController;
use App\Http\Controllers\Admin\BundleBadgeController;
use App\Http\Controllers\Admin\BundleCategoryController;
use App\Http\Controllers\Admin\BundleController;
use App\Http\Controllers\Admin\BundleTagController;
use App\Http\Controllers\Admin\CategoryController;
use App\Http\Controllers\Admin\ColorController;
use App\Http\Controllers\Admin\DepartmentController;
use App\Http\Controllers\Admin\ExtraFeeController;
use App\Http\Controllers\Admin\InquiryController;
use App\Http\Controllers\Admin\MediaController;
use App\Http\Controllers\Admin\NotificationController;
use App\Http\Controllers\Admin\OperationController;
use App\Http\Controllers\Admin\PermissionController;
use App\Http\Controllers\Admin\ProductBadgeController;
use App\Http\Controllers\Admin\ProductController;
use App\Http\Controllers\Admin\ProductTagController;
use App\Http\Controllers\Admin\RejectionReasonController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\SupplierController;
use App\Http\Controllers\Admin\SupplierWorkAreaController;
use App\Http\Controllers\Admin\UnitOfMeasureController;
use App\Http\Controllers\AdminAuthController;
use Illuminate\Support\Facades\Route;

Route::prefix('admin/auth')->group(function () {
    Route::post('/login', [AdminAuthController::class, 'login']);

    // Protect using Sanctum auth bound to the 'admins' provider
    Route::middleware('auth:admin-api')->group(function () {
        Route::get('/me', [AdminAuthController::class, 'me']);
        Route::post('/logout', [AdminAuthController::class, 'logout']);
    });
});

// =====================================================================
// Admin Catalog API (Dashboard only — no public part yet)
// All routes are protected by the 'admin-api' Sanctum guard.
// =====================================================================
Route::prefix('admin')->middleware('auth:admin-api')->group(function () {

    // Reference data - Global permissions (no department context needed)
    Route::apiResource('product-categories', CategoryController::class)->except(['show'])
        ->middleware('can:categories.view'); // index
    Route::post('product-categories', [CategoryController::class, 'store'])
        ->middleware('can:categories.create');
    Route::put('product-categories/{category}', [CategoryController::class, 'update'])
        ->middleware('can:categories.edit');
    Route::delete('product-categories/{category}', [CategoryController::class, 'destroy'])
        ->middleware('can:categories.delete');

    Route::apiResource('bundle-categories', BundleCategoryController::class)->only(['index'])
        ->middleware('can:categories.view');
    Route::post('bundle-categories', [BundleCategoryController::class, 'store'])
        ->middleware('can:categories.create');
    Route::put('bundle-categories/{category}', [BundleCategoryController::class, 'update'])
        ->middleware('can:categories.edit');
    Route::delete('bundle-categories/{category}', [BundleCategoryController::class, 'destroy'])
        ->middleware('can:categories.delete');

    Route::apiResource('product-brands', BrandController::class)->except(['show'])->parameters(['product-brands' => 'brand'])
        ->middleware('can:brands.view');
    Route::post('product-brands', [BrandController::class, 'store'])
        ->middleware('can:brands.create');
    Route::put('product-brands/{brand}', [BrandController::class, 'update'])
        ->middleware('can:brands.edit');
    Route::delete('product-brands/{brand}', [BrandController::class, 'destroy'])
        ->middleware('can:brands.delete');

    // Product Tags - Global lookup
    Route::get('product-tags', [ProductTagController::class, 'index'])
        ->middleware('can:tags.view');
    Route::post('product-tags', [ProductTagController::class, 'store'])
        ->middleware('can:tags.create');
    Route::put('product-tags/{tag}', [ProductTagController::class, 'update'])
        ->middleware('can:tags.edit');
    Route::delete('product-tags/{tag}', [ProductTagController::class, 'destroy'])
        ->middleware('can:tags.delete');

    // Bundle Tags - Global lookup
    Route::get('bundle-tags', [BundleTagController::class, 'index'])
        ->middleware('can:tags.view');
    Route::post('bundle-tags', [BundleTagController::class, 'store'])
        ->middleware('can:tags.create');
    Route::put('bundle-tags/{tag}', [BundleTagController::class, 'update'])
        ->middleware('can:tags.edit');
    Route::delete('bundle-tags/{tag}', [BundleTagController::class, 'destroy'])
        ->middleware('can:tags.delete');

    // Product Badges - Global lookup
    Route::get('product-badges', [ProductBadgeController::class, 'index'])
        ->middleware('can:badges.view');
    Route::post('product-badges', [ProductBadgeController::class, 'store'])
        ->middleware('can:badges.create');
    Route::put('product-badges/{badge}', [ProductBadgeController::class, 'update'])
        ->middleware('can:badges.edit');
    Route::delete('product-badges/{badge}', [ProductBadgeController::class, 'destroy'])
        ->middleware('can:badges.delete');

    // Bundle Badges - Global lookup
    Route::get('bundle-badges', [BundleBadgeController::class, 'index'])
        ->middleware('can:badges.view');
    Route::post('bundle-badges', [BundleBadgeController::class, 'store'])
        ->middleware('can:badges.create');
    Route::put('bundle-badges/{badge}', [BundleBadgeController::class, 'update'])
        ->middleware('can:badges.edit');
    Route::delete('bundle-badges/{badge}', [BundleBadgeController::class, 'destroy'])
        ->middleware('can:badges.delete');

    Route::get('unit-of-measures', [UnitOfMeasureController::class, 'index'])
        ->middleware('can:unit-of-measures.view');
    Route::post('unit-of-measures', [UnitOfMeasureController::class, 'store'])
        ->middleware('can:unit-of-measures.create');
    Route::put('unit-of-measures/{uom}', [UnitOfMeasureController::class, 'update'])
        ->middleware('can:unit-of-measures.edit');
    Route::delete('unit-of-measures/{uom}', [UnitOfMeasureController::class, 'destroy'])
        ->middleware('can:unit-of-measures.delete');

    // Suppliers - Department-scoped
    // Work areas (taxonomy) must be registered before {supplier} routes.
    Route::get('suppliers/work-areas', [SupplierWorkAreaController::class, 'index'])
        ->middleware('dept.permission:suppliers.view');
    Route::post('suppliers/work-areas', [SupplierWorkAreaController::class, 'store'])
        ->middleware('dept.permission:suppliers.edit');
    Route::put('suppliers/work-areas/{workArea}', [SupplierWorkAreaController::class, 'update'])
        ->middleware('dept.permission:suppliers.edit');
    Route::delete('suppliers/work-areas/{workArea}', [SupplierWorkAreaController::class, 'destroy'])
        ->middleware('dept.permission:suppliers.edit');

    Route::apiResource('suppliers', SupplierController::class)
        ->middleware('dept.permission:suppliers.view'); // index, show
    Route::post('suppliers', [SupplierController::class, 'store'])
        ->middleware('dept.permission:suppliers.create');
    Route::put('suppliers/{supplier}', [SupplierController::class, 'update'])
        ->middleware('dept.permission:suppliers.edit');
    Route::delete('suppliers/{supplier}', [SupplierController::class, 'destroy'])
        ->middleware('dept.permission:suppliers.delete');

    // Supplier connected goods
    Route::get('suppliers/{supplier}/goods', [SupplierController::class, 'indexGoods'])
        ->middleware('dept.permission:suppliers.view');
    Route::post('suppliers/{supplier}/goods', [SupplierController::class, 'attachGoods'])
        ->middleware('dept.permission:suppliers.edit');
    Route::delete('suppliers/{supplier}/goods/{product}', [SupplierController::class, 'detachGood'])
        ->middleware('dept.permission:suppliers.edit');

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
    Route::put('colors/{color}', [ColorController::class, 'update'])
        ->middleware('can:colors.edit');
    Route::delete('colors/{color}', [ColorController::class, 'destroy'])
        ->middleware('can:colors.delete');

    // Admins - Global (super-admin only typically)
    Route::apiResource('admins', AdminController::class)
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
    Route::get('permissions', [PermissionController::class, 'index'])
        ->middleware('can:admins.roles.assign');
    Route::get('roles', [RoleController::class, 'index'])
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
        Route::put('{product}', [ProductController::class, 'update'])
            ->middleware('dept.permission:products.edit');
        Route::delete('{product}', [ProductController::class, 'destroy'])
            ->middleware('dept.permission:products.delete');
        Route::post('{product}/archive', [ProductController::class, 'archive'])
            ->middleware('dept.permission:products.archive');
        Route::post('{product}/supplier-inquiry-preference', [ProductController::class, 'updateSupplierInquiryPreference'])
            ->middleware('dept.permission:products.supplier-inquiry.manage');

        // Product Tags
        Route::post('{product}/product-tags', [ProductController::class, 'attachProductTag'])
            ->middleware('dept.permission:products.tags.manage');
        Route::delete('{product}/product-tags/{tag}', [ProductController::class, 'detachProductTag'])
            ->middleware('dept.permission:products.tags.manage');

        // Product Badges
        Route::post('{product}/product-badges', [ProductController::class, 'attachProductBadge'])
            ->middleware('dept.permission:products.badges.manage');
        Route::delete('{product}/product-badges/{badge}', [ProductController::class, 'detachProductBadge'])
            ->middleware('dept.permission:products.badges.manage');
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

        // Pricing
        Route::post('{bundle}/recalculate', [BundleController::class, 'recalculate'])
            ->middleware('dept.permission:bundles.recalculate');

        // Bundle Tags
        Route::post('{bundle}/bundle-tags', [BundleController::class, 'attachBundleTag'])
            ->middleware('dept.permission:bundles.tags.manage');
        Route::delete('{bundle}/bundle-tags/{tag}', [BundleController::class, 'detachBundleTag'])
            ->middleware('dept.permission:bundles.tags.manage');

        // Bundle Badges
        Route::post('{bundle}/bundle-badges', [BundleController::class, 'attachBundleBadge'])
            ->middleware('dept.permission:bundles.badges.manage');
        Route::delete('{bundle}/bundle-badges/{badge}', [BundleController::class, 'detachBundleBadge'])
            ->middleware('dept.permission:bundles.badges.manage');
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

    // Extra Fees - Department-scoped
    Route::apiResource('extra-fees', ExtraFeeController::class)
        ->middleware('dept.permission:extra-fees.view');
    Route::post('extra-fees', [ExtraFeeController::class, 'store'])
        ->middleware('dept.permission:extra-fees.create');
    Route::put('extra-fees/{extraFee}', [ExtraFeeController::class, 'update'])
        ->middleware('dept.permission:extra-fees.edit');
    Route::delete('extra-fees/{extraFee}', [ExtraFeeController::class, 'destroy'])
        ->middleware('dept.permission:extra-fees.delete');

    // Inquiries - Department-scoped
    Route::prefix('inquiries')->group(function () {
        Route::get('/', [InquiryController::class, 'index'])
            ->middleware('dept.permission:inquiries.view');
        Route::get('{inquiry}', [InquiryController::class, 'show'])
            ->middleware('dept.permission:inquiries.view');
        Route::post('manual', [InquiryController::class, 'createManual'])
            ->middleware('dept.permission:inquiries.manual.create');
        Route::post('{inquiry}/suppliers', [InquiryController::class, 'assignSuppliers'])
            ->middleware('dept.permission:inquiries.edit');
        Route::put('{inquiry}/suppliers/{supplier}/pricing', [InquiryController::class, 'savePricing'])
            ->middleware('dept.permission:inquiries.submit');
        Route::post('{inquiry}/finalize-pricing', [InquiryController::class, 'finalizePricing'])
            ->middleware('dept.permission:inquiries.submit');
        Route::post('{inquiry}/approve', [InquiryController::class, 'approve'])
            ->middleware('dept.permission:inquiries.edit');
        Route::post('{inquiry}/reject-all', [InquiryController::class, 'rejectAll'])
            ->middleware('dept.permission:inquiries.edit');
        Route::post('{inquiry}/cancel', [InquiryController::class, 'cancel'])
            ->middleware('dept.permission:inquiries.cancel');
    });

    // Supplier lookup for inquiry assignment
    Route::get('supplier-bank', [InquiryController::class, 'supplierBank'])
        ->middleware('dept.permission:inquiries.view');

    // Audit logs - super-admin only, read-only (append-only history)
    Route::prefix('audit-logs')->middleware('role:super-admin,admin-api')->group(function () {
        Route::get('/', [AuditLogController::class, 'index']);
        Route::get('export', [AuditLogController::class, 'export']);
        Route::get('{auditLog}', [AuditLogController::class, 'show']);
    });

    // Approval requests - read-only for now (decision endpoints come later)
    Route::prefix('approval-requests')->middleware('dept.permission:approvals.view')->group(function () {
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
});
