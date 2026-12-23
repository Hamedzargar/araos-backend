# Persian Terminology Dictionary

Canonical English → Persian terms for the AraOS API and frontend. Use these
terms in every new user-facing string (permission labels, validation attributes,
enum labels, error/notification messages, views, seeders, docs). Do not
introduce synonyms.

## Core terms

| English | Persian | Notes |
|---|---|---|
| Bundle | محصول | The sellable ODM/OEM package. Do **not** use پک، باندل، پکیج. |
| Product | کالا | A product / variation. Do **not** use محصول. |
| Variation | تنوع | A product variation (`parent_id` not null). |
| Inquiries | قیمت‌گذاری خرید | Supply-side inquiry module (supply roles; `inquiries` module key). |
| Price-inquiries | استعلام کالا | 24h manual price inquiry (`price-inquiries.*`, `sales.price-inquiries.*`). |
| Sale-pricing | قیمت‌گذاری فروش | Sale-side pricing module (`sale-pricing.*`). |

## Related terms

| English | Persian |
|---|---|
| Bundle category | دسته‌بندی محصول |
| Bundle tag | برچسب محصول |
| Bundle badge | نشان محصول |
| Bundle type | نوع محصول |
| Product category | دسته‌بندی کالا |
| Product type | نوع کالا |
| Product file | فایل کالا |
| Custom product | کالای سفارشی |
| Supplier | تأمین‌کننده |
| Supply | تأمین |
| Pre-invoice | پیش‌فاکتور |
| Invoice | فاکتور |
| Lead | لید |
| Customer | مشتری |

## Do not translate as Bundle

These words contain بسته but are **not** the Bundle entity:

- `بسته‌بندی` — packaging (e.g. supplier work area, category name).
- `بسته شده` / `بسته` — closed (coupon budget, showroom slot, production slot).

## Where to apply

- `config/permissions.php` — module and permission labels.
- `config/settings.php` — settings labels.
- `lang/fa/validation.php` — validation attributes.
- `app/Enums/*` — enum labels.
- `app/Actions/**`, `app/Notifications/**`, `app/Http/Requests/**`,
  `app/Http/Controllers/**` — error and notification messages.
- `resources/views/**` — PDF/print templates.
- `database/seeders/**` — seeded labels (not demo content names).
- `docs/**` — flow docs and topical docs.

## Migration note

Renaming permission labels is display-only; permission **names** (e.g.
`bundles.view`, `price-inquiries.view`) are code contracts and
must not change.
