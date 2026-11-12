# 02 — Bundle Categories

- Flow ID: `catalog.bundle-categories`
- Status: draft
- Audience: Admin frontend
- Base path: `/admin/bundle-categories`
- Auth: `auth:admin-api`
- Permissions: `categories.view`, `categories.create`, `categories.edit`, `categories.delete`

## Purpose

Bundle categories classify **bundles**. They are a separate taxonomy from product categories.

## Rules

- Hierarchical, max depth **3** (root → child → grandchild).
- A node cannot be its own parent or a descendant of itself.
- `slug` is server-generated and unique.
- `name` does not need to be unique.
- Delete is blocked (`409`) when the category has children or bundles.
- Bundles reference bundle categories through `bundles.bundle_category_id` only.

## 1. List bundle categories

`GET /admin/bundle-categories`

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
      "name": "پکیج‌های تبلیغاتی",
      "slug": "promotional-packages",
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

## 2. Show a bundle category

`GET /admin/bundle-categories/{category}`

Response `200`:

```json
{
  "data": {
    "id": 1,
    "name": "پکیج‌های تبلیغاتی",
    "slug": "promotional-packages",
    "parent_id": null,
    "parent": null,
    "children": []
  }
}
```

## 3. Create a bundle category

`POST /admin/bundle-categories`

Payload:

```json
{
  "name": "پکیج هدیه سازمانی",
  "parent_id": 1
}
```

Validation:

| Field | Rules |
|---|---|
| `name` | required, string, max 255 |
| `parent_id` | nullable, integer, exists `bundle_categories.id`, not self, not descendant, depth ≤ 3 |

Response `201`:

```json
{
  "data": {
    "id": 2,
    "name": "پکیج هدیه سازمانی",
    "slug": "package-hediye-sazmani",
    "parent_id": 1,
    "parent": { "id": 1, "name": "پکیج‌های تبلیغاتی", "slug": "promotional-packages", "parent_id": null },
    "children": []
  }
}
```

## 4. Update a bundle category

`PUT /admin/bundle-categories/{category}`

Payload (all optional):

```json
{
  "name": "پکیج‌های هدیه سازمانی",
  "parent_id": 1
}
```

Response `200`:

```json
{
  "data": {
    "id": 2,
    "name": "پکیج‌های هدیه سازمانی",
    "slug": "package-haye-hediye-sazmani",
    "parent_id": 1,
    "parent": { "id": 1, "name": "پکیج‌های تبلیغاتی", "slug": "promotional-packages", "parent_id": null },
    "children": []
  }
}
```

## 5. Delete a bundle category

`DELETE /admin/bundle-categories/{category}`

Success: `204 No Content`.

Blocked `409`:

```json
{
  "error": {
    "code": "resource_in_use",
    "message": "Bundle category is in use.",
    "details": {
      "usage": {
        "children": 1,
        "bundles": 3
      }
    }
  }
}
```

## State / side effects

- Deleting a node with children or bundles is blocked.
- Bundles keep `bundle_category_id`; product categories are not involved.

## Schema / migration

Target table: `bundle_categories` in `create_bundle_reference_tables`.

```php
Schema::create('bundle_categories', function (Blueprint $table) {
    $table->id();
    $table->string('name');
    $table->string('slug')->unique();
    $table->foreignId('parent_id')->nullable()->constrained('bundle_categories')->nullOnDelete();
    $table->timestamps();
});
```

## Seed data

| Parent | Children |
|---|---|
| پکیج‌های هدیه (`gift-packages`) | هدایای مناسبتی (`occasion-gifts`), هدایای سازمانی (`corporate-gifts`) |
| پکیج‌های خوش‌آمدگویی (`welcome-packages`) | — |
| پکیج‌های سفارشی (`custom-packages`) | — |

Seeder: `BundleCategorySeeder`.

## Current code gaps

Fixed:
- `BundleCategory::bundles()` uses `bundle_category_id`.
- `show` endpoint added.
- Pagination added.
- Depth (max 3) and cycle validation added.
- Delete guard (409) for children/bundles.
- Unique slug generation.
- Standard `{ data }` envelope.
