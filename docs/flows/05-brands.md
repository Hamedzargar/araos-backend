# 05 — Brands

- Flow ID: `catalog.brands`
- Status: draft
- Audience: Admin frontend
- Base path: `/admin/product-brands`
- Auth: `auth:admin-api`
- Permissions: `brands.view`, `brands.create`, `brands.edit`, `brands.delete`

## Purpose

Brands classify **products**. They are not used by bundles.

## Rules

- Hierarchical, max depth **3** (root → child → grandchild).
- A node cannot be its own parent or a descendant of itself.
- `slug` is server-generated and unique.
- `name` does not need to be unique.
- Delete is blocked (`409`) when the brand has children or products.
- Brands are product-only.

## 1. List brands

`GET /admin/product-brands`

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
      "name": "آرا",
      "slug": "ara",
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

## 2. Show a brand

`GET /admin/product-brands/{brand}`

Response `200`:

```json
{
  "data": {
    "id": 1,
    "name": "آرا",
    "slug": "ara",
    "parent_id": null,
    "parent": null,
    "children": []
  }
}
```

## 3. Create a brand

`POST /admin/product-brands`

Payload:

```json
{
  "name": "آراکو",
  "parent_id": 1
}
```

Validation:

| Field | Rules |
|---|---|
| `name` | required, string, max 255 |
| `parent_id` | nullable, integer, exists `brands.id`, not self, not descendant, depth ≤ 3 |

Response `201`:

```json
{
  "data": {
    "id": 2,
    "name": "آراکو",
    "slug": "arako",
    "parent_id": 1,
    "parent": { "id": 1, "name": "آرا", "slug": "ara", "parent_id": null },
    "children": []
  }
}
```

## 4. Update a brand

`PUT /admin/product-brands/{brand}`

Payload (all optional):

```json
{
  "name": "آراکو پلاس",
  "parent_id": 1
}
```

Response `200`:

```json
{
  "data": {
    "id": 2,
    "name": "آراکو پلاس",
    "slug": "arako-plus",
    "parent_id": 1,
    "parent": { "id": 1, "name": "آرا", "slug": "ara", "parent_id": null },
    "children": []
  }
}
```

## 5. Delete a brand

`DELETE /admin/product-brands/{brand}`

Success: `204 No Content`.

Blocked `409`:

```json
{
  "error": {
    "code": "resource_in_use",
    "message": "Brand is in use.",
    "details": {
      "usage": {
        "children": 1,
        "products": 12
      }
    }
  }
}
```

## Schema / migration

Target table: `brands` in `create_product_reference_tables`.

```php
Schema::create('brands', function (Blueprint $table) {
    $table->id();
    $table->string('name');
    $table->string('slug')->unique();
    $table->foreignId('parent_id')->nullable()->constrained('brands')->nullOnDelete();
    $table->timestamps();
});
```

## Seed data

| Name | Slug | Parent |
|---|---|---|
| آرا | `ara` | — |
| آراکو | `arako` | آرا |
| پارسیان | `parsian` | — |
| نوین | `novin` | — |

Seeder: `BrandSeeder`.

## Current code gaps

Fixed:
- `show` endpoint added.
- Pagination added.
- Depth (max 3) and cycle validation added.
- Delete guard (409) for children/products.
- Unique slug generation.
- Standard `{ data }` envelope.
