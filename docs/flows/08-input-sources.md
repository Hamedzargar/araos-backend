# 08 — Input Sources

- Flow ID: `marketing.input-sources`
- Status: draft
- Audience: Admin frontend
- Base path: `/admin/input-sources`
- Auth: `auth:admin-api`
- Permissions: `marketing.settings.view`, `marketing.settings.manage`

## Purpose

Input sources are a flat lookup list used by **leads** (`leads.input_source_id`) to record where the lead came from.

## Rules

- Flat list, no hierarchy.
- `name` is required.
- `description` is optional.
- `is_active` defaults to `true`.
- `score` (nullable integer `0..10`) is used by lead scoring when the
  `input_source` dropdown type is marked `scored` in `marketing.dropdowns`
  (flow 30). Returned by `InputSourceResource`.
- Delete is blocked (`409`) when the source is used by any lead.
- Input sources are marketing-only and use the marketing settings permissions
  (`marketing.settings.view` / `marketing.settings.manage`).
- **v2:** `requires_referrer` / `requires_other_name` (boolean). When `true`, the
  lead form requires `referrer_name` + `referrer_phone` / `other_channel_name`.
  Both are returned by `InputSourceResource`.

## 1. List input sources

`GET /admin/input-sources`

Query:

| Param | Type | Description |
|---|---|---|
| `page` | int | Page number. |
| `per_page` | int | Page size, default `15`, max `100`. |

Response `200`:

```json
{
  "data": [
    {
      "id": 1,
      "name": "اینستاگرام",
      "description": "ورودی از صفحه اینستاگرام",
      "is_active": true,
      "score": null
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

## 2. Show an input source

`GET /admin/input-sources/{inputSource}`

Response `200`:

```json
{
  "data": {
    "id": 1,
    "name": "اینستاگرام",
    "description": "ورودی از صفحه اینستاگرام",
    "is_active": true,
    "score": null
  }
}
```

## 3. Create an input source

`POST /admin/input-sources`

Payload:

```json
{
  "name": "نمایشگاه",
  "description": "ورودی از نمایشگاه‌ها و رویدادها",
  "is_active": true
}
```

Validation:

| Field | Rules |
|---|---|
| `name` | required, string, max 255 |
| `description` | nullable, string |
| `is_active` | nullable, boolean |
| `score` | nullable, integer, min 0, max 10 |

Response `201`:

```json
{
  "data": {
    "id": 13,
    "name": "نمایشگاه",
    "description": "ورودی از نمایشگاه‌ها و رویدادها",
    "is_active": true,
    "score": null
  }
}
```

## 4. Update an input source

`PUT /admin/input-sources/{inputSource}`

Payload (all optional):

```json
{
  "name": "نمایشگاه و رویداد",
  "description": "ورودی از نمایشگاه‌ها، رویدادها و کنفرانس‌ها",
  "is_active": false
}
```

Response `200`:

```json
{
  "data": {
    "id": 13,
    "name": "نمایشگاه و رویداد",
    "description": "ورودی از نمایشگاه‌ها، رویدادها و کنفرانس‌ها",
    "is_active": false
  }
}
```

## 5. Delete an input source

`DELETE /admin/input-sources/{inputSource}`

Success: `204 No Content`.

Blocked `409`:

```json
{
  "error": {
    "code": "resource_in_use",
    "message": "Input source is in use.",
    "details": { "usage": { "leads": 6 } }
  }
}
```

## Schema / migration

Target table: `input_sources` in `create_marketing_reference_tables`.

```php
Schema::create('input_sources', function (Blueprint $table) {
    $table->id();
    $table->string('name');
    $table->text('description')->nullable();
    $table->boolean('is_active')->default(true);
    $table->timestamps();
});
```

`leads.input_source_id` is added in the consolidated `create_leads_tables` migration.

## Seed data

Keep the current 12 sources:

| Name |
|---|
| اینستاگرام |
| وب‌سایت |
| گوگل |
| تلگرام |
| واتساپ |
| لینکدین |
| نمایشگاه و رویداد |
| معرفی مشتریان |
| تماس تلفنی |
| بازاریابی ایمیلی |
| یوتیوب |
| سایر |

Seeder: `InputSourceSeeder`.

## Current code gaps

Fixed:
- `show` endpoint added.
- Delete guard (409) for leads.
- Standard `{ data }` envelope.
