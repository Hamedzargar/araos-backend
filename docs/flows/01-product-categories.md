# 01 — Product Categories

- Flow ID: `catalog.product-categories`
- Status: draft
- Audience: Admin frontend
- Base path: `/admin/product-categories`
- Auth: `auth:admin-api`
- Permissions: `categories.view`, `categories.create`, `categories.edit`, `categories.delete`

## Purpose

Product categories classify **products**. They are a separate taxonomy from bundle categories and are **not** used by bundles.

## Rules

- Hierarchical, max depth **3** (root → child → grandchild).
- A node cannot be its own parent or a descendant of itself.
- `slug` is server-generated and unique.
- `name` does not need to be unique.
- Delete is blocked (`409`) when the category has children or products.
- Product categories are not referenced by bundles.

## 1. List categories

`GET /admin/product-categories`

Query:

| Param | Type | Description |
|---|---|---|
| `tree` | bool | `1` returns root nodes with nested `children` (no pagination). |
| `parent_id` | int \| `null` | Filter direct children. `null` returns roots. |
| `page` | int | Page number (flat list only). |
| `per_page` | int | Page size, default `15`, max `100`. |

Response `200`:

```json
{
  "data": [
    {
      "id": 1,
      "name": "چاپ",
      "slug": "chap",
      "parent_id": null,
      "parent": null,
      "children": []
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

## 2. Show a category

`GET /admin/product-categories/{product_category}`

Response `200`:

```json
{
  "data": {
    "id": 1,
    "name": "چاپ",
    "slug": "chap",
    "parent_id": null,
    "parent": null,
    "children": []
  }
}
```

## 3. Create a category

`POST /admin/product-categories`

Payload:

```json
{
  "name": "چاپ دیجیتال",
  "parent_id": 1
}
```

Validation:

| Field | Rules |
|---|---|
| `name` | required, string, max 255 |
| `parent_id` | nullable, integer, exists `categories.id`, not self, not descendant, depth ≤ 3 |

Response `201`:

```json
{
  "data": {
    "id": 2,
    "name": "چاپ دیجیتال",
    "slug": "chap-digital",
    "parent_id": 1,
    "parent": { "id": 1, "name": "چاپ", "slug": "chap", "parent_id": null },
    "children": []
  }
}
```

## 4. Update a category

`PUT /admin/product-categories/{product_category}`

Payload (all optional):

```json
{
  "name": "چاپ دیجیتال و افست",
  "parent_id": 1
}
```

Validation: same as create, plus `name` is `sometimes`.

Response `200`:

```json
{
  "data": {
    "id": 2,
    "name": "چاپ دیجیتال و افست",
    "slug": "chap-digital-va-oft",
    "parent_id": 1,
    "parent": { "id": 1, "name": "چاپ", "slug": "chap", "parent_id": null },
    "children": []
  }
}
```

## 5. Delete a category

`DELETE /admin/product-categories/{product_category}`

Success: `204 No Content`.

Blocked `409`:

```json
{
  "error": {
    "code": "resource_in_use",
    "message": "Category is in use.",
    "details": {
      "usage": {
        "children": 2,
        "products": 5
      }
    }
  }
}
```

## State / side effects

- Creating a child updates the parent's `children` relation.
- Deleting a leaf with no products is allowed.
- Deleting a node with children or products is blocked.

## Schema / migration

Target table: `categories` in `create_product_reference_tables`.

```php
Schema::create('categories', function (Blueprint $table) {
    $table->id();
    $table->string('name');
    $table->string('slug')->unique();
    $table->foreignId('parent_id')->nullable()->constrained('categories')->nullOnDelete();
    $table->timestamps();
});
```

## Seed data

Canonical tree (max depth 3):

| Parent | Children |
|---|---|
| بطری‌ها (`bottles`) | بطری‌های شیشه‌ای (`glass-bottles`), بطری‌های پلاستیکی (`plastic-bottles`) |
| آجیل و مغز (`nuts-and-kernels`) | آجیل (`nuts`), مغزها (`kernels`) |
| صنایع دستی (`handicrafts`) | سفال و سرامیک (`pottery-and-ceramics`), منسوجات دستباف (`handwoven-textiles`) |
| بسته‌بندی (`packaging`) | جعبه و کارتن (`boxes-and-cartons`), ساک و کیسه (`bags-and-sacks`) |
| هدایای تبلیغاتی (`promotional-gifts`) | لوازم تحریر (`stationery`), اکسسوری (`accessories`) |

Seeder: `CategorySeeder`.

## Current code gaps

Fixed:
- Route binding uses `{category}` with per-action permissions.
- `show` endpoint added.
- Pagination added.
- Depth (max 3) and cycle validation added.
- Delete guard (409) for children/products.
- Unique slug generation.
- Standard `{ data }` envelope.
