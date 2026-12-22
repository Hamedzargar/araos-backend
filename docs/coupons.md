# Coupons — API contract

Flow: `docs/flows/17-coupons.md`.

Base path: `/admin` · auth: Sanctum `admin-api` Bearer token.

All monetary values use the same unit as `invoices.total` (Rial).

## Reference values

| Field | Values |
|---|---|
| `quarter` | `1` = Spring, `2` = Summer, `3` = Autumn, `4` = Winter |
| `coupon status` | `unused` (رزرو تخفیف), `used` (مصرف تخفیف), `returned` (بازگشت بودجه), `cancelled` (لغو شده) |
| `budget status` | `active` (فعال), `closed` (بسته شده) |

Finance permissions: `finance.coupon-budgets.view`, `finance.coupon-budgets.manage`.
Sale permissions: `sales.coupons.view`, `sales.coupons.manage`.

---

## 1. Finance — coupon budgets

### 1.1 List budgets

`GET /admin/finance/coupon-budgets`

| Query | Notes |
|---|---|
| `year` | Jalali year, e.g. `1405` |
| `quarter` | `1..4` |
| `status` | `active` \| `closed` |
| `per_page` | default `20`, max `100` |

Response: paginated `CouponBudgetResource`:

```json
{
  "data": [
    {
      "id": 1,
      "year": 1405,
      "quarter": 1,
      "quarter_label": "بهار",
      "amount": 7000000000,
      "reserved_amount": 600000000,
      "consumed_amount": 400000000,
      "returned_amount": 400000000,
      "available_amount": 6000000000,
      "status": "active",
      "status_label": "فعال",
      "notes": "بودجه بهار",
      "created_at": "1405/01/01 10:00"
    }
  ],
  "links": { "...": "..." },
  "meta": { "current_page": 1, "last_page": 1, "per_page": 20, "total": 1 }
}
```

### 1.2 Assign a seasonal budget

`POST /admin/finance/coupon-budgets`

```json
{
  "year": 1405,
  "quarter": 1,
  "amount": 7000000000,
  "notes": "بودجه بهار"
}
```

- `year` — required, Jalali `1300..1500`.
- `quarter` — required, `1..4`.
- `amount` — required, numeric, `>= 1`.
- `notes` — optional.

Unique per (`year`, `quarter`); duplicate returns `422`.

Response: `{ "data": { "budget": { ... } } }`.

### 1.3 Close a budget

`PUT /admin/finance/coupon-budgets/{couponBudget}/close`

Response: `{ "data": { "budget": { ... } } }` with `status = "closed"`.

### 1.4 Summary cards

`GET /admin/finance/coupon-budgets/summary?year=1405&quarter=1`

Filters: `year?`, `quarter?`.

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

- `allocated_budget` = sum of matching seasonal budgets.
- `reserved_amount` = sum of `unused` coupons.
- `consumed_amount` = sum of `used` coupons.
- `returned_amount` = sum of `returned` **and** `cancelled` coupons.
- `available_budget` = `allocated - reserved - consumed` (never below 0). A
  `cancelled` coupon is neither reserved nor consumed, so its amount is recharged.
- `total_sales` = sum of non-cancelled invoice totals.

> **Invoice cancellation:** used coupons become `cancelled` (unusable) and their
> amount is recharged to the budget (reported under `returned_amount`). The
> coupon keeps its `invoice_id` / `customer_id` / `used_at` for audit and gets
> `returned_at` set.

### 1.5 Budget ledger

`GET /admin/finance/coupon-budgets/ledger`

| Query | Notes |
|---|---|
| `year` | budget year |
| `quarter` | budget quarter |
| `customer_id` | filter by customer |
| `invoice_id` | filter by order |
| `status` | `unused` \| `used` \| `returned` \| `cancelled` |
| `date_from` / `date_to` | Jalali date range on coupon creation |
| `search` | coupon code, invoice code, or customer legal name |
| `per_page` | default `20` |

Response: paginated ledger rows:

```json
{
  "data": [
    {
      "id": 10,
      "code": "CP-1",
      "date": "1405/05/06",
      "order": {
        "id": 88,
        "pre_invoice_code": "PI-3493",
        "number": "88",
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
  "links": { "...": "..." },
  "meta": { "...": "..." }
}
```

Multiple coupons on one order appear as multiple ledger rows.

### 1.6 Yearly summary

`GET /admin/finance/coupon-budgets/yearly?year=1405&status=active`

Filters: `year?`, `status?` (`active` / `closed`).

