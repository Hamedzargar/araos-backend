# 09 — Products (کالاها)

- Flow ID: `catalog.products`
- Status: draft
- Audience: Admin frontend
- Base path: `/admin/products`
- Auth: `auth:admin-api`
- Permissions: `products.view`, `products.manage`, `products.manage.own`, `products.settings.view`, `products.settings.manage`

## Purpose

Products are **components**. They are not sellable on their own. A bundle combines variations of products into a sellable package.

## Rules

- `product_type` is the gate: `general | printed`.
- Product permissions:
  - `products.view` — view all products.
  - `products.manage` — view all and manage all products (create/edit/delete/archive).
  - `products.manage.own` — view and manage only products where `created_by = current admin`.
  - `products.view` + `products.manage.own` — view all products, manage only own products.
  - `products.manage.own` alone — own products are listed and can be managed.
  - `products.manage.own` own means record ownership (`created_by`), not component assignment.
- `POST /admin/products/{product}/supplier-inquiry-preference` is supply-manager-only
  (`supply.manager` / `supply.printed-manager`; printed manager only printed products).
  It toggles `inquiries_enabled` for a supplier on the product and is not a product permission.
- `is_brandable` is a boolean (currently stored as `is_customizable`).
- Every product must have **at least one variation**.
- Every downstream flow references the **variation**, never the root product:
  - supplier assignment
  - supplier quotes
  - inquiries
  - bundle BOM
  - bundle brandings
  - production / warehouse
- Variations inherit from the root: category, brand, unit of measure, descriptions, dimensions, material, size, storage, expiration, serial, `is_brandable`, default warehouse (`warehouse_id`), and product files.
- A variation only owns `name`, `color_id`, `is_active`, and `sku`; everything else is inherited.
- `warehouse_id` is optional and must reference a depot warehouse
  (`warehouses.is_depot = true`); the main warehouse is rejected. Updating a
  root product's `warehouse_id` propagates it to all its variations.
- Write uses the **raw variation name** (e.g. `طلایی`).
- Read returns:
  - `name` = raw name (`طلایی`)
  - `display_name` = `"Parent - Variation"` (`پلاک - طلایی`)
- The frontend must use `display_name` for display and `name` for edit. The backend must never prepend the parent name on write.
- Only `name` and `variations` are required; everything else is optional except `featured_media_id` (required on create for root products).
- Gallery is optional.
- Product files are optional. `general` and `printed` use the same save method; the frontend showcase differs by `product_type`.
- Supplier assignment and pricing are a **separate flow**.

## Product scenarios

The seeder must cover this matrix:

| # | `product_type` | `is_brandable` | `has_files` | Example |
|---|---|---|---|---|
| 1 | general | true | true | پلاک |
| 2 | general | true | false | آویز خودرو |
| 3 | general | false | true | قاب عکس |
| 4 | general | false | false | لیوان کاغذی |
| 5 | printed | true | true | باندرول |
| 6 | printed | true | false | کارت ویزیت |
| 7 | printed | false | true | جعبه مقوایی |
| 8 | printed | false | false | هاردباکس |

Additional examples: برچسب (printed, brandable, files), فلوک (printed, not brandable, files), جاسوییچی (general, brandable, files).

## 1. List products

`GET /admin/products`

Query:

| Param | Type | Description |
|---|---|---|
| `id` | int | Filter by product id. |
| `product_sepidar_code` | string | Partial match on `product_sepidar_code`. |
| `search` | string | Matches id, name, sku, slug, `product_sepidar_code`, type (value + label), brand name, category name, and sale price. |
| `product_type` | `general` \| `printed` | Filter by type. |
| `category_id` | int | Filter by category. |
| `brand_id` | int | Filter by brand. |
| `has_sale_price` | bool | `1` only products with a sale price; `0` only without. |
| `sale_price_min` | number | Minimum of the sale price range (rial). |
| `sale_price_max` | number | Maximum of the sale price range (rial). |
| `parent_id` | int | Filter variations of a root product. |
| `include_variations` | bool | Include variations in the list. |
| `archived` | bool | `1` returns archived products; default returns non-archived. |
| `page` | int | Page number. |
| `per_page` | int | Page size, default `15`, max `100`. |

Response `200`:

