# 03 — Bundle Tags

- Flow ID: `catalog.bundle-tags`
- Status: draft
- Audience: Admin frontend
- Base path: `/admin/bundle-tags`
- Auth: `auth:admin-api`
- Permissions: `tags.view`, `tags.create`, `tags.edit`, `tags.delete`

## Purpose

Bundle tags are flat labels attached to bundles (e.g. پرفروش، ویژه، جدید).

## Rules

- Flat list, no hierarchy.
- `slug` is server-generated and unique.
- `name` does not need to be unique.
- Delete is blocked (`409`) when the tag is attached to any bundle.
- Tags are bundle-only.

## 1. List tags

`GET /admin/bundle-tags`

Query:

| Param | Type | Description |
|---|---|---|
| `page` | int | Page number. |
| `per_page` | int | Page size, default `15`, max `100`. |

Response `200`:

```json
{
  "data": [
    { "id": 1, "name": "پرفروش", "slug": "porforush" }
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

## 2. Show a tag

`GET /admin/bundle-tags/{tag}`

Response `200`:

```json
{ "data": { "id": 1, "name": "پرفروش", "slug": "porforush" } }
```

## 3. Create a tag

`POST /admin/bundle-tags`

Payload:

```json
{ "name": "پیشنهاد ویژه" }
```

Validation:

| Field | Rules |
|---|---|
| `name` | required, string, max 255 |

Response `201`:

```json
{ "data": { "id": 2, "name": "پیشنهاد ویژه", "slug": "pishnahad-vizhe" } }
```

## 4. Update a tag

`PUT /admin/bundle-tags/{tag}`

Payload:

```json
{ "name": "پیشنهادهای ویژه" }
```

Response `200`:

```json
{ "data": { "id": 2, "name": "پیشنهادهای ویژه", "slug": "pishnahad-haye-vizhe" } }
```

## 5. Delete a tag

`DELETE /admin/bundle-tags/{tag}`

Success: `204 No Content`.

Blocked `409`:

```json
{
  "error": {
    "code": "resource_in_use",
    "message": "Tag is in use.",
    "details": { "usage": { "bundles": 4 } }
  }
}
```

## Schema / migration

Target table: `bundle_tags` in `create_bundle_reference_tables`.

```php
Schema::create('bundle_tags', function (Blueprint $table) {
    $table->id();
    $table->string('name');
    $table->string('slug')->unique();
    $table->timestamps();
});
```

Pivot: `bundle_bundle_tag` (`bundle_id`, `bundle_tag_id`).

## Seed data

| Name | Slug |
|---|---|
| خوش آمدگویی | `welcome` |
| هدیه یلدا | `yalda-gift` |
| هدیه نوروز | `nowruz-gift` |
| هدیه تولد | `birthday-gift` |
| هدیه عروسی | `wedding-gift` |
| هدیه سازمانی | `corporate-gift` |
| پرفروش | `best-seller` |
| ویژه | `special` |
| جدید | `new` |

Seeder: `BundleTagSeeder`.

## Current code gaps

Fixed:
- `BundleTag::bundles()` uses `bundle_bundle_tag`.
- `show` endpoint added.
- Pagination added.
- Delete guard (409) for bundles.
- Unique slug generation.
- Standard `{ data }` envelope.
