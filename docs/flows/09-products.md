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
- Variations inherit from the root: category, brand, unit of measure, descriptions, dimensions, material, size, storage, expiration, serial, `is_brandable`, and product files.
- A variation only owns `name`, `color_id`, `is_active`, and `sku`; everything else is inherited.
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
| `search` | string | Matches name, sku, slug. |
| `product_type` | `general` \| `printed` | Filter by type. |
| `category_id` | int | Filter by category. |
| `brand_id` | int | Filter by brand. |
| `parent_id` | int | Filter variations of a root product. |
| `include_variations` | bool | Include variations in the list. |
| `archived` | bool | `1` returns archived products. |
| `page` | int | Page number. |
| `per_page` | int | Page size, default `15`, max `100`. |

Response `200`:

```json
{
  "data": [
    {
      "id": 1,
      "product_type": "general",
      "product_type_label": "عمومی",
      "name": "پلاک",
      "display_name": "پلاک",
      "parent_id": null,
      "is_variation": false,
      "is_brandable": true,
      "has_files": true,
      "is_active": true,
      "is_archived": false,
      "variations_count": 1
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
    "product_type_label": "عمومی",
    "name": "پلاک",
    "display_name": "پلاک",
    "parent_id": null,
    "is_variation": false,
    "is_brandable": true,
    "has_files": true,
    "category": { "id": 5, "name": "هدایای تبلیغاتی", "slug": "promotional-gifts" },
    "category_path": "هدایای تبلیغاتی / اکسسوری",
    "brand": { "id": 1, "name": "آرا", "slug": "ara" },
    "unit_of_measure_id": 1,
    "unit_of_measure": { "id": 1, "name": "تعداد", "symbol": "عدد" },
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
    "is_active": true,
    "is_archived": false,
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
        "color": { "id": 7, "name": "زرد", "hex": "#FFD400" },
        "is_active": true
      }
    ]
  }
}
```

## 3. Create a product with variations

`POST /admin/products`

Payload:

```json
{
  "product_type": "general",
  "name": "پلاک",
  "is_brandable": true,
  "category_id": 5,
  "brand_id": 1,
  "unit_of_measure_id": 1,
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
  "is_active": true,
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
      "color_id": 7,
      "is_active": true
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
| `unit_of_measure_id` | nullable, exists `unit_of_measures.id` |
| `short_description` | nullable, string |
| `long_description` | nullable, string |
| `weight`, `length`, `width`, `height` | nullable, numeric, min 0 |
| `has_fixed_size` | nullable, boolean |
| `size_type` | nullable, `boxed` or `unboxed` |
| `box_length`, `box_width`, `box_height` | nullable, numeric, min 0 |
| `material` | nullable, string |
| `storage_info` | nullable, string |
| `has_expiration` | nullable, boolean |
| `expiration_date` | nullable, Jalali date |
| `needs_serial` | nullable, boolean |
| `product_files` | nullable array |
| `product_files.*.media_id` | required, exists `media.id` |
| `featured_media_id` | required on create for root products, exists `media.id`; optional on update |
| `variations` | required for root products, array, min 1 |
| `variations.*.name` | required, string, max 255 |
| `variations.*.color_id` | required, exists `colors.id` |
| `variations.*.is_active` | required, boolean |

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

## 5. Archive a product

`POST /admin/products/{product}/archive`

Response `200`:

```json
{ "data": { "id": 1, "is_archived": true } }
```

## 6. Delete a product

`DELETE /admin/products/{product}`

Success: `204 No Content`.

Blocked `409` when the root still has variations:

```json
{
  "error": {
    "code": "product_has_variations",
    "message": "Delete the variations first.",
    "details": { "remaining_children": 1 }
  }
}
```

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
    $table->text('short_description')->nullable();
    $table->longText('long_description')->nullable();
    $table->decimal('weight', 12, 4)->nullable();
    $table->decimal('length', 12, 4)->nullable();
    $table->decimal('width', 12, 4)->nullable();
    $table->decimal('height', 12, 4)->nullable();
    $table->foreignId('parent_id')->nullable()->constrained('products')->nullOnDelete();
    $table->foreignId('color_id')->nullable()->constrained('colors')->nullOnDelete();
    $table->boolean('is_active')->default(true);
    $table->boolean('is_archived')->default(false);
    $table->boolean('is_brandable')->default(false);
    $table->jsonb('metadata')->nullable();
    $table->timestamp('last_price_updated_at')->nullable();
    $table->timestamp('expiration_date')->nullable();
    $table->foreignId('category_id')->nullable()->constrained('categories')->nullOnDelete();
    $table->foreignId('brand_id')->nullable()->constrained('brands')->nullOnDelete();
    $table->foreignId('unit_of_measure_id')->nullable()->constrained('unit_of_measures')->nullOnDelete();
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

    $table->index(['is_active', 'is_archived']);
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
