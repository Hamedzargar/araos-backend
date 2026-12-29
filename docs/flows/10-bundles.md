# 10 — Bundles (محصولات)

- Flow ID: `catalog.bundles`
- Status: draft
- Audience: Admin frontend
- Base path: `/admin/bundles`
- Auth: `auth:admin-api`
- Permissions: `bundles.view`, `bundles.manage`, `bundles.manage.own`, `bundles.settings.view`, `bundles.settings.manage`

## Purpose

Bundles are the **sellable packages**. Products are components; a bundle combines product variations into a package that can be sold.

## Rules

- `bundle_type`: `odm | oem`.
- Bundle permissions:
  - `bundles.view` — view all bundles.
  - `bundles.manage` — view all and manage all bundles (create/edit/delete/archive).
  - `bundles.manage.own` — view and manage only bundles where `created_by = current admin`.
  - `bundles.view` + `bundles.manage.own` — view all bundles, manage only own bundles.
  - `bundles.manage.own` alone — own bundles are listed and can be managed.
  - `bundles.manage.own` own means record ownership (`created_by`), not component assignment.
- **ODM** is simple: no `alternative`, no `custom_design`.
- **OEM** can have `alternative` and/or `custom_design`.
- BOM products must be variations and **non-brandable**.
- Brandings must be variations and **brandable**.
- BOM and branding sets are **disjoint**.
- `custom_design` is only allowed on products that have files.
- `check_mode = mandatory` marks a BOM item whose file is checked in the supply order. If **any** alternative is chosen in the order, every mandatory item goes to design first; otherwise supply checks it first.
  - Example: A = mandatory, B has alternative C. Customer chooses C → A goes to design first.
- The same product can appear in multiple BOM nodes, but avoid it in seed data.
- Media: `featured_image` + `brief_gallery`; `gallery` is supported but optional.
- `bundle_badge_ids` is optional (FE does not send it).
- `short_description`, `long_description`, `unit_packing_time_min` are optional.
- The FE requires `moq` and `brandings`; the API allows them to be null.
- `assemble_time` / `extra_fees` belong to the **operation flow** (`PUT /admin/operation/bundles/{bundle}`), not bundle creation.
- Delete/archive is allowed until the bundle is used in an **invoice** (pre-invoice is okay).
- Bundles use `bundle_category_id` only; product categories are not used.
- Inquiries are auto-created on create/edit for every BOM node (any depth), alternative, and branding.
- `is_sellable` is derived from pricing + operation.
- **Pricing:** the base bundle price uses default BOM products (`custom_design` included); optional brandings and alternatives are excluded. `alternatives` are only used when `change_type = alternative`. The sale-pricing page exposes base `nodes`, optional `brandings`, and `alternatives` separately, and supports a price simulator. See `docs/sale-pricing.md` §3 and §6.5–6.6.

## 1. List bundles

`GET /admin/bundles`

Query:

| Param | Type | Description |
|---|---|---|
| `search` | string | Matches bundle name. |
| `bundle_category_id` | int | Filter by bundle category. |
| `bundle_type` | `odm` \| `oem` | Filter by bundle type. |
| `is_sellable` | bool | Filter by sellable flag. |
| `bundle_tag_id` | int | Filter bundles that have this tag. |
| `bundle_badge_id` | int | Filter bundles that have this badge. |
| `in_stock_only` | bool | `1` returns sellable bundles. |
| `archived` | bool | `1` returns archived bundles; default returns non-archived. |
| `sort` | string | `price_asc`, `price_desc`, `oldest`, or default newest. Price sort uses `COALESCE(bundle_price, price)` with nulls last. |
| `page` | int | Page number. |
| `per_page` | int | Page size, default `15`, max `100`. |

Response `200`:

```json
{
  "data": [
    {
      "id": 1,
      "name": "مهنا",
      "slug": "mohana",
      "bundle_sepidar_code": "BND-0001",
      "bundle_type": "odm",
      "bundle_type_label": "ODM",
      "is_archived": false,
      "is_sellable": true,
      "price": 120000,
      "bundle_price": 194400,
      "lead_time_normal": 8,
      "lead_time_vip": 2,
      "minimum_order_quantity": 100,
      "moq": { "level_one": 100, "level_two": 200, "level_three": 300 },
      "bundle_category": { "id": 1, "name": "پکیج‌های هدیه", "slug": "gift-packages" },
      "products_count": 4,
      "created_by": 3,
      "creator": { "id": 3, "full_name": "Prod Admin" }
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

### Shop filters

`GET /admin/bundles/shop-filters`

Permission: `bundles.view` (same as the bundle listing).

Returns the filter options for the storefront:

```json
{
  "data": {
    "categories": [{ "id": 1, "name": "پکیج‌های هدیه", "slug": "gift-packages" }],
    "tags": [{ "id": 1, "name": "پرفروش", "slug": "best-seller" }],
    "badges": [{ "id": 1, "name": "پرفروش", "slug": "best-seller", "color": "#FF7A00", "icon": "fire" }]
  }
}
```

- `categories` only includes categories that have at least one non-archived bundle.
- `tags` and `badges` include all defined rows (even if unused).

## 2. Show a bundle

`GET /admin/bundles/{bundle}`

Response `200`:

```json
{
  "data": {
    "id": 1,
    "name": "مهنا",
    "slug": "mohana",
    "bundle_sepidar_code": "BND-0001",
    "bundle_type": "odm",
    "short_description": "پکیج هدیه مهنا",
    "long_description": "پکیج هدیه مهنا با اقلام منتخب",
    "site_description": "پکیج هدیه مهنا",
    "sale_description": "پکیج هدیه مهنا",
    "brief_description": "پکیج مهنا",
    "moq": { "level_one": 100, "level_two": 200, "level_three": 300 },
    "minimum_order_quantity": 100,
    "unit_packing_time_min": 30,
    "is_archived": false,
    "is_sellable": true,
    "bundle_category": { "id": 1, "name": "پکیج‌های هدیه", "slug": "gift-packages" },
    "tags": [{ "id": 1, "name": "پرفروش", "slug": "best-seller" }],
    "badges": [{ "id": 1, "name": "پرفروش", "slug": "best-seller", "color": "#FF7A00", "icon": "fire" }],
    "bom": [
      {
        "id": 1,
        "product_id": 10,
        "quantity": 1,
        "check_mode": "mandatory",
        "is_changeable": false,
        "change_type": null,
        "alternatives": [],
        "product": {
          "id": 10,
          "name": "جعبه مقوایی - خاکستری",
          "slug": "cardboard-box-gray",
          "sku": "ap-9-10",
          "product_type": "printed",
          "product_type_label": "چاپی",
          "is_brandable": false,
          "category": { "id": 1, "name": "جعبه", "slug": "box" },
          "category_path": "جعبه",
          "unit_of_measure": { "id": 1, "name": "تعداد", "symbol": "عدد" },
          "color": { "id": 3, "name": "خاکستری", "hex": "#808080" },
          "brand": null,
          "weight": 0.2,
          "length": 20,
          "width": 15,
          "height": 10,
          "material": "مقوا",
          "short_description": "جعبه مقوایی",
          "long_description": "جعبه مقوایی درب‌دار",
          "has_files": true,
          "featured_image": "https://example.test/storage/10/sample.svg"
        },
        "children": []
      },
      {
        "id": 2,
        "product_id": 11,
        "quantity": 1,
        "check_mode": "normal",
        "is_changeable": true,
        "change_type": "alternative",
        "alternatives": [
          {
            "product_id": 12,
            "quantity": 1,
            "product": { "id": 12, "name": "جعبه مقوایی - سفید", "sku": "ap-9-12" }
          }
        ],
        "product": { "id": 11, "name": "جعبه مقوایی - مشکی", "sku": "ap-9-11" },
        "children": []
      }
    ],
    "brandings": [
      {
        "id": 1,
        "product_id": 1,
        "width": 10,
        "height": 5,
        "mockup_media_id": null,
        "description": "چاپ لوگو",
        "product": {
          "id": 1,
          "name": "پلاک - طلایی",
          "slug": "plaque-gold",
          "featured_image": "https://example.test/storage/1/sample.svg",
          "product_type": "general",
          "is_brandable": true,
          "category": { "id": 1, "name": "پلاک", "slug": "plaque" },
          "category_path": "پلاک",
          "unit_of_measure": { "id": 1, "name": "تعداد", "symbol": "عدد" }
        }
      }
    ],
    "featured_image": "https://example.test/storage/1/sample.svg",
    "featured_image_id": 1,
    "brief_gallery": [{ "id": 2, "url": "https://example.test/storage/2/sample.svg" }],
    "price": 120000,
    "supply_price_dollar": 0.43,
    "sale_price": 180000,
    "sale_price_dollar": 0.65,
    "bundle_price": 194400,
    "bundle_price_dollar": 0.7,
    "profit_margin": 33.33,
    "lead_time_normal": 8,
    "lead_time_vip": 2,
    "need_sale_review": false,
    "price_computed_at": "1405/08/17 12:30",
    "created_by": 3,
    "creator": { "id": 3, "full_name": "Prod Admin" }
  }
}
```

BOM item fields:

- `quantity` is returned as a number (e.g. `1`, not `"1.0000"`).
- `product` is the product summary for the BOM node (loaded on `index` and `show`).
- `alternatives[].product` is the same product summary for each alternative.
- `nodes` is the flat pricing breakdown: base BOM rows (`included_in_base_price = true`), optional brandings (`optional = true`), and alternatives (`included_in_base_price = false`, `price_delta`). See `docs/sale-pricing.md` §6.5.
- `product` summary fields: `id`, `name`, `slug`, `sku`, `product_type`,
  `product_type_label`, `is_brandable`, `category`, `category_path`,
  `unit_of_measure`, `color` (`{ id, name, hex }` or `null`), `brand`
  (`{ id, name }` or `null`), `weight`, `length`, `width`, `height` (numbers or
  `null`), `material`, `short_description`, `long_description`, `has_files`,
  `featured_image`.
- Branding `product` summary fields: `id`, `name`, `slug`, `featured_image`,
  `product_type`, `is_brandable`, `category`, `category_path`, `unit_of_measure`.

## 3. Product options for BOM / branding

`GET /admin/bundles/product-options`

Query:

| Param | Type | Description |
|---|---|---|
| `search` | string | Matches variation name, SKU, or parent name. |
| `parent_id` | int | Filter by root product. |
| `is_brandable` | bool | `0` for BOM, `1` for branding. |
| `page` | int | Page number. |
| `per_page` | int | Page size, default `25`, max `100`. |

- Archived products are excluded.
- BOM selector: `?is_brandable=0`
- Branding selector: `?is_brandable=1`

Response `200`:

```json
{
  "data": [
    {
      "id": 10,
      "name": "جعبه مقوایی - خاکستری",
      "parent_id": 9,
      "parent_name": "جعبه مقوایی",
      "variation_name": "خاکستری",
      "sku": "ap-9-10",
      "product_type": "printed",
      "is_brandable": false,
      "can_be_branded": false,
      "has_files": true,
      "unit_of_measure": { "id": 1, "name": "تعداد", "symbol": "عدد" },
      "color": { "id": 3, "name": "خاکستری", "hex": "#808080" }
    }
  ],
  "meta": {
    "current_page": 1,
    "last_page": 1,
    "per_page": 25,
    "total": 1,
    "from": 1,
    "to": 1
  }
}
```

## 4. Create a bundle

`POST /admin/bundles`

Payload:

```json
{
  "name": "مهنا",
  "slug": "mohana",
  "bundle_sepidar_code": "BND-0001",
  "bundle_type": "odm",
  "short_description": "پکیج هدیه مهنا",
  "long_description": "پکیج هدیه مهنا با اقلام منتخب",
  "site_description": "پکیج هدیه مهنا",
  "sale_description": "پکیج هدیه مهنا",
  "brief_description": "پکیج مهنا",
  "moq": { "level_one": 100, "level_two": 200, "level_three": 300 },
  "minimum_order_quantity": 100,
  "unit_packing_time_min": 30,
  "bundle_category_id": 1,
  "bundle_tag_ids": [1, 2],
  "bundle_badge_ids": [1],
  "featured_media_id": 1,
  "gallery_media_ids": [4, 5],
  "brief_gallery_media_ids": [2, 3],
  "bom": [
    {
      "product_id": 10,
      "quantity": 1,
      "check_mode": "mandatory",
      "is_changeable": false,
      "change_type": null,
      "alternatives": null,
      "children": []
    },
    {
      "product_id": 11,
      "quantity": 1,
      "check_mode": "normal",
      "is_changeable": true,
      "change_type": "alternative",
      "alternatives": [{ "product_id": 12, "quantity": 1 }],
      "children": []
    }
  ],
  "brandings": [
    {
      "product_id": 1,
      "width": 10,
      "height": 5,
      "mockup_media_id": null,
      "description": "چاپ لوگو"
    }
  ]
}
```

Validation:

| Field | Rules |
|---|---|
| `name` | required, string, max 255 |
| `bundle_sepidar_code` | nullable, string, max 255, unique |
| `bundle_type` | required, `odm` or `oem` |
| `bundle_category_id` | required, exists `bundle_categories.id` |
| `moq.level_one/two/three` | nullable, integer, min 0 |
| `minimum_order_quantity` | nullable, integer, min 1 |
| `bom` | required, array, min 1 |
| `bom.*.product_id` | required, variation, **non-brandable** |
| `bom.*.check_mode` | `normal` or `mandatory` |
| `bom.*.change_type` | `alternative`, `custom_design`, or null |
| `bom.*.alternatives.*.product_id` | required, variation, **non-brandable** |
| `bom.*.children.*` | same rules as BOM nodes |
| `brandings.*.product_id` | required, variation, **brandable** |
| `brandings.*.width/height` | nullable, numeric, min 0 |
| `brandings.*.mockup_media_id` | nullable, exists `media.id` |

Business validation:
- `custom_design` only when the product has files.
- ODM cannot use `alternative` or `custom_design`.
- BOM and branding product sets are disjoint.

Response `201`:

```json
{ "data": { "id": 1, "name": "مهنا", "slug": "mohana" } }
```

## 5. Update a bundle

`PUT /admin/bundles/{bundle}`

Payload: same as create, all optional. When `bom` or `brandings` is present, it replaces the set.

Response `200`:

```json
{ "data": { "id": 1, "name": "مهنا", "slug": "mohana" } }
```

## 6. Archive / unarchive a bundle

`POST /admin/bundles/{bundle}/archive`

`POST /admin/bundles/{bundle}/unarchive`

No body. Archive sets `is_archived = true`; unarchive sets `is_archived = false`.
Unarchiving a bundle also unarchives the products (and their variations) it uses,
so the bundle never stays active while its products are archived.
Archived bundles are excluded from all flow queries (bundle listing default,
operation bundles, sale pricing, sale price inquiry, pre-invoice creation).

Response `200`:

```json
{ "data": { "id": 1, "is_archived": true } }
```

## 6.1 Change bundle owner (super-admin only)

`PUT /admin/bundles/{bundle}/owner`

```json
{ "created_by": 5 }
```

- `created_by` required, exists `admins.id`.
- Only **super-admin** can call this; other admins get `403`.
- Updates the bundle's `created_by` (ownership) and returns the refreshed
  bundle resource (`created_by`, `creator`).

## 7. Delete a bundle

`DELETE /admin/bundles/{bundle}`

- **Super-admin only**; other admins get `403`.
- Soft delete only; hard delete is never allowed (even for super-admin).
- The bundle must be **archived first**; otherwise `422` `bundle_not_archived`.
- Also disables inquiries for products no longer used by another bundle.

Success: `204 No Content`.

## 8. Tags and badges

Tags and badges are set through `bundle_tag_ids` / `bundle_badge_ids` on create/update. The old attach/detach endpoints were removed (unused by FE).

## 9. Operation (separate flow)

`GET /admin/operation/bundles` — `operation-bundles.view`

Query: `search`, `bundle_category_id`, `status` (`completed` | `pending`),
`per_page`.

List items (`OperationBundleResource`): `id`, `name`, `bundle_sepidar_code`,
`bundle_type`, `bundle_type_label`, `bundle_category`, `bundle_price { dollar, rial }`,
`lead_time_normal`, `lead_time_vip`, `status`, `created_at`, `updated_at`.
`bundle_price` is the calculated final price (dollar source, rial derived at the
current rate); both values are `null` when the bundle has no price yet.
`lead_time_normal` / `lead_time_vip` are the chosen supplier's max normal/vip
days (render as `normal(vip)`, e.g. `8(2)`). `status` is `completed` when both
`assemble_time` and `extra_fees` are set, otherwise `pending`.

`GET /admin/operation/bundles/stats` — `operation-bundles.view`

Returns `{ "data": { "total": 10, "pending": 4, "completed": 6 } }` for
non-archived bundles (counts match the `status` filter).

`GET /admin/operation/bundles/{bundle}` — `operation-bundles.view`

`PUT /admin/operation/bundles/{bundle}` — `operation-bundles.manage`

Payload:

```json
{
  "assemble_time": 60,
  "extra_fees": 8,
  "operation_description": "زمان مونتاژ و درصد هزینه اضافی"
}
```

`assemble_time` and `extra_fees` are required for `is_sellable`.

### Detail response — summary box

`GET /admin/operation/bundles/{bundle}` returns `{ "bundle": { ... } }`. The
summary box is built from these existing fields (dollar is the calculation
source; rial is derived at the current rate):

| Box label | Field | Rule |
|---|---|---|
| قیمت تامین (انتخابی) | `supply_price` | Σ chosen (primary) supplier `last_quoted_price_dollar` × BOM/branding quantity |
| هزینه خدمات | `extra_fees_amount` | `bundle_price.rial − sale_price.rial`; `null` until `extra_fees` and `sale_price` exist |
| قیمت فروش | `sale_price` | Σ inquiry `sale_price_dollar` × BOM/branding quantity |
| قیمت کل | `bundle_price` | `sale_price × (1 + extra_fees / 100)`, rounded to 2 decimals in dollar |
| حاشیه سود باندل | `profit_margin` | `(sale_price − supply_price) / sale_price × 100` |
| زمان تامین | `lead_time` | max chosen (primary) supplier **systematic** `supplier_quotes` lead time across BOM + brandings |

- `lead_time` ignores manual price-inquiry lead times (`price_inquiry_quotes`).
  It is `null` when no chosen supplier has a systematic lead time.
- `extra_fees_amount` is `null` when `extra_fees` or `sale_price` is not set.
- `process_time` is currently a fixed `1` (placeholder).
- Alternatives are not included in the box or in `lead_time` (defaults only).


## BOM tree structure

```json
{
  "product_id": 10,
  "quantity": 1,
  "check_mode": "mandatory",
  "is_changeable": false,
  "change_type": null,
  "alternatives": null,
  "children": [
    {
      "product_id": 11,
      "quantity": 1,
      "check_mode": "normal",
      "is_changeable": true,
      "change_type": "alternative",
      "alternatives": [{ "product_id": 12, "quantity": 1 }],
      "children": []
    }
  ]
}
```

- `check_mode = mandatory`: design file must be re-uploaded in the supply order when an alternative is chosen for another item.
- `change_type = alternative`: `alternatives[]` must be present.
- `change_type = custom_design`: product must have files.
- `children[]`: recursive BOM nodes.

## Seed data

Five bundles:

| # | Name | Type | MOQ | BOM pattern | Brandings | Category |
|---|---|---|---|---|---|---|
| 1 | مهنا | ODM | 100/200/300 | simple | 2 brandable | gift-packages |
| 2 | چله نشین | ODM | 200/400/600 | simple | 2 brandable | welcome-packages |
| 3 | آراما | OEM | 50/100/150 | alternative | 2 brandable | custom-packages |
| 4 | شب آواز | OEM | 150/300/450 | alternative + custom design | 2 brandable | gift-packages |
| 5 | پکیج ساده | ODM | 25/50/75 | simple | none | custom-packages |

Rules for the seed:
- `custom_design` products have files.
- BOM/alternatives use non-brandable variations.
- Brandings use brandable variations.
- No product repeated in BOM.
- Media: `featured_image` + `brief_gallery`, no `gallery`.

## Current code gaps

Fixed:
- `bundles.category_id` removed; bundles use `bundle_category_id` only.
- `BundleController::index` filters by `bundle_category_id`.
- `BundleController::index`/`show` load `bundleCategory`.
- `BundleResource` no longer exposes `category`.
- `BundleCategory::bundles()` uses `bundle_category_id`.
- `BundleTag::bundles()` / `BundleBadge::bundles()` use the correct pivots.
- `ValidatesBundleProducts` enforces:
  - BOM non-brandable.
  - `custom_design` requires files.
  - ODM cannot use `alternative` / `custom_design`.
  - BOM and branding sets disjoint.
- `BundleSeeder` rewritten with the 5-bundle matrix.
- `BundleController` uses the standard `{ data }` envelope.

- `BundleController::index` eager-loads BOM/brandings; `BundlePricingCalculator` uses loaded relations.
- `DemoCatalogSeeder` follows the BOM/branding rules.

## Confirmed decisions

1. Five bundles total.
2. ODM is simple; OEM can have alternative/custom design.
3. MOQ values above.
4. Fifth bundle name: `پکیج ساده`.
5. Media: featured + brief, no gallery.
6. `assemble_time` / `extra_fees` stay in the operation flow.
7. UoM merged to a single `unit_of_measure_id`.
8. `is_active` is removed from bundles. Only `is_archived` and soft delete
   remain; `is_sellable` stays derived.
9. Archive/unarchive use separate endpoints (`/archive`, `/unarchive`) under
   `bundles.manage` / `bundles.manage.own`. `is_archived` is not accepted on
   create/update.
10. Archived bundles are excluded from all flow queries; the admin listing
    defaults to non-archived and supports `archived=1`.
11. Hard delete is never allowed.
12. `bundle_sepidar_code` is a nullable unique bundle field.
13. The bundle listing exposes `bundle_sepidar_code`, `lead_time_normal` and
    `lead_time_vip` (max chosen-supplier normal/vip days across the default BOM
    lines; render as `normal(vip)`, e.g. `8(2)`). `price` is the calculated
    supply cost (rial) and `bundle_price` is the calculated final price (rial).
14. The operation listing (`GET /admin/operation/bundles`) exposes `status`
    (`completed` | `pending`) and `GET /admin/operation/bundles/stats` returns
    the status counts.
15. `created_by` is auto-recorded on creation and exposed with `creator` in the
    bundle resource. `bundles.manage.own` scopes management to own bundles.
16. Ownership can be changed only via `PUT /admin/bundles/{bundle}/owner`,
    super-admin only.
17. Delete requires the bundle to be archived first (`422 bundle_not_archived`)
    and is super-admin only.
18. Unarchiving a bundle also unarchives the products (and their variations) it
    uses.