```json
{
  "data": [
    {
      "id": 1,
      "product_type": "general",
      "product_type_label": "کالای عمومی",
      "name": "پلاک",
      "display_name": "پلاک",
      "sku": "ap-1-1",
      "product_sepidar_code": "PRD-0001",
      "parent_id": null,
      "is_variation": false,
      "is_brandable": true,
      "has_files": true,
      "is_archived": false,
      "sale_price": 500000,
      "sale_price_min": 500000,
      "sale_price_max": 500000,
      "sale_price_dollar": 0.5,
      "has_sale_price": true,
      "warehouse_id": 3,
      "warehouse": { "id": 3, "name": "انبار دپو", "is_depot": true },
      "variations_count": 1,
      "created_by": 3,
      "creator": { "id": 3, "full_name": "Prod Admin" }
    }
  ],
  "meta": {
    "current_page": 1,
    "last_page": 1,
    "per_page": 15,
    "total": 1,
    "from": 1,
    "to": 1
  }
}
```

## 2. Show a product

`GET /admin/products/{product}`

Response `200`:

```json
{
  "data": {
    "id": 1,
    "product_type": "general",
    "product_type_label": "کالای عمومی",
    "name": "پلاک",
    "display_name": "پلاک",
    "sku": "ap-1-1",
    "product_sepidar_code": "PRD-0001",
    "parent_id": null,
    "is_variation": false,
    "is_brandable": true,
    "has_files": true,
    "category": { "id": 5, "name": "هدایای تبلیغاتی", "slug": "promotional-gifts" },
    "category_path": "هدایای تبلیغاتی / اکسسوری",
    "brand": { "id": 1, "name": "آرا", "slug": "ara" },
    "unit_of_measure_id": 1,
    "unit_of_measure": { "id": 1, "name": "تعداد", "symbol": "عدد" },
    "warehouse_id": 3,
    "warehouse": { "id": 3, "name": "انبار دپو", "is_depot": true },
    "short_description": "پلاک فلزی تبلیغاتی",
    "long_description": "پلاک فلزی با قابلیت چاپ لوگو",
    "weight": 0.05,
    "length": 5,
    "width": 3,
    "height": 0.2,
    "has_fixed_size": true,
    "size_type": "unboxed",
    "material": "فلز",
    "storage_info": "دور از رطوبت نگهداری شود",
    "has_expiration": false,
    "needs_serial": false,
    "is_archived": false,
    "sale_price": 500000,
    "sale_price_min": 500000,
    "sale_price_max": 500000,
    "sale_price_dollar": 0.5,
    "has_sale_price": true,
    "created_by": 3,
    "creator": { "id": 3, "full_name": "Prod Admin" },
    "files": [
      {
        "id": 10,
        "url": "https://example.test/media/sample.pdf",
        "file_name": "sample.pdf",
        "mime_type": "application/pdf",
        "size": 1024,
        "title": "فایل نمونه",
        "reupload_on_replacement": false
      }
    ],
    "variations": [
      {
        "id": 2,
        "name": "طلایی",
        "display_name": "پلاک - طلایی",
        "sku": "ap-1-2",
        "color_id": 7,
        "color": { "id": 7, "name": "زرد", "hex": "#FFD400" }
      }
    ]
  }
}
```

## 2.1 Warehouse options

`GET /admin/products/warehouse-options`

Permission: `products.manage` or `products.manage.own` (same as product
create/update; does not require the warehouses module).

Returns the depot warehouses (`warehouses.is_depot = true`) for the product
form's default-warehouse dropdown, ordered by main-first then name:

```json
{
  "data": [
    { "id": 3, "name": "انبار دپو" }
  ]
}
```

## 3. Create a product with variations

`POST /admin/products`

Payload:

```json
{
  "product_type": "general",
  "name": "پلاک",
  "product_sepidar_code": "PRD-0001",
  "is_brandable": true,
  "category_id": 5,
  "brand_id": 1,
  "unit_of_measure_id": 1,
  "warehouse_id": 3,
  "short_description": "پلاک فلزی تبلیغاتی",
  "long_description": "پلاک فلزی با قابلیت چاپ لوگو",
  "weight": 0.05,
  "length": 5,
  "width": 3,
  "height": 0.2,
  "has_fixed_size": true,
  "size_type": "unboxed",
  "material": "فلز",
  "storage_info": "دور از رطوبت نگهداری شود",
  "has_expiration": false,
  "expiration_date": null,
  "needs_serial": false,
  "featured_media_id": 1,
  "product_files": [
    {
      "media_id": 10,
      "title": "فایل نمونه",
      "reupload_on_replacement": false
    }
  ],
  "variations": [
    {
      "name": "طلایی",
      "color_id": 7
    }
  ]
}
```

