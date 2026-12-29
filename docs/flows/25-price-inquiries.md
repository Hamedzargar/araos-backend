# 25 — Price inquiries (استعلام کالا)

- Flow ID: `sales.price-inquiries`
- Status: draft
- Audience: Admin frontend (Sales, Supply)
- Base path: `/admin`
- Auth: `auth:admin-api`
- Permissions: `sales.price-inquiries.view`, `sales.price-inquiries.manage`,
  `price-inquiries.view`, `price-inquiries.manage`, plus the supply-role
  permissions `supply.officer`, `supply.printed-officer`, `supply.manager`,
  `supply.printed-manager`.

## v2 — Funnel 3-1 links (implemented)

- `GET /admin/sales/price-inquiries?lead_id=&lead_item_id=&product_id=&status=`
  — sale-side result listing.
- `GET /admin/sales/bundles?search=` — bundle select for the row editor.
- `price_inquiry_requests` now carry `lead_item_id` and `lead_item_component_id`.
- Creation is batched via `POST /admin/leads/{lead}/items/proceed`.

## Proceed rules (funnel 3-1)

`POST /admin/leads/{lead}/items/proceed` creates a price inquiry for each
product/bundle part (BOM, alternative, branding) when **either**:

1. the part has **no valid systematic supply price** (no chosen supplier, no
   price, or an expired `price_ttl`); or
2. it has a valid supply price but the requested quantity is **higher than the
   chosen (primary) supplier's `max_capacity`**. Only the max cap is considered
   (`used_capacity` / remaining are ignored) and only the chosen supplier.

Otherwise no inquiry is created. An active (pending/quoted, unexpired) inquiry
for the same product is reused (not duplicated).

The response counts reflect the created rows:

```json
{ "data": { "price_inquiries": 2, "data_entry_requests": 1 } }
```

- `price_inquiries` = number of `price_inquiry_requests` created in this call
  (one per part that met rule 1 or 2; bundle parts are counted per component).
- `data_entry_requests` = number of `data_entry_requests` created for
  `custom_product` rows.

> The 3-1 «customer not interested» reason is **not** part of proceed; it is
> saved on the 3-1→3-2 advance (`not_interested_reason_id` /
> `not_interested_notes`) — see `13-crm-leads.md` §3-1 not interested.

## Bundle picker (`GET /admin/sales/bundles`)

`GET /admin/sales/bundles?search=&per_page=15`

Returns the bundle cards for the 3-1 «افزودن کالا/محصول» picker:

```json
{
  "data": [
    {
      "id": 7,
      "name": "پک شب یلدا",
      "bundle_type": "odm",
      "bundle_type_label": "ODM",
      "is_sellable": true,
      "minimum_order_quantity": 100,
      "moq": { "level_one": 100, "level_two": 200, "level_three": 300 },
      "price": 194400,
      "sale_description": "پکیج هدیه مهنا",
      "short_description": "پکیج هدیه مهنا",
      "site_description": "پکیج هدیه مهنا",
      "bundle_category": { "id": 1, "name": "پکیج‌های هدیه" },
      "tags": [{ "id": 1, "name": "پرفروش" }],
      "badges": [{ "id": 1, "name": "پرفروش", "color": "#FF7A00" }],
      "featured_image": "https://.../featured.jpg",
      "featured_image_id": 91
    }
  ],
  "meta": { "current_page": 1, "last_page": 1, "per_page": 15, "total": 1, "from": 1, "to": 1 }
}
```

- `featured_image` is the bundle's featured media URL (`""` when none).
- `minimum_order_quantity` / `moq` drive the picker's quantity hint.
- `price` = `bundle_price ?? price`; `bundle_category`, `tags`, `badges`,
  `sale_description`, `short_description`, `site_description` feed the product
  picker card.
- Supports `page` for infinite-scroll loading.

## Purpose

An inform-only, 24h price quote for a product variation that has no valid
systematic supply price (or whose price TTL expired). It is **not** the
systematic inquiry and is **not** used for bundle pricing, sale pricing, or
choosing the main supplier.

## Rules

- Scope: **variations** (`parent_id` not null).
- Sale can request only when:
  - there is no valid systematic chosen-supplier price, or its TTL expired, and
  - there is no active price-inquiry request.
- A request and its quotes expire after **24 hours**.
- After expiry, the sale can request again.
- Supply attaches/detaches suppliers on the product’s global
  `product_supplier` list:
  - attach: `is_primary = false`, `inquiries_enabled = false`
  - detach: removes the supplier from the product
