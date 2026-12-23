# 17 — Coupons (budget + coupon)

- Flow ID: `sales.coupons`
- Status: canonical
- Audience: Admin frontend (Finance + Sales)
- Base paths: `/admin/finance/coupon-budgets` (finance), `/admin/coupons` (sales)
- Auth: `auth:admin-api`
- Permissions: `finance.coupon-budgets.view`, `finance.coupon-budgets.manage`, `sales.coupons.view`, `sales.coupons.manage`

## Purpose

Finance assigns a **seasonal coupon budget**. Sales creates **coupons** (fixed
amount discounts) against the active budget and applies them to orders. A coupon
is a payment linked to an invoice; it does **not** change `invoices.total`.

## Rules

- A budget is unique per (`year`, `quarter`).
- `quarter`: `1` = Spring (بهار), `2` = Summer (تابستان), `3` = Autumn (پاییز),
  `4` = Winter (زمستان).
- Budget status: `active` (فعال) | `closed` (بسته شده).
- Coupon status: `unused` (رزرو تخفیف) | `used` (مصرف تخفیف) | `returned`
  (بازگشت بودجه) | `cancelled` (لغو شده).
- Creating a coupon **reserves** its amount from the active seasonal budget.
- Only `unused` coupons can be updated, used, or deleted.
- A used coupon cannot be deleted.
- Multiple coupons may be applied to the same order.
- `coupon_budget_id` is optional on create; it defaults to the active budget for
  the current Jalali season.
- `customer_id` is optional on use; it defaults to the invoice customer.
- All monetary values are rial (same unit as `invoices.total`).

## 1. Finance — assign a seasonal budget

`POST /admin/finance/coupon-budgets`

```json
{
  "year": 1405,
  "quarter": 1,
  "amount": 7000000000,
  "notes": "بودجه بهار"
}
```

Validation:

| Field | Rules |
|---|---|
| `year` | required, integer, `1300..1500` |
| `quarter` | required, `1..4` |
| `amount` | required, numeric, `>= 1` |
| `notes` | nullable, string, max 2000 |

Rules:

- (`year`, `quarter`) is unique; a duplicate returns `422`.
- The new budget starts `active`.

Response `200`:

```json
{
  "data": {
    "budget": {
      "id": 1,
      "year": 1405,
      "quarter": 1,
      "quarter_label": "بهار",
      "amount": 7000000000,
      "reserved_amount": 0,
      "consumed_amount": 0,
      "returned_amount": 0,
      "available_amount": 7000000000,
      "status": "active",
      "status_label": "فعال",
      "notes": "بودجه بهار",
      "created_at": "1405/01/01 10:00"
    }
  }
}
```

## 2. Finance — list budgets

`GET /admin/finance/coupon-budgets`

| Query | Notes |
|---|---|
| `year` | Jalali year, e.g. `1405` |
| `quarter` | `1..4` |
| `status` | `active` \| `closed` |
| `per_page` | default `20`, max `100` |

Response: paginated `budget` rows (same shape as §1).

`available_amount = amount − reserved_amount − consumed_amount` (never below 0).

## 3. Finance — close a budget

`PUT /admin/finance/coupon-budgets/{couponBudget}/close`

- Sets `status = closed`.
- Closed budgets cannot reserve new coupons; existing coupons are unaffected.

Response `200`: `{ "data": { "budget": { ... } } }`.

## 4. Finance — reporting

| Method | Path | Purpose |
|---|---|---|
| GET | `/admin/finance/coupon-budgets/summary?year=&quarter=` | Summary cards |
| GET | `/admin/finance/coupon-budgets/ledger` | Coupon ledger (one row per coupon) |
| GET | `/admin/finance/coupon-budgets/yearly?year=&status=` | Yearly summary |
| GET | `/admin/finance/coupon-budgets/quarterly?year=` | Quarterly details |
| GET | `/admin/finance/coupon-budgets/customers?year=&quarter=` | Customer consumption |

### 4.1 Summary

```json
{
  "data": {
    "summary": {
      "total_sales": 30400000000,
      "allocated_budget": 7000000000,
      "available_budget": 6000000000,
      "reserved_amount": 600000000,
      "consumed_amount": 400000000,
      "returned_amount": 400000000
    }
  }
}
```

- `allocated_budget` = Σ matching budgets.
- `reserved_amount` = Σ `unused` coupons.
- `consumed_amount` = Σ `used` coupons.
- `returned_amount` = Σ `returned` **and** `cancelled` coupons.
- `available_budget = allocated − reserved − consumed` (never below 0).
- `total_sales` = Σ non-cancelled invoice totals.

### 4.2 Ledger

`GET /admin/finance/coupon-budgets/ledger`

| Query | Notes |
|---|---|
| `year` / `quarter` | budget filters |
| `customer_id` / `invoice_id` | order/customer filters |
| `status` | `unused` \| `used` \| `returned` \| `cancelled` |
| `date_from` / `date_to` | Jalali date range on coupon creation |
| `search` | coupon code, invoice code, or customer legal name |
| `per_page` | default `20` |

```json
{
  "data": [
    {
      "id": 10,
      "code": "CP-1",
      "date": "1405/05/06",
      "order": {
        "id": 88,
        "number": "PI-3493",
        "items": [
          {
            "id": 5,
            "bundle_id": 7,
            "bundle": { "id": 7, "name": "پک شب یلدا", "description": "...", "featured_image": "https://..." },
            "quantity": 20,
            "line_total": 300000000
          }
        ]
      },
      "customer": { "id": 4, "legal_name": "دیجی کالا" },
      "order_amount": 2000000000,
      "discount_amount": 400000000,
      "status": "used",
      "status_label": "مصرف تخفیف",
      "budget": { "id": 1, "year": 1405, "quarter": 1, "quarter_label": "بهار" },
      "used_at": "1405/05/06 14:30",
      "returned_at": null
    }
  ],
  "meta": { "current_page": 1, "last_page": 1, "per_page": 20, "total": 1 }
}
```

