<?php

use App\Http\Controllers\Admin\BrandController;
use App\Http\Controllers\Admin\BundleBadgeController;
use App\Http\Controllers\Admin\BundleCategoryController;
use App\Http\Controllers\Admin\BundleController;
use App\Http\Controllers\Admin\BundleTagController;
use App\Http\Controllers\Admin\CategoryController;
use App\Http\Controllers\Admin\ExtraFeeController;
use App\Http\Controllers\Admin\InquiryController;
use App\Http\Controllers\Admin\MediaController;
use App\Http\Controllers\Admin\OperationController;
use App\Http\Controllers\Admin\ProductBadgeController;
use App\Http\Controllers\Admin\ProductController;
use App\Http\Controllers\Admin\ProductTagController;
use App\Http\Controllers\Admin\SupplierController;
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

    // Reference data
    Route::apiResource('product-categories', CategoryController::class)->except(['show']);
    Route::apiResource('bundle-categories', BundleCategoryController::class)->except(['show']);
    Route::apiResource('product-brands', BrandController::class)->except(['show']);
    Route::apiResource('product-tags', ProductTagController::class)->except(['show', 'update']);
    Route::apiResource('bundle-tags', BundleTagController::class)->except(['show', 'update']);
    Route::apiResource('product-badges', ProductBadgeController::class)->except(['show', 'update']);
    Route::apiResource('bundle-badges', BundleBadgeController::class)->except(['show', 'update']);
    Route::get('unit-of-measures', [UnitOfMeasureController::class, 'index']);
    Route::post('unit-of-measures', [UnitOfMeasureController::class, 'store']);

    // Suppliers
    Route::apiResource('suppliers', SupplierController::class);

    // Media (general upload — returns media id for later attachment)
    Route::post('media/upload', [MediaController::class, 'upload']);
    Route::delete('media/{media}', [MediaController::class, 'destroy']);

    // Products
    Route::prefix('products')->group(function () {
        Route::get('/', [ProductController::class, 'index']);
        Route::post('/', [ProductController::class, 'store']);
        Route::get('{product}', [ProductController::class, 'show']);
        Route::put('{product}', [ProductController::class, 'update']);
        Route::delete('{product}', [ProductController::class, 'destroy']);
        Route::post('{product}/archive', [ProductController::class, 'archive']);
        Route::post('{product}/supplier-inquiry-preference', [ProductController::class, 'updateSupplierInquiryPreference']);

        // Product Tags
        Route::post('{product}/product-tags', [ProductController::class, 'attachProductTag']);
        Route::delete('{product}/product-tags/{tag}', [ProductController::class, 'detachProductTag']);

        // Product Badges
        Route::post('{product}/product-badges', [ProductController::class, 'attachProductBadge']);
        Route::delete('{product}/product-badges/{badge}', [ProductController::class, 'detachProductBadge']);
    });

    // Bundles
    Route::prefix('bundles')->group(function () {
        Route::get('/', [BundleController::class, 'index']);
        Route::post('/', [BundleController::class, 'store']);
        Route::get('{bundle}', [BundleController::class, 'show']);
        Route::put('{bundle}', [BundleController::class, 'update']);
        Route::delete('{bundle}', [BundleController::class, 'destroy']);
        Route::post('{bundle}/archive', [BundleController::class, 'archive']);

        // Pricing
        Route::post('{bundle}/recalculate', [BundleController::class, 'recalculate']);

        // Bundle Tags
        Route::post('{bundle}/bundle-tags', [BundleController::class, 'attachBundleTag']);
        Route::delete('{bundle}/bundle-tags/{tag}', [BundleController::class, 'detachBundleTag']);

        // Bundle Badges
        Route::post('{bundle}/bundle-badges', [BundleController::class, 'attachBundleBadge']);
        Route::delete('{bundle}/bundle-badges/{badge}', [BundleController::class, 'detachBundleBadge']);
    });

    // Operations
    Route::prefix('operations')->group(function () {
        Route::get('/', [OperationController::class, 'index']);
        Route::post('/', [OperationController::class, 'store']);
        Route::put('{operation}', [OperationController::class, 'update']);
        Route::delete('{operation}', [OperationController::class, 'destroy']);

        Route::get('groups', [OperationController::class, 'groups']);
        Route::post('groups', [OperationController::class, 'storeGroup']);
        Route::post('bulk-update-price', [OperationController::class, 'bulkUpdatePrice']);
        Route::post('groups/{group}/deactivate', [OperationController::class, 'deactivateGroup']);
    });

    // Extra Fees
    Route::apiResource('extra-fees', ExtraFeeController::class);

    // Inquiries
    Route::prefix('inquiries')->group(function () {
        Route::get('/', [InquiryController::class, 'index']);
        Route::get('{inquiry}', [InquiryController::class, 'show']);
        Route::post('manual', [InquiryController::class, 'createManual']);
        Route::post('{inquirySupplier}/submit', [InquiryController::class, 'submit']);
        Route::post('{inquiry}/cancel', [InquiryController::class, 'cancel']);
    });
});