- Manual quotes do **not** update `last_quoted_price` or bundle prices.
- Price history records both systematic and manual price changes.
- Supply-role access (supply-side endpoints, plus the shared detail endpoint
  `GET /admin/sales/price-inquiries/{request}`):
  - `supply.manager` sees all price inquiries, read-only.
  - `supply.printed-manager` sees only printed product price inquiries, read-only.
  - `supply.officer` sees only requests where at least one supplier with `assigned_admin_id = current admin` is attached; `quotes` is filtered to their assigned suppliers.
  - `supply.printed-officer` sees the same for printed products only.
  - If no supplier assigned to the officer is attached, the officer cannot see the request.
  - Attach/detach supplier is manager-only. Save quote is officer-only and only for the officer's assigned supplier.
  - Printed product: only `is_printed_only = true` suppliers can be attached.
  - Printed product: both printed and non-printed officer/manager can see/manage; non-printed product: only non-printed officer/manager. Printed roles can only access printed products.
  - `can_act` on the request is true when the current admin can save a quote (officer with an assigned supplier attached, not expired); false for managers.

## 1. Sale card view (variation-level)

`GET /admin/sales/products?search&category_id&price_status&price_min&price_max&sort&page&per_page`

Permission: `sales.price-inquiries.view`, `data-entry-requests.view|manage`,
`products.view`, `marketing.leads.*`, or `crm.leads.cartable.*`.

Each row is a variation:

- `id`, `name`, `sku`, `product_type`, `product_type_label`
- `featured_image`, `category`, `color`
- `stock_quantity` — total `available` (`on_hand − reserved`) across all active warehouses
- `minimum_lead_time`
- `last_inquiry_at` — max of systematic price update and latest manual request
- `systematic_price`, `systematic_price_ttl`
- `manual_price`, `manual_price_ttl`
- `display_price`, `display_price_source` (`systematic` | `manual` | `null`)
- `display_price_ttl`, `display_price_expired`
- `price_summary` — `last_price`, `lowest_price` from price history
- `can_request_price`
- `has_history` — true when the variation has any `product_price_history` row
  (systematic or manual) or any price-inquiry request, even if no supplier is
  currently chosen as primary
- `request_label` (`request` | `request_again` | `null`)
- `active_price_inquiry` (id, status, quantity, description, expiry)

Filters:
- `category_id`
- `price_status` — `priced` | `unpriced` | `expired` | `requested`
- `price_min` / `price_max` — display price range
- `sort` — `price_asc` | `price_desc` | `newest`

Search (`search`):
- Case-insensitive (`LOWER(...) LIKE`), trimmed.
- Matches parent product name, parent SKU, or variation SKU first.
- If that returns no rows, falls back to matching the variation name.

Display rule:
- valid systematic price → show it, no request button
- else manual price (lowest quote) → show it
- else no price → request button

`request_label`:
- `null` if a valid price exists or an active request exists
- `request_again` if the price is expired and the variation has history
- `request` if there is no history (frontend shows the “first request” badge)

`has_history` is derived from `product_price_history` (plus any price-inquiry
request), not from the chosen supplier. A variation can have systematic quote
history while no supplier is primary; it must show `request_again`, not the
“first request” badge.

## 2. Sale single view (product-level)

`GET /admin/sales/products/{product}`

`{product}` is the root product (a variation resolves to its parent). Returns:

- product header (name, featured image, gallery, category, brand)
- `short_description`, `long_description`
- `dimensions` — weight, length, width, height, box dimensions, fixed size, size type
- `specs` — material, storage info, expiration, serial, unit of measure, metadata
- `variations[]` — each variation with the same fields as the card view

The frontend selects a variation and shows its price box.

## 3. Price history

`GET /admin/sales/products/{variation}/price-history`

Returns `product_price_history` for the variation, newest first:

- `price`, `supplier`, `source` (`systematic` | `manual`), `recorded_at`, `created_by`

## 4. Request price

`POST /admin/sales/price-inquiries`

```json
{ "product_id": 55, "quantity": 100, "description": "..." }
```

- `product_id` is the variation.
- Creates a request with `expires_at = now + 24h`.
- Blocked when a valid systematic price exists or an active request exists.

`GET /admin/sales/price-inquiries/{request}` returns the request + quotes.

- Permission: `sales.price-inquiries.view`, `price-inquiries.view`, or any
  supply role (`supply.manager`, `supply.printed-manager`, `supply.officer`,
  `supply.printed-officer`).
