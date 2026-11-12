# 04 — Bundle Badges

- Flow ID: `catalog.bundle-badges`
- Status: draft
- Audience: Admin frontend
- Base path: `/admin/bundle-badges`
- Auth: `auth:admin-api`
- Permissions: `badges.view`, `badges.create`, `badges.edit`, `badges.delete`

## Purpose

Bundle badges are flat visual labels attached to bundles (e.g. پرفروش، جدید، تأمین‌کننده معتبر).

## Rules

- Flat list, no hierarchy.
- `slug` is server-generated and unique.
- `name` does not need to be unique.
- `color` is optional and must be `#RRGGBB`.
- `icon` is optional, max 50 characters.
- Delete is blocked (`409`) when the badge is attached to any bundle.
- Badges are bundle-only.

## 1. List badges

`GET /admin/bundle-badges`

Query:

| Param | Type | Description |
|---|---|---|
| `page` | int | Page number. |
| `per_page` | int | Page size, default `15`, max `100`. |

Response `200`:

```json
{
  "data": [
    { "id": 1, "name": "پرفروش", "slug": "porforush", "color": "#FF7A00", "icon": "fire" }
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

## 2. Show a badge

`GET /admin/bundle-badges/{badge}`

Response `200`:

```json
{ "data": { "id": 1, "name": "پرفروش", "slug": "porforush", "color": "#FF7A00", "icon": "fire" } }
```

## 3. Create a badge

`POST /admin/bundle-badges`

Payload:

```json
{
  "name": "جدید",
  "color": "#00A651",
  "icon": "sparkles"
}
```

Validation:

| Field | Rules |
|---|---|
| `name` | required, string, max 255 |
| `color` | nullable, string, regex `^#[0-9A-Fa-f]{6}$` |
| `icon` | nullable, string, max 50 |

`color` and `icon` are optional; the FE does not use them yet.

Response `201`:

```json
{ "data": { "id": 2, "name": "جدید", "slug": "jadid", "color": "#00A651", "icon": "sparkles" } }
```

## 4. Update a badge

`PUT /admin/bundle-badges/{badge}`

Payload (all optional):

```json
{
  "name": "جدیدترین",
  "color": "#0000FF",
  "icon": "star"
}
```

Response `200`:

```json
{ "data": { "id": 2, "name": "جدیدترین", "slug": "jadidtarin", "color": "#0000FF", "icon": "star" } }
```

## 5. Delete a badge

`DELETE /admin/bundle-badges/{badge}`

Success: `204 No Content`.

Blocked `409`:

```json
{
  "error": {
    "code": "resource_in_use",
    "message": "Badge is in use.",
    "details": { "usage": { "bundles": 2 } }
  }
}
```

## Schema / migration

Target table: `bundle_badges` in `create_bundle_reference_tables`.

```php
Schema::create('bundle_badges', function (Blueprint $table) {
    $table->id();
    $table->string('name');
    $table->string('slug')->unique();
    $table->string('color')->nullable();
    $table->string('icon')->nullable();
    $table->timestamps();
});
```

Pivot: `bundle_bundle_badge` (`bundle_id`, `bundle_badge_id`).

## Seed data

| Name | Slug | Color | Icon |
|---|---|---|---|
| پرفروش | `best-seller` | `#FF7A00` | `fire` |
| جدید | `new` | `#00A651` | `sparkles` |
| ویژه | `special` | `#7A00FF` | `star` |
| تأمین‌کننده معتبر | `trusted-supplier` | `#0000FF` | `shield-check` |
| پیشنهاد ویژه | `special-offer` | `#FF0000` | `tag` |

Seeder: `BundleBadgeSeeder`.

## Current code gaps

Fixed:
- `BundleBadge::bundles()` uses `bundle_bundle_badge`.
- `show` endpoint added.
- Pagination added.
- Delete guard (409) for bundles.
- Unique slug generation.
- Standard `{ data }` envelope.
