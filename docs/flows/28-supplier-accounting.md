# 28 — Supplier accounting

- Flow ID: `supply.supplier-accounting`
- Status: draft
- Audience: Admin frontend (Supply)
- Base path: `/admin/supplier-accounting`
- Auth: `auth:admin-api`
- Permissions: `supplier-accounting.view`, `supplier-accounting.manage`

## Purpose

Supply-scoped view of supplier purchases, payments and credits. It is separate
from the finance payment-request queue: finance owns the payment actions, supply
owns the supplier relationship and the purchase/credit balance.

## Rules

- One row per supplier.
- `total_purchase` = Σ invoice amount (`document_amount`, fallback
  `requested_amount` / `system_amount`).
- `total_paid` = Σ **paid money** payment orders (`status = paid`,
  `supplier_credit_id = null`). Supplier-credit payment orders are not new money.
- `open_purchase` = Σ remaining (`requested_amount - paid`) for active
  (non-cancelled) orders.
- `total_debt` = `max(0, open_purchase - credit_balance)`.
- `credit_balance` = Σ open supplier credits' `remaining_amount`.
- `open_orders_count` = active orders with a remaining amount.
- For a parent order whose shortfall was re-sourced to a **different supplier**
  in cash mode, the parent's invoice/requested amount is reduced by the
  shortfall's per-unit value (`effective_invoice_amount` /
  `effective_requested_amount`). This prevents counting the missing part twice
  (parent + child). Credit mode is already adjusted by the operation decision.
- Same-supplier complementary (child) orders are free (zero amounts), so they
  add nothing to the debt.

## 1. Supplier list

`GET /admin/supplier-accounting?search=&page=&per_page=`

Response `200`:

```json
{
  "data": [
    {
      "supplier": { "id": 1, "name": "...", "legal_name": "...", "national_id": "..." },
      "total_purchase": 1500,
      "total_paid": 900,
      "total_debt": 600,
      "open_purchase": 600,
      "credit_balance": 0,
      "open_orders_count": 1
    }
  ],
  "meta": { "current_page": 1, "last_page": 1, "per_page": 15, "total": 1, "from": 1, "to": 1 }
}
```

## 2. Supplier detail

`GET /admin/supplier-accounting/{supplier}?settlement_method=cash|credit&status=all|with_balance|overdue|settled&page=&per_page=`

- `settlement_method` = tab (`cash` / `credit`).
- `status`:
  - `all` — every order (including cancelled).
  - `with_balance` — active order with `remaining > 0`.
  - `overdue` — active order with a `pending` payment order whose `due_date` is
    before today.
  - `settled` — active order with `remaining <= 0`.
- `summary` is always computed over **all** supplier orders (not the filtered
  page).

Response `200`:

```json
{
  "data": {
    "supplier": { "id": 1, "name": "...", "legal_name": "...", "national_id": "..." },
    "summary": {
      "total_purchase": 1500,
      "total_paid": 900,
      "total_debt": 600,
      "open_purchase": 600,
      "credit_balance": 0,
      "open_orders_count": 1
    },
    "orders": [
      {
        "id": 10,
        "product": { "id": 5, "name": "...", "sku": "..." },
        "invoice_amount": 1000,
        "requested_amount": 1000,
        "paid_amount": 400,
        "paid_money_amount": 400,
        "remaining_amount": 600,
        "status": "with_balance",
        "status_label": "مانده‌دار",
        "settlement_method": "cash",
        "supply_order_status": "ordered",
        "supply_order_status_label": "ثبت شده",
        "is_overdue": false,
        "due_date": "1405/09/01",
        "payment_request": {
          "id": 3,
          "status": "approved",
          "status_label": "تایید شده",
          "document_amount": 1000,
          "requested_amount": 1000,
          "system_amount": 1000
        },
        "payment_orders": [],
        "created_at": "1405/08/01 10:00"
      }
    ]
  },
  "meta": { "current_page": 1, "last_page": 1, "per_page": 15, "total": 1, "from": 1, "to": 1 }
}
```

- `paid_amount` includes supplier-credit payment orders.
- `paid_money_amount` excludes them (actual money).
- `remaining_amount = max(0, requested_amount - paid_amount)`.
- `status` = `settled` / `with_balance` / `overdue` / `cancelled`.

## 3. Order drawer

`GET /admin/supplier-accounting/{supplier}/orders/{order}`

Returns `{ "data": { "supply_order": { ... } } }` (full `SupplyOrderResource`,
including payment requests, payment orders, stages and payments).

## 4. Supplier credits

`GET /admin/supplier-accounting/{supplier}/credits`

```json
{
  "data": {
    "supplier": { "id": 1, "name": "...", "legal_name": "...", "national_id": "..." },
    "credit_balance": 400,
    "credits": [
      {
        "id": 1,
        "supplier_id": 1,
        "source_supply_order_id": 10,
        "amount": 400,
        "remaining_amount": 400,
        "status": "open",
        "status_label": "باز",
        "notes": "اعتبار از لغو سفارش تامین #10",
        "created_at": "1405/08/01 10:00"
      }
    ]
  }
}
```

## 5. Apply a credit

`POST /admin/supplier-accounting/credits/{credit}/apply`

```json
{ "supply_order_id": 20, "amount": 400 }
```

- Credit must be `open` and belong to the same supplier as the order.
- Order must not be cancelled and must have a `pending`/`approved` payment
  request.
- `amount` must be `> 0`, `<= credit.remaining_amount`, and must not exceed the
  request cap (`SupplyOrderPaymentOrderGuard`).
- Creates a `supply_order_payment_order`:
  - `method = supplier_credit`
  - `status = paid`
  - `supplier_approved_at = now()` (auto-approved)
  - `supplier_credit_id = credit.id`
- Decrements `credit.remaining_amount`; when it reaches `0`, `status = used`.
- Runs `syncFinalSettlementStage()` so the order can settle.

Response `200`:

```json
{
  "data": {
    "payment_order": { "...": "..." },
    "credit": { "...": "..." },
    "supply_order": { "...": "..." }
  }
}
```

## 6. Cancellation credit

When a supply order is cancelled (`POST /admin/supply-orders/{order}/cancel` or
the automatic invoice-cancellation path):

- `pending` payment orders are cancelled.
- Paid payment orders funded by an earlier supplier credit are cancelled and the
  credit is restored (no double credit).
- Paid money payment orders become a new open `supplier_credits` row for the
  supplier, with `source_supply_order_id` = the cancelled order.
- The credit is used on the next supply order via §5.

Stage-1/stage-2 "couldn't supply" rejection is **not** a cancellation: it
creates a pending operation decision (flow 21 §4.2) and does not create a
supplier credit.

## Errors

| HTTP | When |
|---|---|
| 401 | Missing/invalid admin token |
| 403 | Missing `supplier-accounting.*` |
| 404 | Supplier / order / credit not found |
| 422 | Credit not open, supplier mismatch, cancelled order, no active payment request, amount invalid, request cap exceeded |

## Confirmed decisions

1. Supplier accounting is a **supply** module, separate from finance.
2. Metrics are invoice-based with net debt (`open_purchase - credit_balance`).
3. `total_paid` counts actual money only; supplier-credit payment orders are not
   new money.
4. Cancellation credit = full paid amount (no goods received).
5. Applying a credit creates a `paid` + auto-approved payment order with
   `method = supplier_credit`, so final settlement is unchanged.