- Supply roles are additionally scoped by the record rules above (printed
  manager printed-only; officers only when their assigned supplier is attached;
  `quotes` filtered to their assigned suppliers).

## 5. Supply queue

`GET /admin/supply/price-inquiries?status&search&per_page`

Returns requests with product, requester, quotes, expiry.

Supply-role access:
- `supply.manager` sees all; `supply.printed-manager` sees printed only.
- `supply.officer` / `supply.printed-officer` see only requests with their assigned supplier attached; `quotes` is filtered to their assigned suppliers.
- `product` includes `product_type` and `product_type_label`.
- Each request includes `can_act`.

## 6. Attach / detach supplier

`POST /admin/supply/price-inquiries/{request}/suppliers`

```json
{ "supplier_id": 3 }
```

- Supply-role access: manager-only (`supply.manager` / `supply.printed-manager`).
- Adds the supplier to `product_supplier` with `is_primary = false`,
  `inquiries_enabled = false`.
- Creates a placeholder quote for this request (`price = null`,
  `lead_time_days = null`) so the supplier appears in `quotes` immediately.
- Idempotent: re-attaching keeps the existing pivot flags and quote.
- Printed product: the supplier must have `is_printed_only = true`; otherwise `422` on `supplier_id`.

`DELETE /admin/supply/price-inquiries/{request}/suppliers/{supplier}`

- Supply-role access: manager-only.
- Removes the supplier from `product_supplier` and deletes its quote for the
  request.

> **Frontend contract:** `{request}` and `{supplier}` must be numeric ids.
> Never call these routes with a placeholder such as `undefined` — resolve the
> request id from the supply queue row (`active_price_inquiry.id` or the row
> `id`) before firing the request. Non-numeric ids now return `404` instead of
> a database error.

## 7. Save quote

`PUT /admin/supply/price-inquiries/{request}/suppliers/{supplier}`

```json
{ "price": 90000, "lead_time_days": 7, "description": "..." }
```

- Supply-role access: officer-only (`supply.officer` / `supply.printed-officer`), and the supplier must have `assigned_admin_id = current admin`.
- Managers cannot save quotes.
- Supplier must be attached to the product.
- Updates the placeholder quote created on attach.
- Sets the quote `expires_at = now + 24h`.
- Records `product_price_history` with `source = manual`.
- Moves the request to `quoted`.
- Syncs linked lead status: a linked `awaiting_supply_price` item becomes
  `pending_price`, and a linked bundle component (`lead_item_component_id`)
  moves from `pending_price` to `priced`.

## Guards

| Action | Requires |
|---|---|
| `sales.products` | variation list |
| `sales.price-inquiries.store` | variation; no valid systematic price; no active request |
| `supply.attach` | supplier exists; manager-only for supply roles; printed product requires `is_printed_only = true` supplier |
| `supply.saveQuote` | request not expired; supplier attached to the product; officer-only for assigned supplier |

## Statuses

| Entity | Values |
|---|---|
| Price inquiry request | `pending`, `quoted`, `expired`, `cancelled` |
| Price history source | `systematic`, `manual` |

## Errors

| HTTP | When |
|---|---|
| 401 | Missing/invalid admin token |
| 403 | Missing `price-inquiries.*`, `sales.price-inquiries.*`, or supply-role permission; or the supply role cannot see this request |
| 404 | Product/request/supplier not found, or a non-numeric `{request}` / `{supplier}` id |
| 422 | Not a variation, valid price exists, active request exists, request expired, supplier not attached, printed product with non-printed supplier, invalid score/price |

## Current code gaps

- Expiry is computed on read; there is no scheduled command to mark requests
  `expired`.
- The card resource queries per product (N+1); can be optimized later.

## Confirmed decisions

1. Inform-only, 24h, not used for bundle/sale pricing.
2. Sale sees the systematic chosen-supplier price or the lowest manual quote.
3. Attach/detach syncs with the product’s global `product_supplier` list.
4. Attach uses `is_primary = false`, `inquiries_enabled = false`.
5. Price history covers systematic + manual.
6. Old manual inquiry flow removed.
7. Supply-side price inquiries follow the supply-role printed/assignment rules.
8. Attach/detach supplier is manager-only; save quote is officer-only for assigned suppliers.
9. Printed products only accept `is_printed_only = true` suppliers.
10. `PriceInquiryRequestResource` exposes `product.product_type`, `product.product_type_label`, `can_act`; `PriceInquiryQuoteResource.supplier` exposes `assigned_admin`.