Validation:

| Field | Rules |
|---|---|
| `product_type` | nullable, `general` or `printed` |
| `name` | required, string, max 255 |
| `is_brandable` | nullable, boolean |
| `category_id` | nullable, exists `categories.id` |
| `brand_id` | nullable, exists `brands.id` |
| `product_sepidar_code` | nullable, string, max 255, unique |
| `unit_of_measure_id` | nullable, exists `unit_of_measures.id` |
| `warehouse_id` | nullable, exists `warehouses.id` where `is_depot = true` (depot warehouses only; main warehouse rejected). Variations inherit the parent's value on create. |
| `short_description` | nullable, string |
| `long_description` | nullable, string |
| `weight`, `length`, `width`, `height` | nullable, numeric, min 0 |
| `has_fixed_size` | nullable, boolean |
| `size_type` | nullable, `boxed` or `unboxed` |
| `box_length`, `box_width`, `box_height` | nullable, numeric, min 0 |
| `material` | nullable, string |
| `storage_info` | nullable, string |
| `has_expiration` | nullable, boolean |
| `expiration_date` | required when `has_expiration = true`; nullable Jalali date otherwise. Cleared when `has_expiration = false`. |
| `needs_serial` | nullable, boolean |
| `product_files` | nullable array |
| `product_files.*.media_id` | required, exists `media.id` |
| `featured_media_id` | required on create for root products, exists `media.id`; optional on update |
| `variations` | required for root products, array, min 1 |
| `variations.*.name` | required, string, max 255 |
| `variations.*.color_id` | required, exists `colors.id` |

Response `201`:

```json
{
  "data": {
    "id": 1,
    "name": "پلاک",
    "display_name": "پلاک",
    "variations": [
      { "id": 2, "name": "طلایی", "display_name": "پلاک - طلایی", "sku": "ap-1-2" }
    ]
  }
}
```

## 4. Update a product

`PUT /admin/products/{product}`

Payload: same fields as create, all optional. `variations` is optional; when present, it replaces the variation set.

`warehouse_id` on update follows create validation (depot warehouses only;
`null` clears it). Updating a root product's `warehouse_id` propagates the new
value to all of its variations.

Response `200`:

```json
{
  "data": {
    "id": 1,
    "name": "پلاک",
    "display_name": "پلاک",
    "variations": [
      { "id": 2, "name": "طلایی", "display_name": "پلاک - طلایی", "sku": "ap-1-2" }
    ]
  }
}
```

### 4.1 Change product owner (super-admin only)

`PUT /admin/products/{product}/owner`

```json
{ "created_by": 5 }
```

- `created_by` required, exists `admins.id`.
- Only **super-admin** can call this; other admins get `403`.
- Updates the product's `created_by` (ownership) and returns the refreshed
  product resource (`created_by`, `creator`).

## 5. Archive / unarchive a product

`POST /admin/products/{product}/archive`

`POST /admin/products/{product}/unarchive`

- Both operate on the **root product** only; calling them on a variation returns
  `422` `variation_operation_not_allowed`.
- Archive sets `is_archived = true` on the product and all its variations.
- Unarchive sets `is_archived = false` on the product and all its variations.
- Archiving a product also archives **every bundle that uses it** (BOM,
  alternatives, or brandings). Unarchiving the product does **not** unarchive
  those bundles; unarchiving a bundle unarchives the products (and variations)
  it uses.
- Archived products are excluded from all flow queries (product options,
  BOM/branding validation, sale price inquiry, pre-invoice creation).

Response `200`:

```json
{ "data": { "id": 1, "is_archived": true } }
```

### 5.1 Bundle usage (archive confirmation modal)

`GET /admin/products/{product}/bundle-usage`

Returns the bundles that use the product (root or any variation) so the
frontend can show the confirmation modal before archiving:

```json
{
  "data": [
    { "id": 1, "name": "مهنا", "roles": ["main", "branding"] }
  ]
}
```

- `roles`: `main`, `alternative`, `branding`.
- Empty array when the product is not used in any bundle.

## 6. Delete a product

`DELETE /admin/products/{product}`

- **Super-admin only**; other admins get `403`.
- Soft delete only; hard delete is never allowed (even for super-admin).
- The product must be **archived first**; otherwise `422` `product_not_archived`.
- Operates on the **root product** only; calling it on a variation returns
  `422` `variation_operation_not_allowed`.
- Soft-deletes the root product **and all its variations**.
- Blocked `409` when the product is used in an **active (non-archived)** bundle:

```json
{
  "error": {
    "code": "product_in_bundles",
    "message": "Product is used in active bundles.",
    "details": {
      "bundles": [{ "id": 1, "name": "مهنا", "is_archived": false, "roles": ["main"] }]
    }
  }
}
```

Success: `204 No Content`.

## Name handling (write vs read)

| Context | Value |
|---|---|
| Write payload | raw name (`طلایی`) |
| Read `name` | raw name (`طلایی`) |
| Read `display_name` | `"Parent - Variation"` (`پلاک - طلایی`) |

The backend must never prepend the parent name on create/update.

## Schema / migration

Target table: `products` in `create_product_tables`.

```php
Schema::create('products', function (Blueprint $table) {
    $table->id();
    $table->enum('product_type', ['general', 'printed'])->default('general');
    $table->string('name');
    $table->string('slug')->unique();
    $table->string('sku')->nullable()->unique();
    $table->string('product_sepidar_code')->nullable()->unique();
    $table->text('short_description')->nullable();
    $table->longText('long_description')->nullable();
    $table->decimal('weight', 12, 4)->nullable();
    $table->decimal('length', 12, 4)->nullable();
    $table->decimal('width', 12, 4)->nullable();
    $table->decimal('height', 12, 4)->nullable();
    $table->foreignId('parent_id')->nullable()->constrained('products')->nullOnDelete();
    $table->foreignId('color_id')->nullable()->constrained('colors')->nullOnDelete();
    $table->boolean('is_archived')->default(false);
    $table->boolean('is_brandable')->default(false);
    $table->jsonb('metadata')->nullable();
    $table->timestamp('last_price_updated_at')->nullable();
    $table->timestamp('expiration_date')->nullable();
    $table->foreignId('category_id')->nullable()->constrained('categories')->nullOnDelete();
    $table->foreignId('brand_id')->nullable()->constrained('brands')->nullOnDelete();
    $table->foreignId('unit_of_measure_id')->nullable()->constrained('unit_of_measures')->nullOnDelete();
    // Added in 2026_12_29_000001_add_depot_warehouse_support.
    $table->foreignId('warehouse_id')->nullable()->constrained('warehouses')->nullOnDelete();
    $table->string('material')->nullable();
    $table->boolean('has_fixed_size')->default(false);
    $table->enum('size_type', ['boxed', 'unboxed'])->nullable();
    $table->decimal('box_length', 12, 4)->nullable();
    $table->decimal('box_width', 12, 4)->nullable();
    $table->decimal('box_height', 12, 4)->nullable();
    $table->text('storage_info')->nullable();
    $table->boolean('has_expiration')->default(false);
    $table->boolean('needs_serial')->default(false);
    $table->timestamps();
    $table->softDeletes();

    $table->index('is_archived');
});
```

## Seed data

Twenty products covering the scenario matrix. General scenarios get **3** products each; printed scenarios get **2** each. Each product gets one variation. Products with `has_files = true` get a sample image attached.

| # | Name | Type | Brandable | Files | Category | Variation |
|---|---|---|---|---|---|---|
| 1 | پلاک | general | true | true | promotional-gifts / accessories | زرد |
| 2 | جاسوییچی | general | true | true | promotional-gifts / accessories | خاکستری |
| 3 | مدال یادبود | general | true | true | promotional-gifts / accessories | زرد |
| 4 | آویز خودرو | general | true | false | promotional-gifts / accessories | مشکی |
| 5 | دستبند پارچه‌ای | general | true | false | handicrafts / handwoven-textiles | آبی |
| 6 | آویز کیف | general | true | false | promotional-gifts / accessories | قرمز |
| 7 | قاب عکس | general | false | true | handicrafts / pottery-and-ceramics | سفید |
| 8 | گلدان سرامیکی | general | false | true | handicrafts / pottery-and-ceramics | سفید |
| 9 | مجسمه تزئینی | general | false | true | handicrafts / pottery-and-ceramics | خاکستری |
| 10 | لیوان کاغذی | general | false | false | packaging / boxes-and-cartons | سفید |
| 11 | بشقاب کاغذی | general | false | false | packaging / boxes-and-cartons | سفید |
| 12 | دستمال کاغذی | general | false | false | packaging / boxes-and-cartons | سفید |
| 13 | باندرول | printed | true | true | packaging / bags-and-sacks | قرمز |
| 14 | برچسب | printed | true | true | packaging / bags-and-sacks | آبی |
| 15 | کارت ویزیت | printed | true | false | promotional-gifts / stationery | سفید |
| 16 | کارت پستال | printed | true | false | promotional-gifts / stationery | زرد |
| 17 | جعبه مقوایی | printed | false | true | packaging / boxes-and-cartons | خاکستری |
| 18 | فلوک | printed | false | true | packaging / boxes-and-cartons | نارنجی |
| 19 | هاردباکس | printed | false | false | packaging / boxes-and-cartons | مشکی |
| 20 | پاکت نامه | printed | false | false | packaging / boxes-and-cartons | سفید |