```json
{
  "data": {
    "years": [
      {
        "year": 1405,
        "total_order_amount": 232800000000,
        "total_discount_amount": 2800000000,
        "allocated_budget": 7000000000,
        "reserved_amount": 1000000000,
        "consumed_amount": 2240000000,
        "returned_amount": 320000000,
        "discount_percent": 1.2,
        "consumption_percent": 32,
        "status": "active",
        "status_label": "فعال"
      }
    ]
  }
}
```

No pagination; years are naturally small.

### 1.7 Quarterly details

`GET /admin/finance/coupon-budgets/quarterly?year=1405`

`year` defaults to the current Jalali year.

```json
{
  "data": {
    "year": 1405,
    "quarters": [
      {
        "quarter": 1,
        "quarter_label": "بهار",
        "budget_id": 1,
        "allocated_amount": 7000000000,
        "reserved_amount": 1000000000,
        "consumed_amount": 5000000000,
        "returned_amount": 1000000000,
        "consumption_percent": 71.43,
        "status": "active",
        "status_label": "فعال"
      },
      {
        "quarter": 3,
        "quarter_label": "پاییز",
        "budget_id": null,
        "allocated_amount": null,
        "reserved_amount": 0,
        "consumed_amount": 0,
        "returned_amount": 0,
        "consumption_percent": 0,
        "status": null,
        "status_label": "تخصیص داده نشده"
      }
    ]
  }
}
```

### 1.8 Customer consumption

`GET /admin/finance/coupon-budgets/customers?year=1405&quarter=1`

| Query | Notes |
|---|---|
| `year` | budget year |
| `quarter` | budget quarter |
| `customer_id` | single customer |
| `search` | customer legal name |
| `per_page` | default `20` |

Only `used` coupons are counted.

```json
{
  "data": [
    {
      "customer_id": 4,
      "customer": "دیجی کالا",
      "order_count": 23,
      "total_order_amount": 10000000000,
      "discount_received": 1000000000,
      "seasons": ["بهار", "تابستان"]
    }
  ],
  "meta": { "current_page": 1, "last_page": 1, "per_page": 20, "total": 1 }
}
```

---

## 2. Sale — coupons

A coupon is a fixed-amount discount record. Creating a coupon reserves its amount
from an active seasonal budget. Multiple coupons may be used on the same order.

### 2.1 List coupons

`GET /admin/coupons?status=unused&invoice_id=&customer_id=&search=&per_page=20`

Response: paginated `CouponResource`.

### 2.2 Create coupon

`POST /admin/coupons`

```json
{
  "amount": 200000,
  "coupon_budget_id": 1
}
```

- `code` — **system-generated** in the format `[a-z]{2}-[0-9]{5}` (e.g. `ab-12345`). It is not sent by the client.
- `amount` — required, numeric, `>= 1`.
- `coupon_budget_id` — optional. If omitted, the active budget for the current
  Jalali year/quarter is used.

Validation errors:
- `422 coupon_budget_id` — no active budget for the season, or budget closed.
- `422 amount` — amount exceeds available seasonal budget.

Response: `{ "data": { "coupon": { ... } } }` with `status = "unused"`.

### 2.3 Show coupon

`GET /admin/coupons/{coupon}`

Response: `{ "data": { "coupon": { ... } } }`.

### 2.4 Update coupon

`PUT /admin/coupons/{coupon}`

```json
{ "code": "CP-1A", "amount": 250000 }
```

Only `unused` coupons can be updated. Increasing the amount is validated against
the seasonal available budget. Response: `{ "data": { "coupon": { ... } } }`.

### 2.5 Use coupon

`POST /admin/coupons/{coupon}/use`

```json
{ "invoice_id": 88, "customer_id": 4 }
```

- Only `unused` coupons can be used.
- The budget must still be active.
- `customer_id` is optional; it defaults to the invoice customer.
- The same invoice may receive multiple coupons.
- This path creates a `paid` coupon payment; `invoices.total` is unchanged.

> **Checkout:** coupons can also be applied at checkout by sending
> `coupon_codes: ["CP-1"]` on `POST /admin/pre-invoices` (or the preview). That
> path applies the discount after tax and reduces `invoices.total`; creation
> marks the coupons `used` and links them to the invoice.

Response: `{ "data": { "coupon": { ... } } }` with `status = "used"`.

### 2.6 Delete / return an unused coupon

`DELETE /admin/coupons/{coupon}`

- Only `unused` coupons can be deleted.
- The coupon becomes `returned`, its amount is released from the seasonal budget,
  and its code becomes reusable.
- Used coupons return `422`.

Response: `{ "data": { "coupon": { ... } } }`.

---

## 3. Coupon resource shape

```json
{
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
```

`invoice` and `customer` are populated after the coupon is used.

---

## Quick route check

```bash
php artisan route:list --path=coupon
```
