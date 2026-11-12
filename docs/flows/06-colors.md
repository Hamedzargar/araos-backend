# 06 — Colors

- Flow ID: `catalog.colors`
- Status: draft
- Audience: Admin frontend
- Base path: `/admin/colors`
- Auth: `auth:admin-api`
- Permissions: `colors.view`, `colors.create`, `colors.edit`, `colors.delete`

## Purpose

Colors are a flat lookup list used by **product variations** (`products.color_id`). They are not used by bundles.

## Rules

- Flat list, no hierarchy.
- `name` is unique.
- `hex` must match `#RRGGBB`.
- `is_active` defaults to `true`.
- Delete is blocked (`409`) when the color is used by any product.
- Colors are product-only.

## 1. List colors

`GET /admin/colors`

Query:

| Param | Type | Description |
|---|---|---|
| `is_active` | bool | Filter by active flag. |
| `page` | int | Page number. |
| `per_page` | int | Page size, default `15`, max `100`. |

Response `200`:

```json
{
  "data": [
    {
      "id": 1,
      "name": "مشکی",
      "hex": "#000000",
      "is_active": true,
      "created_at": "1405/08/17 12:30",
      "updated_at": "1405/08/17 12:30"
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

## 2. Show a color

`GET /admin/colors/{color}`

Response `200`:

```json
{
  "data": {
    "id": 1,
    "name": "مشکی",
    "hex": "#000000",
    "is_active": true,
    "created_at": "1405/08/17 12:30",
    "updated_at": "1405/08/17 12:30"
  }
}
```

## 3. Create a color

`POST /admin/colors`

Payload:

```json
{
  "name": "سرمه‌ای",
  "hex": "#001F3F",
  "is_active": true
}
```

Validation:

| Field | Rules |
|---|---|
| `name` | required, string, max 255, unique `colors.name` |
| `hex` | required, string, regex `^#[0-9A-Fa-f]{6}$` |
| `is_active` | nullable, boolean |

Response `201`:

```json
{
  "data": {
    "id": 11,
    "name": "سرمه‌ای",
    "hex": "#001F3F",
    "is_active": true,
    "created_at": "1405/08/17 12:35",
    "updated_at": "1405/08/17 12:35"
  }
}
```

## 4. Update a color

`PUT /admin/colors/{color}`

Payload (all optional):

```json
{
  "name": "سرمه‌ای تیره",
  "hex": "#001A33",
  "is_active": false
}
```

Response `200`:

```json
{
  "data": {
    "id": 11,
    "name": "سرمه‌ای تیره",
    "hex": "#001A33",
    "is_active": false,
    "created_at": "1405/08/17 12:35",
    "updated_at": "1405/08/17 12:40"
  }
}
```

## 5. Delete a color

`DELETE /admin/colors/{color}`

Success: `204 No Content`.

Blocked `409`:

```json
{
  "error": {
    "code": "resource_in_use",
    "message": "Color is in use.",
    "details": { "usage": { "products": 8 } }
  }
}
```

## Schema / migration

Target table: `colors` in `create_product_reference_tables`.

```php
Schema::create('colors', function (Blueprint $table) {
    $table->id();
    $table->string('name')->unique();
    $table->string('hex', 7);
    $table->boolean('is_active')->default(true);
    $table->timestamps();

    $table->index('is_active');
});
```

`products.color_id` is added in the consolidated `create_product_tables` migration.

## Seed data

| Name | Hex |
|---|---|
| سفید | `#FFFFFF` |
| مشکی | `#000000` |
| خاکستری | `#808080` |
| قرمز | `#FF0000` |
| آبی | `#0000FF` |
| سبز | `#00A651` |
| زرد | `#FFD400` |
| نارنجی | `#FF7A00` |
| بنفش | `#7A00FF` |
| صورتی | `#FF69B4` |
| چند رنگ | `#FFFFFF` |

Seeder: `ColorSeeder`.

## Current code gaps

Fixed:
- `show` endpoint added.
- Pagination added.
- Delete guard (409) for products.
- Standard `{ data }` envelope.
