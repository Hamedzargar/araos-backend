# 12 — Inquiries (قیمت‌گذاری خرید)

- Flow ID: `supply.inquiries`
- Status: draft
- Audience: Admin frontend
- Base path: `/admin/inquiries`
- Auth: `auth:admin-api`
- Permissions: supply-role permissions `supply.officer`, `supply.printed-officer`, `supply.manager`, `supply.printed-manager`, plus `sale-pricing.view`, `sale-pricing.manage` for the sale-price endpoints. The legacy `inquiries.*` permissions are removed; the `inquiries` module key remains a menu gate only.

## Purpose

An inquiry is a **variation-scoped** sourcing request. It collects supplier quotes, chooses a primary supplier, and sets the sale price. Bundles auto-create inquiries for every BOM/branding variation; manual inquiries can be created for non-bundled products.

## Rules

- One inquiry is scoped to one **product variation** (`product_id` = variation).
- Bundles auto-create inquiries on create/edit for:
  - every BOM node (any depth)
  - every BOM alternative
  - every branding
- Status: `supplier_assignment | pricing | pending | review | approved | rejected | cancelled | expired`.
- Status derivation:
  - no suppliers attached → `supplier_assignment`
  - every supplier declined → `rejected`
  - valid primary → `approved` (even if other suppliers have not answered)
  - any supplier without a quote (and no valid primary) → `pricing`
  - all resolved, no primary → `review`
  - a completed step reopened → `pending`
- Only `approved` + `is_active` suppliers can be assigned.
- Pricing fields: `can_supply`, `offered_price`, `unit_of_measure_id`, `lead_time_ranges[]`, `price_ttl`, `notes`, `not_suppliable_reason`.
- Finalize requires every assigned supplier to have answered (price or `can_supply = false`). Approval does **not**: a chosen supplier with a valid quote can be approved while other suppliers stay unanswered.
- Approve requires a supplier with `can_supply = true` and a non-null `offered_price`; that supplier becomes primary.
- Unanswered suppliers may stay assigned; they do not block approval and are shown as `assigned` with `pricing = null`.
- Reject is allowed in `pending` / `review` / `approved`. Rejecting an `approved` inquiry clears the chosen (primary) supplier and recalculates bundle prices.
- Sale price is set in rial; dollar is derived and is the calculation source.
- `need_sale_review` is server-owned (the FE does not send it):
  - set when the chosen supplier's price or lead time changes
  - set when the primary supplier changes
  - cleared by saving the sale price
- `inquiry_suppliers[].id` equals `supplier_id` (supplier id, not a pivot id).
- Supply-role access:
  - The inquiries flow is **supply-role only**; the legacy `inquiries.*`
    permissions are removed (no automatic migration of existing role
    permissions). Related read permissions (`suppliers.*`,
    `sales.price-inquiries.*`, `price-inquiries.*`) still allow reading
    inquiries.
  - `supply.manager` sees all inquiries; `supply.printed-manager` sees only printed product inquiries.
  - `supply.officer` sees only inquiries where at least one supplier with `assigned_admin_id = current admin` is attached; `supply.printed-officer` sees the same for printed products only.
  - Officers see only their own supplier quote card in `inquiry_suppliers`; they must not see other suppliers.
  - Stage 1 `assign_suppliers` and stage 3 `approval` are manager-only. Officers see those checklist steps as visible but cannot open/act (`can_act = false`).
  - Stage 2 `pricing` is officer-only. Managers see the step as visible but
    cannot open/act (`can_act = false`). Super-admin can act on stage 2
    (`savePricing`, `finalizePricing`, checklist `can_act`) only when the
    supplier has no assigned specialist (`assigned_admin_id = null`) or is
    assigned to super-admin; if a specialist is assigned, super-admin cannot.
  - `finalize-pricing` is officer-only; `reject-all` and `cancel` are manager-only.
  - Printed product: both printed and non-printed officer/manager can see and manage. Non-printed product: only non-printed officer/manager can see and edit. Printed roles can only access printed products.
  - Manual 24h `price-inquiries` are out of scope for this rule.

## Bundle sellability

A bundle is sellable only when **all** of these are true:

1. every BOM/branding node has a chosen supply price
2. every BOM/branding node has a sale price
3. `assemble_time` is set
4. `extra_fees` is set
5. the **overall bundle** profit margin ≥ `config('pricing.bundle_min_profit_margin')` (default `30`)

The margin is calculated on the whole bundle, not per BOM node:

```
margin = (sale_total - supply_total) / sale_total * 100
```

## 1. List inquiries

`GET /admin/inquiries`

Query:

| Param | Type | Description |
|---|---|---|
| `status` | string | Filter by inquiry status. |
| `product_id` | int | Filter by variation. |
| `bundle_id` | int | Filter by bundle BOM products. |
| `supplier_id` | int | Filter by assigned supplier. |
| `search` | string | Matches `request_code`, product name, parent product name, supplier name, or the inquiry `id` (when numeric). |
| `page` | int | Page number. |
| `per_page` | int | Page size, default `15`, max `100`. |

Response `200`:

```json
{
  "data": [
    {
      "id": 1,
      "product_id": 10,
      "product": { "id": 10, "name": "جعبه مقوایی - خاکستری" },
      "request_code": "p-04217",
      "status": "review",
      "currency": "IRR",
      "sale_price_rial": null,
      "sale_price_dollar": null,
      "need_sale_review": false,
      "inquiry_suppliers": [],
      "checklist": {
        "total": 3,
        "done": 2,
        "steps": [
          { "key": "assign_suppliers", "done": true, "status": "done", "can_act": true },
          { "key": "pricing", "done": true, "status": "done", "can_act": false },
          { "key": "approval", "done": false, "status": "current", "can_act": true }
        ]
      },
      "last_activity": {
        "code": "quote_submitted",
        "message": "پاسخ جدید",
        "at": "1405/09/05 10:30"
      }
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

`request_code` is a unique short code in the form `p-#####` (e.g. `p-04217`).

### 1.1 Status stats

`GET /admin/inquiries/stats`

Permission: same as the inquiry listing (`inquiries.view` / department scope).

```json
{
  "data": {
    "supplier_assignment": 1,
    "pricing": 2,
    "pending": 0,
    "review": 3,
    "approved": 4,
    "rejected": 1,
    "cancelled": 0,
    "expired": 0,
    "total": 11
  }
}
```

- Counts follow the same scope as `GET /admin/inquiries`.
- Every `InquiryStatus` value is always present (0 when none).

## 2. Show an inquiry

`GET /admin/inquiries/{inquiry}`

Response `200`:

```json
{
  "data": {
    "id": 1,
    "product_id": 10,
    "product": {
      "id": 10,
      "name": "جعبه مقوایی - خاکستری",
      "category_path": "بسته‌بندی / جعبه و کارتن",
      "brand": { "id": 1, "name": "آرا" },
      "unit_of_measure": { "id": 1, "name": "تعداد", "symbol": "عدد" },
      "suppliers": []
    },
    "status": "review",
    "cancellation_notes": null,
    "inquiry_suppliers": [
      {
        "id": 1,
        "inquiry_id": 1,
        "supplier_id": 1,
        "supplier": { "id": 1, "name": "شرکت چاپ و بسته‌بندی آرین" },
        "status": "pricing_submitted",
        "is_primary": false,
        "inquiries_enabled": true,
        "rating": 4.2,
        "assigned_admin": { "id": 2, "full_name": "تستر ادمین" },
        "pricing": {
          "can_supply": true,
          "offered_price": 1200000,
          "offered_price_dollar": 0.43,
          "unit_of_measure_id": 1,
          "lead_time_ranges": [
            { "max_quantity": 100, "normal_days": 7, "vip_days": 3 }
          ],
          "price_ttl": "1405/09/15",
          "notes": null,
          "not_suppliable_reason": null,
          "previous_price": 1100000
        }
      }
    ],
    "checklist": {
      "total": 3,
      "done": 2,
      "steps": [
        { "key": "assign_suppliers", "done": true, "status": "done", "can_act": true },
        { "key": "pricing", "done": true, "status": "done", "can_act": false },
        { "key": "approval", "done": false, "status": "current", "can_act": true }
      ]
    },
    "last_activity": {
      "code": "quote_submitted",
      "message": "پاسخ جدید",
      "at": "1405/09/05 10:30"
    }
  }
}
```

## 2.1 Activity message (`last_activity`)

Both the list and detail responses carry `last_activity`: the latest stage 1/2
event for the inquiry, or `null` when nothing has happened yet.

```json
{
  "code": "quote_submitted",
  "message": "پاسخ جدید",
  "at": "1405/09/05 10:30"
}
```

| `code` | `message` | Trigger |
|---|---|---|
| `supplier_added` | تامین کننده جدید | a supplier is added to the inquiry (stage 1) **or** a supplier is connected to the product from the supplier profile (`POST /admin/suppliers/{supplier}/goods`) |
| `quote_submitted` | پاسخ جدید | a supplier submits a quote for the first time (stage 2) |
| `quote_updated` | تغییر پاسخ | an existing quote is saved again, chosen or not (stage 2) |

- The latest event wins; the field is inquiry-scoped.
- `at` is a Jalali datetime.
- Activities are append-only (`inquiry_activities`); the API exposes only the
  latest one.

