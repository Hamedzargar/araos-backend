# 07 — Units of Measure

- Flow ID: `catalog.units-of-measure`
- Status: draft
- Audience: Admin frontend
- Base path: `/admin/unit-of-measures`
- Auth: `auth:admin-api`
- Permissions: `unit-of-measures.view`, `unit-of-measures.create`, `unit-of-measures.edit`, `unit-of-measures.delete`

## Purpose

Units of measure are a flat lookup list used by products (`unit_of_measure_id`).

## Rules

- Flat list, no hierarchy.
- `name` is required.
- `symbol` is optional.
- ID `1` (`Count` / تعداد) is a system constant and cannot be deleted or renamed.
- Delete is blocked (`409`) when the unit is used by any product.
- Units of measure are product-only.

## 1. List units of measure

`GET /admin/unit-of-measures`

Query:

| Param | Type | Description |
|---|---|---|
| `page` | int | Page number. |
| `per_page` | int | Page size, default `15`, max `100`. |

Response `200`:

```json
{
  "data": [
    { "id": 1, "name": "Count", "symbol": "تعداد" },
    { "id": 2, "name": "Kilogram", "symbol": "کیلوگرم" }
  ],
  "meta": {
    "current_page": 1,
    "last_page": 1,
    "per_page": 15,
    "total": 2,
    "from": 1,
    "to": 2
  }
}
```

## 2. Show a unit of measure

`GET /admin/unit-of-measures/{uom}`

Response `200`:

```json
{ "data": { "id": 2, "name": "Kilogram", "symbol": "کیلوگرم" } }
```

## 3. Create a unit of measure

`POST /admin/unit-of-measures`

Payload:

```json
{
  "name": "Liter",
  "symbol": "لیتر"
}
```

Validation:

| Field | Rules |
|---|---|
| `name` | required, string, max 255 |
| `symbol` | nullable, string, max 50 |

`symbol` is optional; the FE displays `name` only.

Response `201`:

```json
{ "data": { "id": 6, "name": "Liter", "symbol": "لیتر" } }
```

## 4. Update a unit of measure

`PUT /admin/unit-of-measures/{uom}`

Payload (all optional):

```json
{
  "name": "Litre",
  "symbol": "لیتر"
}
```

Validation:

| Field | Rules |
|---|---|
| `name` | sometimes, required, string, max 255 |
| `symbol` | nullable, string, max 50 |

Blocked `422` when `id = 1`:

```json
{
  "error": {
    "code": "system_unit_protected",
    "message": "The Count unit is a system constant and cannot be renamed.",
    "details": {}
  }
}
```

Response `200`:

```json
{ "data": { "id": 6, "name": "Litre", "symbol": "لیتر" } }
```

## 5. Delete a unit of measure

`DELETE /admin/unit-of-measures/{uom}`

Success: `204 No Content`.

Blocked `409` when in use:

```json
{
  "error": {
    "code": "resource_in_use",
    "message": "Unit of measure is in use.",
    "details": {
      "usage": {
        "products": 4,
        "material_products": 2
      }
    }
  }
}
```

Blocked `422` when `id = 1`:

```json
{
  "error": {
    "code": "system_unit_protected",
    "message": "The Count unit is a system constant and cannot be deleted.",
    "details": {}
  }
}
```

## Schema / migration

Target table: `unit_of_measures` in `create_product_reference_tables`.

```php
Schema::create('unit_of_measures', function (Blueprint $table) {
    $table->id();
    $table->string('name');
    $table->string('symbol')->nullable();
    $table->timestamps();
});
```

`products.unit_of_measure_id` is added in the consolidated `create_product_tables` migration.

## Seed data

| ID | Name | Symbol |
|---|---|---|
| 1 | تعداد | عدد |
| 2 | کیلوگرم | کیلوگرم |
| 3 | گرم | گرم |
| 4 | لیتر | لیتر |
| 5 | متر | متر |
| 6 | بسته | بسته |
| 7 | جعبه | جعبه |
| 8 | دست | دست |
| 9 | قطعه | قطعه |

Seeder: `UnitOfMeasureSeeder`.

## Current code gaps

Fixed:
- `show` endpoint added.
- Pagination added.
- Delete guard (409) for products.
- `id = 1` protected from delete/rename.
- Standard `{ data }` envelope.
