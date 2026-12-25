# 28 — Supplier accounting

- Flow ID: `supply.supplier-accounting`
- Status: draft
- Audience: Admin frontend (Supply)
- Base path: `/admin/supplier-accounting`
- Auth: `auth:admin-api`
- Permissions: `supplier-accounting.view`, `supplier-accounting.manage`, plus the supply-role permissions `supply.officer`, `supply.printed-officer`, `supply.manager`, `supply.printed-manager`.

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
- `overpaid_amount` = Σ `max(0, paid money − effective invoice amount)` for
  active orders. When a cash-mode delayed order's shortfall is re-sourced to a
  different supplier and the supplier was paid more than the delivered value,
  the overpayment is also recorded as an open supplier credit (see §6).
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
- Supply-role access:
  - `supply.manager` sees all suppliers including printed.
  - `supply.printed-manager` sees only `is_printed_only = true` suppliers.
  - `supply.officer` / `supply.printed-officer` see only their assigned suppliers (`assigned_admin_id = current admin`).
  - Supplier accounting is read-only; there is no edit action and the apply-credit endpoint is removed.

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
      "overpaid_amount": 0,
      "credit_balance": 0,
      "open_orders_count": 1
    }
  ],
  "meta": { "current_page": 1, "last_page": 1, "per_page": 15, "total": 1, "from": 1, "to": 1 }
}
```

## 2. Supplier detail

`GET /admin/supplier-accounting/{supplier}?settlement_method=cash|credit&status=all|with_balance|overdue|settled|overpaid&page=&per_page=`

- `settlement_method` = tab (`cash` / `credit`).
- `status`:
  - `all` — every order (including cancelled).
  - `with_balance` — active order with `remaining > 0`.
  - `overdue` — active order with a `pending` payment order whose `due_date` is
    before today.
  - `settled` — active order with `remaining <= 0` and no overpayment.
  - `overpaid` — active order with `overpaid_amount > 0` (supplier owes us).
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
      "overpaid_amount": 0,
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
        "overpaid_amount": 0,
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
- `overpaid_amount = max(0, paid_money_amount - invoice_amount)` — when positive,
  the supplier was paid more than the delivered value and owes us the difference.
- `status` = `settled` / `with_balance` / `overdue` / `overpaid` / `cancelled`
  (`overpaid` label: «اضافه پرداخت»).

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

## 5. Apply a credit (removed)

`POST /admin/supplier-accounting/credits/{credit}/apply` is no longer available.
Supplier accounting is read-only; credits remain visible in §4.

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

### Shortfall overpayment credit

When a **cash-mode** delayed order's shortfall is re-sourced to a **different
supplier** (operation decision `new`) and the parent was already paid more than
its effective invoice amount (the delivered value), the overpayment
(`paid money − effective invoice`) becomes an open supplier credit with
`source_supply_order_id = parent order id` and notes
«اعتبار بابت کسری سفارش تامین #order». This is created once per parent order;
the supplier accounting shows it in `credit_balance` and the order's
`overpaid_amount` / `status = overpaid`.

## Errors

| HTTP | When |
|---|---|
| 401 | Missing/invalid admin token |
| 403 | Missing `supplier-accounting.*` |
| 404 | Supplier / order / credit not found |
| 422 | Invalid filter values |

## Confirmed decisions

1. Supplier accounting is a **supply** module, separate from finance.
2. Metrics are invoice-based with net debt (`open_purchase - credit_balance`).
3. `total_paid` counts actual money only; supplier-credit payment orders are not
   new money.
4. Cancellation credit = full paid amount (no goods received).
5. Applying a credit creates a `paid` + auto-approved payment order with
   `method = supplier_credit`, so final settlement is unchanged.
6. Supplier accounting is read-only; the apply-credit endpoint is removed.
7. Supply-role visibility follows the printed/assignment rules above.
8. Overpayment (paid money above the delivered value) is a supplier credit and
   is surfaced as `overpaid_amount` / `status = overpaid`.