Multiple coupons on one order appear as multiple ledger rows.

### 4.3 Yearly / quarterly / customers

- **Yearly** (`?year=&status=`): per-year `total_order_amount`,
  `total_discount_amount`, `allocated_budget`, `reserved_amount`,
  `consumed_amount`, `returned_amount`, `discount_percent`,
  `consumption_percent`, `status`.
- **Quarterly** (`?year=`): one row per season with `budget_id`,
  `allocated_amount`, `reserved_amount`, `consumed_amount`, `returned_amount`,
  `consumption_percent`, `status`.
- **Customers** (`?year=&quarter=&customer_id=&search=`): only `used` coupons;
  rows carry `customer_id`, `customer`, `order_count`, `total_order_amount`,
  `discount_received`, `seasons[]`.

## 5. Sales — create a coupon

`POST /admin/coupons`

```json
{
  "amount": 200000,
  "coupon_budget_id": 1
}
```

Validation:

| Field | Rules |
|---|---|
| `amount` | required, numeric, `>= 1` |
| `coupon_budget_id` | nullable, exists `coupon_budgets.id` |

Rules:

- `code` is **system-generated** in the format `[a-z]{2}-[0-9]{5}` (e.g. `ab-12345`). It is not sent by the client.
- If `coupon_budget_id` is omitted, the active budget for the current Jalali
  year/quarter is used.
- The budget must be `active`.
- `amount` must not exceed the budget's `available_amount`.
- The coupon starts `unused` and reserves its amount.

Response `200`:

```json
{
  "data": {
    "coupon": {
      "id": 10,
      "code": "CP-1",
      "amount": 200000,
      "status": "unused",
      "status_label": "رزرو تخفیف",
      "budget": {
        "id": 1,
        "year": 1405,
        "quarter": 1,
        "quarter_label": "بهار",
        "status": "active",
        "status_label": "فعال"
      },
      "invoice": null,
      "customer": null,
      "used_at": null,
      "returned_at": null,
      "created_at": "1405/05/06 14:30"
    }
  }
}
```

## 6. Sales — list / show / update / delete

| Method | Path | Notes |
|---|---|---|
| GET | `/admin/coupons?status=&invoice_id=&customer_id=&search=&per_page=20` | Paginated list |
| GET | `/admin/coupons/{coupon}` | Show |
| PUT | `/admin/coupons/{coupon}` | Update `amount` (unused only) |
| DELETE | `/admin/coupons/{coupon}` | Return an unused coupon |

Update payload:

```json
{ "amount": 250000 }
```

- Only `unused` coupons can be updated.
- Increasing `amount` is validated against the budget's `available_amount`.
- `code` is immutable and system-generated.

Delete/return:

- Only `unused` coupons can be deleted; used coupons return `422`.
- The coupon becomes `returned`, its amount is released from the budget, and its
  code becomes reusable.

All responses use `{ "data": { "coupon": { ... } } }`.

## 7. Sales — use a coupon on an order

`POST /admin/coupons/{coupon}/use`

Permission: `sales.coupons.manage` or `sales.shop.manage`.

```json
{ "invoice_id": 31, "customer_id": 4 }
```

Validation:

| Field | Rules |
|---|---|
| `invoice_id` | required, exists `invoices.id` |
| `customer_id` | nullable, exists `customers.id` |

Rules:

- Only `unused` coupons can be used.
- The budget must still be `active`.
- `customer_id` defaults to the invoice customer.
- The same invoice may receive multiple coupons.
- This path creates a `paid` coupon payment; `invoices.total` is unchanged.
- At checkout, send `coupon_codes[]` on `POST /admin/pre-invoices` (or the
  preview); that path applies the discount after tax and reduces `total`.
- The coupon becomes `used` and is linked to the invoice.

Response `200`:

```json
{
  "data": {
    "coupon": {
      "id": 10,
      "code": "CP-1",
      "amount": 200000,
      "status": "used",
      "status_label": "مصرف تخفیف",
      "invoice": { "id": 31, "pre_invoice_code": "12345", "number": "31", "total": 167860000 },
      "customer": { "id": 4, "legal_name": "شرکت درجی کالا" },
      "used_at": "1405/05/06 14:30"
    }
  }
}
```

## Coupon lifecycle

```
unused ──use──▶ used
   │
   └──delete──▶ returned
```

- `unused` reserves budget.
- `used` consumes budget and links to an invoice.
- `returned` releases budget and frees the code.

## Errors

| HTTP | When |
|---|---|
| 401 | Missing/invalid admin token |
| 403 | Missing finance/sales coupon permission |
| 404 | Budget/coupon/invoice/customer not found |
| 422 | Duplicate budget, closed budget, amount over available budget, duplicate code, non-unused coupon update/use/delete, inactive budget on use |

## Seed data

No coupon seed data. Budgets and coupons are created through the API.

## Current code gaps

None.

## Confirmed decisions

1. Finance assigns one budget per (`year`, `quarter`); sales creates coupons
   against the active budget.
2. A coupon is a fixed-amount discount record. Applied at checkout
   (`coupon_codes[]`) it reduces `invoices.total` after tax; applied via
   `POST /admin/coupons/{coupon}/use` it is a record only.
3. Coupons can be applied at checkout or after the order exists (see
   `docs/flows/18-cart-and-order.md` §5.1).
4. Multiple coupons may be applied to one order.
5. When the invoice is cancelled, used coupons become `cancelled` (unusable)
   and the coupon budget is recharged (counted under `returned_amount`). No
   wallet refund is created for coupons.