Seeder: `ProductSeeder` (to be rewritten from this doc).

## Current code gaps

Fixed:
- `ProductType` is now `general | printed`.
- `is_customizable` is renamed to `is_brandable`.
- `ProductResource` returns raw `name` + `display_name`.
- `ProductResource.created_at` / `updated_at` are Jalali display strings
  (`1405/07/28 13:05`).
- `variations[].name` returns raw `name` + `display_name`.
- Create/update accept `variations[]`; at least one variation is required for root products.
- `has_files` is exposed; variations inherit the root's product files.
- `ProductSeeder` creates the 20-product matrix; `ProductPricingSeeder` handles supplier/pricing separately.
- `BundleBranding` validation uses `brandable()`.

- `ProductController` uses the standard `{ data }` envelope and `204` on delete.
- `featured_image` is required on create for root products; `gallery` remains optional.

## Confirmed decisions

1. `is_customizable` is renamed to `is_brandable`.
2. Create/update accept `variations[]`; at least one variation is required.
3. Variations inherit category, brand, UoM, descriptions, dimensions, material, size, storage, expiration, serial, `is_brandable`, and product files. A variation only owns `name`, `color_id`, `is_active`, and `sku`.
4. Product files are root-level and inherited by variations.
5. The 10-product seed matrix above is the canonical seed set.
6. `is_active` is removed from products and variations. Only `is_archived` and
   soft delete remain.
7. Archive/unarchive/delete operate on the root product; variations follow the
   parent. Calling them on a variation returns `422`
   `variation_operation_not_allowed`.
8. Archiving a product archives every bundle that uses it; unarchiving does not
   unarchive those bundles. `GET /admin/products/{product}/bundle-usage` feeds
   the confirmation modal.
9. Soft delete cascades to variations. Deleting a product requires it to be
   archived first (`422 product_not_archived`), is super-admin only, and is
   blocked with `409 product_in_bundles` when used in an active bundle. Hard
   delete is never allowed.
10. Archived products are excluded from all flow queries (product options,
    BOM/branding validation, sale price inquiry, pre-invoice creation).
11. `product_sepidar_code` is a nullable unique product field.
12. `product_type_label` for `general` is `کالای عمومی`; `printed` is `چاپی`.
13. The product resource exposes the inquiry sale price (`sale_price` rial,
    `sale_price_dollar`, `has_sale_price`) so the listing shows the real sale
    price instead of `lowest_valid_price`.
14. The product listing supports filters on `id`, `product_type`, `brand_id`,
    `category_id`, `has_sale_price`, `sale_price_min`, `sale_price_max`, and a
    broad `search` across id, name, sku, slug, sepidar code, type (value + label),
    brand, category, and sale price.
15. `expiration_date` is required when `has_expiration = true` and cleared when
    `has_expiration = false`. The seeder sets `has_expiration`/`expiration_date`
    for the paper/cardboard products.
16. Inquiries are variation-scoped, so for a root product the sale price is a
    range across the product's variations' latest inquiries: `sale_price_min` /
    `sale_price_max` (rial) and `sale_price_dollar_min` /
    `sale_price_dollar_max`. A single variation yields min === max. `sale_price`
    / `sale_price_dollar` remain the minimum for backward compatibility.
    `has_sale_price` is true when any variation has a sale price.
    `sale_price_min` filters on the range min, `sale_price_max` on the range max;
    search matches both.
17. `created_by` is auto-recorded on creation and exposed with `creator` in the
    product resource. `products.manage.own` scopes management to own products.
18. Ownership can be changed only via `PUT /admin/products/{product}/owner`,
    super-admin only.
19. Products can be assigned to an active depot warehouse (`warehouse_id`,
    depot warehouses only; `null` means the main warehouse). Variations inherit
    and the root update cascades `warehouse_id` to all variations. Exposed on
    the resource as `warehouse_id` and `warehouse { id, name, is_depot }`
    (nullable).
