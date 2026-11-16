# 25 — Price inquiries

- Flow ID: `sales.price-inquiries`
- Status: draft
- Audience: Admin frontend (Sales, Supply)
- Base path: `/admin`
- Auth: `auth:admin-api`
- Permissions: `price-inquiries.view`, `price-inquiries.request`,
  `price-inquiries.manage`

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

## 1. Sale card view (variation-level)

`GET /admin/sales/products?search&category_id&price_status&price_min&price_max&sort&page&per_page`

Each row is a variation:

- `id`, `name`, `sku`, `product_type`, `product_type_label`
- `featured_image`, `category`, `color`
- `stock_quantity` — main warehouse `available` (`on_hand − reserved`)
- `minimum_lead_time`
- `last_inquiry_at` — max of systematic price update and latest manual request
- `systematic_price`, `systematic_price_ttl`
- `manual_price`, `manual_price_ttl`
- `display_price`, `display_price_source` (`systematic` | `manual` | `null`)
- `display_price_ttl`, `display_price_expired`
- `price_summary` — `last_price`, `lowest_price` from price history
- `can_request_price`
- `has_history`
- `request_label` (`request` | `request_again` | `null`)
- `active_price_inquiry` (id, status, quantity, description, expiry)

Filters:
- `category_id`
- `price_status` — `priced` | `unpriced` | `expired` | `requested`
- `price_min` / `price_max` — display price range
- `sort` — `price_asc` | `price_desc` | `newest`

Display rule:
- valid systematic price → show it, no request button
- else manual price (lowest quote) → show it
- else no price → request button

`request_label`:
- `null` if a valid price exists or an active request exists
- `request_again` if the price is expired and the variation has history
- `request` if there is no history (frontend shows the “first request” badge)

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

## 5. Supply queue

`GET /admin/supply/price-inquiries?status&search&per_page`

Returns requests with product, requester, quotes, expiry.

## 6. Attach / detach supplier

`POST /admin/supply/price-inquiries/{request}/suppliers`

```json
{ "supplier_id": 3 }
```

- Adds the supplier to `product_supplier` with `is_primary = false`,
  `inquiries_enabled = false`.

`DELETE /admin/supply/price-inquiries/{request}/suppliers/{supplier}`

- Removes the supplier from `product_supplier` and deletes its quote for the
  request.

## 7. Save quote

`PUT /admin/supply/price-inquiries/{request}/suppliers/{supplier}`

```json
{ "price": 90000, "lead_time_days": 7, "description": "..." }
```

- Supplier must be attached to the product.
- Sets the quote `expires_at = now + 24h`.
- Records `product_price_history` with `source = manual`.
- Moves the request to `quoted`.

## Guards

| Action | Requires |
|---|---|
| `sales.products` | variation list |
| `sales.price-inquiries.store` | variation; no valid systematic price; no active request |
| `supply.attach` | supplier exists |
| `supply.saveQuote` | request not expired; supplier attached to the product |

## Statuses

| Entity | Values |
|---|---|
| Price inquiry request | `pending`, `quoted`, `expired`, `cancelled` |
| Price history source | `systematic`, `manual` |

## Errors

| HTTP | When |
|---|---|
| 401 | Missing/invalid admin token |
| 403 | Missing `price-inquiries.*` |
| 404 | Product/request/supplier not found |
| 422 | Not a variation, valid price exists, active request exists, request expired, supplier not attached, invalid score/price |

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