## 3. Manual inquiries

The old manual inquiry flow (`POST /admin/inquiries/manual`) was removed. Use the
price-inquiry flow in [`25-price-inquiries.md`](25-price-inquiries.md) for
inform-only, 24h quotes.

## 4. Assign suppliers

`POST /admin/inquiries/{inquiry}/suppliers`

Supply-role access: manager-only (`supply.manager` or `supply.printed-manager`; printed manager only for printed products). Officers cannot open/act this stage.

Payload:

```json
{
  "supplier_ids": [1, 2]
}
```

Validation:

| Field | Rules |
|---|---|
| `supplier_ids` | required, array, min 1 |
| `supplier_ids.*` | integer, exists `suppliers.id` |

Rules:
- only `approved` + `is_active` suppliers; otherwise `422` on `supplier_ids`
- product must exist; otherwise `422` on `product`
- adding suppliers never reopens a completed step
- removing the chosen (primary) supplier regresses the inquiry to `pending`

Response `200`:

```json
{ "data": { "id": 1, "status": "pricing", "inquiry_suppliers": [] } }
```

## 5. Save supplier pricing

`PUT /admin/inquiries/{inquiry}/suppliers/{supplier}/pricing`

Supply-role access: officer-only (`supply.officer` or `supply.printed-officer`), and the supplier must be assigned to the acting officer (`supplier.assigned_admin_id = current admin`). Managers cannot open/act this stage.

Payload (can supply):

```json
{
  "can_supply": true,
  "offered_price": 1200000,
  "unit_of_measure_id": 1,
  "lead_time_ranges": [
    { "max_quantity": 100, "normal_days": 7, "vip_days": 3 }
  ],
  "price_ttl": "1405/09/15",
  "notes": null
}
```

Payload (cannot supply):

```json
{
  "can_supply": false,
  "not_suppliable_reason": "ظرفیت تولید کافی نیست"
}
```

Validation:

| Field | Rules |
|---|---|
| `can_supply` | required, boolean |
| `offered_price` | required when `can_supply = true`, numeric, min 0 |
| `unit_of_measure_id` | required when `can_supply = true`, exists `unit_of_measures.id` |
| `lead_time_ranges` | required when `can_supply = true`, array, min 1 |
| `lead_time_ranges.*.max_quantity` | nullable, integer, min 0 |
| `lead_time_ranges.*.normal_days` | required, integer, min 0 |
| `lead_time_ranges.*.vip_days` | required, integer, min 0 |
| `price_ttl` | required when `can_supply = true`, Jalali datetime |
| `notes` | nullable, string |
| `not_suppliable_reason` | required when `can_supply = false` |

Status rule: saving a quote for a **non-chosen** supplier never reopens approval. Re-saving the **chosen** supplier's quote with the same price and lead times also keeps the inquiry `approved`. Only a change to the chosen supplier's **price** (or `can_supply`) reopens the approval step (`pending`); a lead-time-only change keeps the inquiry `approved` but sets `need_sale_review`.

A valid chosen (primary) supplier keeps the inquiry `approved` even if other assigned suppliers have not answered. Without a valid primary, unanswered suppliers park the inquiry in `pricing`. The primary is cleared only when it is actually invalid (no quote / disabled / cannot supply), the inquiry is rejected, or it has no suppliers. The `pricing` checklist step is done when at least one supplier has a valid quote; the `approval` step is `done` when the inquiry is `approved`, `current` when a supplier must be chosen, and `pending` while no valid quote exists.

Response `200`:

```json
{
  "data": {
    "inquiry_supplier": {
      "supplier_id": 1,
      "status": "pricing_submitted",
      "pricing": { "offered_price": 1200000 }
    },
    "supplier_id": 1,
    "quote": { "offered_price": 1200000, "price_ttl": "1405/09/15" },
    "inquiry": { "id": 1, "status": "review" }
  }
}
```

## 5.1 Quote history

Every supplier quote save is snapshotted into `supplier_quote_histories`
(append-only): `can_supply`, `offered_price`, `offered_price_dollar`,
`unit_of_measure_id`, `lead_time_ranges`, `price_ttl`, `notes`,
`not_suppliable_reason`, `submitted_at`, `created_by`.

- In `GET /admin/inquiries/{inquiry}`, each `inquiry_suppliers[].pricing` now
  carries `previous_price`: the supplier's last quoted price **before** the
  current quote (`null` when there is no earlier quote).
- Full history for one supplier + product:
  `GET /admin/suppliers/{supplier}/products/{product}` (see
  [`11-suppliers.md`](11-suppliers.md) §7.1).

## 6. Finalize pricing

`POST /admin/inquiries/{inquiry}/finalize-pricing`

Supply-role access: officer-only.

