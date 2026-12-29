<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Inquiry\UpdateSupplierInquiryPreferenceAction;
use App\Actions\Product\ArchiveProductAction;
use App\Actions\Product\CreateProductAction;
use App\Actions\Product\ListSystematicSuppliersAction;
use App\Actions\Product\UpdateProductAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Product\StoreProductRequest;
use App\Http\Requests\Product\UpdateProductRequest;
use App\Http\Requests\Product\UpdateSupplierInquiryPreferenceRequest;
use App\Http\Resources\ProductResource;
use App\Http\Resources\SystematicSupplierResource;
use App\Models\Bundle;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\Warehouse;
use App\Support\ApiResponse;
use App\Support\BundleProductUsage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

class ProductController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Product::class);

        $includeVariations = $request->boolean('include_variations') || $request->filled('parent_id');

        $products = $this->scopeFor(Product::query(), Product::class)
            ->with(['parent', 'category', 'brand', 'color', 'unitOfMeasure', 'warehouse', 'suppliers', 'latestInquiry', 'salePriceVariations.latestInquiry', 'creator'])
            ->when($includeVariations, fn ($q) => $q->with('variations.color'))
            ->withCount(['variations' => fn ($q) => $q->whereNull('deleted_at')])
            ->when($request->filled('id'), fn ($q) => $q->where('id', $request->integer('id')))
            ->when($request->filled('product_sepidar_code'), fn ($q) => $q->where('product_sepidar_code', 'like', "%{$request->product_sepidar_code}%"))
            ->when($request->filled('search'), fn ($q) => $this->applySearch($q, trim((string) $request->search)))
            ->when($request->filled('product_type'), fn ($q) => $q->where('product_type', $request->product_type))
            ->when($request->filled('category_id'), fn ($q) => $q->where('category_id', $request->category_id))
            ->when($request->filled('brand_id'), fn ($q) => $q->where('brand_id', $request->brand_id))
            ->when($request->filled('has_sale_price'), function ($q) use ($request) {
                $sql = $this->effectiveSalePriceSql();

                $request->boolean('has_sale_price')
                    ? $q->whereRaw("{$sql} IS NOT NULL")
                    : $q->whereRaw("{$sql} IS NULL");
            })
            ->when($request->filled('sale_price_min'), fn ($q) => $q->whereRaw("{$this->effectiveSalePriceSql()} >= ?", [(float) $request->sale_price_min]))
            ->when($request->filled('sale_price_max'), fn ($q) => $q->whereRaw("{$this->effectiveSalePriceMaxSql()} <= ?", [(float) $request->sale_price_max]))
            ->when($request->filled('parent_id'), fn ($q) => $q->where('parent_id', $request->parent_id))
            ->when(! $includeVariations, fn ($q) => $q->whereNull('parent_id'))
            ->when($request->boolean('archived'), fn ($q) => $q->where('is_archived', true), fn ($q) => $q->where('is_archived', false))
            ->orderByDesc('id')
            ->paginate($request->integer('per_page', 15));

        return ProductResource::collection($products);
    }

    /**
     * Effective sale price (rial): the product's own latest inquiry, or for a
     * root product the minimum sale price across its variations' latest
     * inquiries.
     */
    protected function effectiveSalePriceSql(): string
    {
        $own = '(SELECT i.sale_price_rial FROM inquiries i WHERE i.product_id = products.id ORDER BY i.id DESC LIMIT 1)';
        $variation = '(SELECT MIN(i.sale_price_rial)
            FROM inquiries i
            JOIN products v ON v.id = i.product_id
            WHERE v.parent_id = products.id
              AND v.deleted_at IS NULL
              AND i.id = (SELECT MAX(i2.id) FROM inquiries i2 WHERE i2.product_id = i.product_id))';

        return "COALESCE({$own}, {$variation})";
    }

    /**
     * Maximum effective sale price (rial) for the product's variation range.
     */
    protected function effectiveSalePriceMaxSql(): string
    {
        $own = '(SELECT i.sale_price_rial FROM inquiries i WHERE i.product_id = products.id ORDER BY i.id DESC LIMIT 1)';
        $variation = '(SELECT MAX(i.sale_price_rial)
            FROM inquiries i
            JOIN products v ON v.id = i.product_id
            WHERE v.parent_id = products.id
              AND v.deleted_at IS NULL
              AND i.id = (SELECT MAX(i2.id) FROM inquiries i2 WHERE i2.product_id = i.product_id))';

        return "COALESCE({$own}, {$variation})";
    }

    /**
     * Broad search across every listing column: id, name, sku, slug, sepidar
     * code, type (value + label), brand, category, and sale price.
     */
    protected function applySearch($query, string $search)
    {
        $like = "%{$search}%";
        $salePriceMinSql = $this->effectiveSalePriceSql();
        $salePriceMaxSql = $this->effectiveSalePriceMaxSql();

        return $query->where(function ($q) use ($search, $like, $salePriceMinSql, $salePriceMaxSql) {
            $q->where('name', 'like', $like)
                ->orWhere('sku', 'like', $like)
                ->orWhere('slug', 'like', $like)
                ->orWhere('product_sepidar_code', 'like', $like)
                ->orWhere('product_type', 'like', $like)
                ->orWhereRaw('CAST(products.id AS TEXT) LIKE ?', [$like])
                ->orWhereHas('brand', fn ($b) => $b->where('name', 'like', $like))
                ->orWhereHas('category', fn ($c) => $c->where('name', 'like', $like))
                ->orWhereRaw("CAST({$salePriceMinSql} AS TEXT) LIKE ?", [$like])
                ->orWhereRaw("CAST({$salePriceMaxSql} AS TEXT) LIKE ?", [$like]);

            // sady: نگاشت عبارت جدید «کالای عمومی» و عبارت قدیمی «غیرچاپی» به نوع general
            if (str_contains($search, 'کالای عمومی') || str_contains($search, 'غیرچاپی')) {
                $q->orWhere('product_type', 'general');
            } elseif (str_contains($search, 'چاپی')) {
                $q->orWhere('product_type', 'printed');
            }
        });
    }

    public function show(Product $product): ProductResource
    {
        $this->authorize('view', $product);

        $product->load(['parent', 'category', 'brand', 'color', 'unitOfMeasure', 'warehouse', 'suppliers', 'latestInquiry', 'salePriceVariations.latestInquiry', 'variations.color', 'creator']);
        $product->loadCount(['variations' => fn ($q) => $q->whereNull('deleted_at')]);

        return new ProductResource($product);
    }

    /**
     * Systematic suppliers for the operation-decision supplier picker.
     */
    /**
     * sady: گزینه‌های سبک انبار دپو برای فرم کالا، بدون نیاز به دسترسی ماژول انبار.
     */
    public function warehouseOptions(): JsonResponse
    {
        $warehouses = Warehouse::query()
            ->where('is_depot', true)
            ->orderByDesc('is_main')
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (Warehouse $warehouse) => [
                'id' => $warehouse->id,
                'name' => $warehouse->name,
            ])
            ->values();

        return ApiResponse::success($warehouses);
    }

    public function systematicSuppliers(Request $request, Product $product): AnonymousResourceCollection
    {
        $this->authorize('view', $product);

        $excludeSupplierId = $request->filled('exclude_supplier_id')
            ? $request->integer('exclude_supplier_id')
            : null;

        $quotes = (new ListSystematicSuppliersAction)->execute($product, $excludeSupplierId);

        return SystematicSupplierResource::collection($quotes);
    }

    public function store(StoreProductRequest $request): JsonResponse
    {
        $this->authorize('create', Product::class);

        $product = (new CreateProductAction)->execute($request->validated());

        return ApiResponse::success(new ProductResource($product), [], 201);
    }

    public function update(UpdateProductRequest $request, Product $product): JsonResponse
    {
        $this->authorize('update', $product);

        $product = (new UpdateProductAction)->execute($product, $request->validated());

        return ApiResponse::success(new ProductResource($product));
    }

    public function destroy(Product $product): JsonResponse
    {
        $this->authorize('delete', $product);

        if ($product->parent_id !== null) {
            return ApiResponse::error(
                'variation_operation_not_allowed',
                'Operations on variations are done through the parent product.',
                [],
                422,
            );
        }

        if (! $product->is_archived) {
            return ApiResponse::error(
                'product_not_archived',
                'Product must be archived before it can be deleted.',
                [],
                422,
            );
        }

        $bundles = array_values(array_filter(
            $this->bundlesUsingProduct($product),
            fn (array $bundle) => ! $bundle['is_archived'],
        ));

        if ($bundles !== []) {
            return ApiResponse::error(
                'product_in_bundles',
                'Product is used in active bundles.',
                ['bundles' => $bundles],
                409,
            );
        }

        DB::transaction(function () use ($product) {
            Product::where('parent_id', $product->getKey())->get()->each->delete();
            $product->delete();
        });

        return response()->json(null, 204);
    }

    public function archive(Product $product): JsonResponse
    {
        $this->authorize('archive', $product);

        if ($product->parent_id !== null) {
            return ApiResponse::error(
                'variation_operation_not_allowed',
                'Operations on variations are done through the parent product.',
                [],
                422,
            );
        }

        $product = (new ArchiveProductAction)->execute($product, true);

        return ApiResponse::success(new ProductResource($product));
    }

    public function unarchive(Product $product): JsonResponse
    {
        $this->authorize('archive', $product);

        if ($product->parent_id !== null) {
            return ApiResponse::error(
                'variation_operation_not_allowed',
                'Operations on variations are done through the parent product.',
                [],
                422,
            );
        }

        $product = (new ArchiveProductAction)->execute($product, false);

        return ApiResponse::success(new ProductResource($product));
    }

    /**
     * Bundles that use the product (root or any variation) with the roles.
     */
    public function bundleUsage(Product $product): JsonResponse
    {
        $this->authorize('archive', $product);

        return ApiResponse::success($this->bundlesUsingProduct($product));
    }

    /**
     * Change the product owner (created_by). Super-admin only.
     */
    public function changeOwner(Request $request, Product $product): JsonResponse
    {
        $this->authorize('changeOwner', $product);

        $data = $request->validate([
            'created_by' => ['required', 'integer', 'exists:admins,id'],
        ]);

        $product->update(['created_by' => (int) $data['created_by']]);

        return ApiResponse::success(new ProductResource($product->fresh(['creator'])));
    }

    /**
     * @return array<int, array{id: int, name: string, is_archived: bool, roles: array<int, string>}>
     */
    protected function bundlesUsingProduct(Product $product): array
    {
        $productIds = collect([$product->getKey()])
            ->merge(Product::where('parent_id', $product->getKey())->pluck('id'))
            ->all();

        $usage = new BundleProductUsage;
        $roles = [];

        foreach ($productIds as $productId) {
            foreach ($usage->usagesForProduct((int) $productId) as $row) {
                $roles[$row['bundle_id']][] = $row['role'];
            }
        }

        if ($roles === []) {
            return [];
        }

        return Bundle::whereIn('id', array_keys($roles))
            ->orderBy('id')
            ->get()
            ->map(fn (Bundle $bundle) => [
                'id' => $bundle->getKey(),
                'name' => $bundle->name,
                'is_archived' => (bool) $bundle->is_archived,
                'roles' => array_values(array_unique($roles[$bundle->getKey()] ?? [])),
            ])
            ->values()
            ->all();
    }

    public function updateSupplierInquiryPreference(UpdateSupplierInquiryPreferenceRequest $request, Product $product): JsonResponse
    {
        $this->authorize('manageSupplierInquiry', $product);

        $supplier = Supplier::findOrFail($request->supplier_id);

        (new UpdateSupplierInquiryPreferenceAction)->execute($product, $supplier, $request->boolean('inquiries_enabled'));

        return ApiResponse::success();
    }
}