Optional: the status is already derived automatically after each supplier answer. The endpoint is kept for API compatibility.

Rules:
- every assigned supplier must have answered (price or `can_supply = false`)
- otherwise `422` with a validation error on `status`

Response `200`:

```json
{ "data": { "id": 1, "status": "review" } }
```

## 7. Approve

`POST /admin/inquiries/{inquiry}/approve`

Supply-role access: manager-only (`supply.manager` or `supply.printed-manager`; printed manager only for printed products).

Payload:

```json
{ "supplier_id": 1 }
```

Rules:
- inquiry status must be `pending` / `pricing` / `review` / `approved`; otherwise `422` on `status`
- product must exist; otherwise `422` on `product`
- supplier must be linked + `inquiries_enabled`; otherwise `422` on `supplier_id`
- supplier must have `can_supply = true` and a non-null `offered_price`; otherwise `422` on `supplier_id`
- chosen supplier becomes primary
- changing the primary supplier sets `need_sale_review = true`

Response `200`:

```json
{ "data": { "id": 1, "status": "approved" } }
```

## 8. Reject all

`POST /admin/inquiries/{inquiry}/reject-all`

Supply-role access: manager-only.

Payload:

```json
{
  "rejection_reason_id": 1,
  "rejection_notes": "قیمت بالاست"
}
```

Rules:
- allowed in `pending` / `review` / `approved`; otherwise `422` on `status`
- rejection is inquiry-level and mirrored onto each supplier entry
- when the inquiry is `approved`, the chosen (primary) supplier is cleared and bundle prices are recalculated

Response `200`:

```json
{ "data": { "id": 1, "status": "rejected" } }
```

## 9. Cancel

`POST /admin/inquiries/{inquiry}/cancel`

Supply-role access: manager-only.

Payload (optional):

```json
{ "cancellation_notes": "دلیل لغو" }
```

- `cancellation_notes` is optional; when sent it must be a non-empty string
  (whitespace-only is rejected with `422` on `cancellation_notes`).
- Stored on the inquiry and returned as `cancellation_notes` in
  `InquiryResource` (list, detail and cancel response).

Response `200`:

```json
{ "data": { "id": 1, "status": "cancelled", "cancellation_notes": "دلیل لغو" } }
```

## 10. Sale price preview

`POST /admin/inquiries/{inquiry}/sale-price/preview`

Payload:

```json
{ "price_rial": 1500000 }
```

Response `200`:

```json
{
  "data": {
    "inquiry_id": 1,
    "product_id": 10,
"price_rial": 1500000,
    "price_dollar": 0.54,
    "bundles": [
      {
        "bundle_id": 1,
        "bundle_name": "????",
        "current": { "profit_margin": 0, "bundle_price_rial": 0 },
        "after": { "profit_margin": 33.33, "bundle_price_rial": 8400000 }
      }
    ]
  }
}
```

## 11. Save sale price

`PUT /admin/inquiries/{inquiry}/sale-price`

Payload:

```json
{ "price_rial": 1500000 }
```

Side effects:
- stores `sale_price_rial` + derived `sale_price_dollar`
- clears `need_sale_review`
- recalculates every affected bundle

Response `200`:

```json
{
  "data": {
    "inquiry": { "id": 1, "sale_price_rial": 1500000, "sale_price_dollar": 0.54 },
    "bundles": []
  }
}
```

## Seed data

- Bundle variations: approved inquiries with supply + sale prices (from `ProductPricingSeeder`).
- Non-bundle variations:
  - `car-hanger-meshki` → `supplier_assignment`
  - `fabric-bracelet-abi` → `pricing` (2 suppliers, no quotes)
  - `bag-hanger-ghermez` → `review` (2 suppliers, quotes submitted, no primary)

## Current code gaps

Fixed:
- `InquiryController` uses the standard `{ data }` envelope.
- `SalePricingController` uses the standard `{ data }` envelope.
- `InquirySeeder` creates non-bundle inquiries in `supplier_assignment`, `pricing`, and `review` states.
- `bundle_min_profit_margin` is configurable via `config('pricing.bundle_min_profit_margin')` (default 30).

Remaining:
- None.

## Confirmed decisions

1. Bundle sellability requires chosen supply, sale price, `assemble_time`, `extra_fees`, and overall margin ≥ config.
2. Margin is overall bundle, not per BOM.
3. Minimum margin is `config('pricing.bundle_min_profit_margin')` (default 30).
4. Inquiries are variation-scoped and auto-created by bundles.
5. Inform-only manual price quotes use the separate price-inquiry flow (flow 25).
6. Supply-role stage permissions, officer supplier filtering, and printed visibility follow the rules above.
7. Checklist steps expose `can_act` for frontend gating.

