# 27 — Invoice cancellation

- Flow ID: `sales.invoice-cancellation`
- Status: canonical
- Audience: Admin frontend (Sales + Finance + Supply/Operations)
- Base paths: `/admin/pre-invoices`, `/admin/finance/pre-invoices`, `/admin/supply-orders`
- Auth: `auth:admin-api`
- Permissions:
  - `sales.pre-invoices.manage` / `sales.pre-invoices.manage.own` (request cancellation for pre-invoices)
  - `sales.invoices.manage` / `sales.invoices.manage.own` (request cancellation for invoices)
  - `finance.pre-invoices.view` / `finance.pre-invoices.manage` (finance decision)
  - `finance.cancellation-requests.view` / `finance.cancellation-requests.manage` (cancellation requests)
  - `supply.officer` / `supply.printed-officer` (cancel a flagged supply order)

## v2 — Lead stage on cancellation (implemented)

- Before conversion: lead reverts to `funnel_3` (code reusable).
- After conversion: lead becomes `cancelled`.
- `leads.lead_code` replaces `pre_invoice_code`.

## Purpose

Cancellation is a **finance-approved request** for invoices that have already
been converted (`finance_approved` / `supply`). A **pre-invoice** (not yet
converted) is cancelled immediately without finance approval.

## 1. Cancellation window

Allowed only while the invoice is in:

| Status | Allowed |
|---|---|
| `pre_invoice` | ✅ **auto-cancel** (no finance approval) |
| `finance_approved` | ✅ finance-approved request |
| `supply` | ✅ finance-approved request |
| `production` | ✅ finance-approved request |
| `ready_for_delivery` | ❌ |
| `completed` | ❌ |
| `cancelled` | ❌ |

Direct `POST /admin/pre-invoices/{invoice}/status` with `cancelled` is blocked.

## 2. Guards

Cancellation request and approval are blocked with `422` when:

- any invoice payment is `pending` (finance has not approved/rejected it)
- any payment has `decision_required = true` (cheque past due / credit past due)
- another cancellation request is already `pending`
- the invoice is already `ready_for_delivery`, `completed`, or `cancelled`

A `cancelled` invoice also rejects `POST /admin/pre-invoices/{invoice}/payments`
with `422` (`errors.invoice`): no new payment (manual or wallet) can be added
after cancellation.

## 3. Sales requests cancellation

`POST /admin/pre-invoices/{invoice}/cancel`

```json
{ "rejection_reason_id": 12, "rejection_notes": "..." }
```

- `rejection_reason_id` must be a `pre_invoice` context reason.
- **`pre_invoice`:** the invoice is cancelled immediately. The cancellation is
  recorded as an already-approved request (`status = approved`,
  `cancellation_penalty = 0`, `decided_by = requester`, `decided_at = now()`).
  The lead returns to `pre_invoice` and its one-time code is freed for reuse.
  Response: `data.cancellation_request.status = approved` and
  `data.invoice.status = cancelled`.
- **`finance_approved` / `supply`:** creates an `invoice_cancellation_requests`
  row with `status = pending`. The invoice is **not** cancelled yet.
- Response (pending):

```json
{
  "data": {
    "cancellation_request": { "id": 1, "status": "pending", "...": "..." },
    "invoice": { "id": 31, "status": "pre_invoice", "...": "..." }
  }
}
```

## 4. Finance decision

### List pending requests

`GET /admin/finance/pre-invoices/cancellation-requests?status=pending`

Filters:

| Query | Notes |
|---|---|
| `status` | `pending` \| `approved` \| `rejected` \| `done` (`approved` + `rejected`). Multiple values allowed: `status[]=approved&status[]=rejected` or `status=approved,rejected`. |
| `invoice_id` | Exact invoice id. |
| `search` | Matches customer `legal_name` / `trade_name`, invoice `pre_invoice_code`, or the request `id` (numeric search). |
| `per_page` | Default `20`, max `100`. |

- Invalid `status` values return `422` (`errors.status`).
- Results are ordered by `id` desc and paginated; `meta` carries pagination.

### Request detail (finance drawer)

`GET /admin/finance/pre-invoices/cancellation-requests/{request}`

Returns the cancellation request plus the order/customer context needed for the
approve/reject drawer:

- `cancellation_request`: base request fields (status, reason, `rejection_notes`,
  `cancellation_notes`, requester, created_at, ...)
- `invoice`: `id`, `pre_invoice_code`, `number`, `status`, `status_label`,
  `total`, `quantity`, `coupon_amount`, `credit_amount`, `paid_amount`,
  `created_at`
- `customer`: `id`, `legal_name`, `national_id`, `economic_code`, `trade_name`,
  `industry`, `industry_label`, `contact { full_name, phone, email }`
- `supply_orders`: `total`, `in_progress` (buying stage done, not
  received/cancelled)
- `refund_preview`: `paid_amount`, `cancellation_penalty` (0), `refund_amount`,
  `formula` (`max(0, paid_amount - cancellation_penalty)`), `message`

`refund_preview.refund_amount` is the maximum refund (penalty 0). The frontend
recalculates it when finance enters a penalty:
`max(0, paid_amount - cancellation_penalty)`.

### Approve

`POST /admin/finance/pre-invoices/cancellation-requests/{request}/approve`

```json
{ "cancellation_penalty": 300000, "cancellation_notes": "توضیح نحوه تایید/لغو" }
```

- `cancellation_penalty` is required, numeric, `>= 0`.
- `cancellation_notes` is optional; when sent it must be a non-empty string
  (whitespace-only returns `422` on `cancellation_notes`). Stored on the
  cancellation request and returned as `cancellation_notes` in
  `InvoiceCancellationRequestResource` / `InvoiceCancellationRequestDetailResource`.
- On approval the invoice is cancelled and the effects below are applied.
- Stores `cancellation_penalty` on the cancellation request.

### Reject

`POST /admin/finance/pre-invoices/cancellation-requests/{request}/reject`

```json
{ "rejection_reason_id": 12, "rejection_notes": "..." }
```

- `rejection_reason_id` must be a `pre_invoice` context reason.
- Request becomes `rejected`; the invoice stays unchanged.
- The request is dead. Sales can submit a new cancellation request.

## 5. Wallet refund and cancellation penalty

The refund base is the **finance-verified paid amount**:

```text
refundable_paid = Σ paid, non-coupon, non-credit payments
refund          = max(0, refundable_paid - cancellation_penalty)
```

- Only `status = paid`, `credit_id = null`, `method != coupon` payments count.
- Bounced / overdue / rejected payments do not count.
- Coupons and credits do not count.
- **Auto-cancel (`pre_invoice`)** uses `cancellation_penalty = 0`, so the full
  refundable paid amount is returned to the wallet. It is used by the sales
  SLA expiry in `funnel_4` with the system rejection reason «انقضای مهلت SLA»
  (context `pre_invoice`); if a payment is pending, a payment decision is
  required, or a cancellation request is pending, auto-cancel is blocked and
  the SLA expiry retries on later runs.
- If `refund > 0`, a wallet `credit` is created.
- If `refundable_paid < cancellation_penalty`, no wallet refund is created and
  the remaining amount is the customer's cancellation debt:
  `cancellation_penalty - refundable_paid`.

After cancellation, the customer debt base is `cancellation_penalty` instead of
the order total.

The resulting wallet ledger rows are visible at
`GET /admin/customers/{customer}/wallet/transactions` (flow 14 §8).

## 6. Effects on cancellation approval

| Entity | Effect |
|---|---|
| Invoice | `status = cancelled`; stores cancellation reason/notes |
| Lead | Before conversion: returns to `funnel_3` and the code is freed (`pre_invoice_created_at = null`). After conversion: `stage = cancelled`. In both cases the active assignment SLA is reset for the target stage (`funnel_3` timer rule / `cancelled` clears `deadline` + `sla_minutes`) and `sla_expired_at` is cleared |
| Wallet | Credit `refund` (if positive) with an invoice reference |
| Credits | All non-cancelled/non-rejected credits become `cancelled`; their credit payments become `cancelled` |
| Coupons | Used coupons become `cancelled` (unusable); the coupon budget is recharged and counted under `returned_amount` |
| Design projects | `status = cancelled` |
| Production batches | Unfinished batches cancelled and their slot `consumed_capacity` released; completed batches stay as-is |
| Stock reservations | Released; `warehouse_stock.reserved` decremented; `on_hand` stays |
| Supply orders | See §7 |

## 7. Supply order cancellation rules

On invoice cancellation, each open supply order is handled by its stage:

1. **Stage 1 (`buying`) is not done**  
   → automatically cancelled with the invoice.
   - Supplier capacity for the undelivered quantity is released.
   - Stock reservations for the order are released.
   - The order status becomes `cancelled`.

2. **Stage 1 (`buying`) is done, but warehouse has not received items**  
   → flagged with `can_be_cancelled = true` and
   `cancellation_requested_at = now()`.
   - The order stays `ordered`.
   - Supplier capacity is **not** released yet.
   - Admin sees a warning in the supply order:
     > «سفارش مادر لغو شده است. با تامین‌کننده تماس بگیرید و در صورت تایید، این سفارش تامین را لغو کنید.»
   - Admin cancels it after supplier confirmation:
     `POST /admin/supply-orders/{order}/cancel`
   - This is the **only** admin cancellation path for a supply order.
   - On cancellation, pending payment orders are cancelled and the paid money
     becomes a supplier credit (flow 28 §6).

3. **After warehouse receives items** (`warehouse_status` is set)  
   → no cancellation. Stock stays in the warehouse as unreserved `on_hand`.

Delivered orders are never cancelled.

> **Frozen while cancelling:** while the cancellation is pending finance approval
> (or after the invoice is cancelled), the supply order cannot progress. Every
> supply-order mutation (stage updates, buying checklist, delivery date, delay,
> warehouse approval, payment orders, etc.) returns `422` with
> `errors.invoice`. Only the explicit
> `POST /admin/supply-orders/{order}/cancel` action is allowed.

## 8. Payment decision prerequisite

Some payments need a finance decision before cancellation can be requested:

- **Cheque** past `check_due_date` while `pending`:
  - `decision_required = true`
  - actions: `mark_paid`, `mark_bounced`
- **Bounced cheque**:
  - `decision_required = false`
  - optional action: `mark_paid`
- **Credit** past `due_date` while `paid`:
  - `decision_required = true`
  - actions: `extend`, `mark_overdue`
- **Credit overdue**:
  - dead, no actions; sale can add a new payment.

`bounced` and `overdue` payments are excluded from all paid totals.

Decision endpoints:

- `GET /admin/finance/payments?decision_required=1` (also accepts `true`)
- `POST /admin/finance/payments/{payment}/mark-paid`
- `POST /admin/finance/payments/{payment}/mark-bounced`
- `POST /admin/finance/payments/{payment}/mark-overdue`
- `POST /admin/finance/payments/{payment}/extend` `{ "due_date": "..." }`

## 9. Customer debt listing

Customer-scoped debt listing. One row per customer; the detail breaks the debt
down per order.

- `GET /admin/finance/customer-debts?search=&per_page=`
  - `customer { id, name, legal_name, trade_name }` (`name` = `trade_name ?? legal_name`)
  - `orders_count`
  - `total_debt`
  - `last_payment_date`
  - `wallet_balance`
- `GET /admin/finance/customer-debts/{customer}`
  - `data.customer { id, name, legal_name, trade_name, national_id, wallet { balance } }`
  - `data.customer.summary { orders_count, total_debt, last_payment_date }`
  - `data.customer.orders[]`:
    - `order_id` (invoice id), `order_number` (string id), `pre_invoice_code`
    - `status`, `status_label`
    - `total`, `paid_amount`, `debt_amount`, `cancellation_penalty`
    - `created_at`, `payments[]`

Debt calculation:

```text
active invoice:    debt = max(0, conversion_base_amount - conversion_paid_amount)
cancelled invoice: debt = max(0, cancellation_penalty - refundable_paid)
```

- `conversion_paid_amount` counts paid non-coupon payments **and** consumed/paid
  credits, so credit-paid orders are not counted as debt.
- `paid_amount` on an order row is the invoice's total paid (all paid payments,
  including coupons and credits); `total - paid_amount = debt_amount` for active
  orders.
- There is no `overdue_debt`, `decision_required_count`, or `next_due_date` on
  this screen: those are payment-queue concepts, not debt. Use
  `GET /admin/finance/payments?decision_required=1` for payments awaiting a
  finance decision.

## 10. Frontend brief

- Cancellation button is enabled only when `can_request_cancellation = true`.
- **`pre_invoice`:** the cancel call returns an **approved** request and the
  invoice is already `cancelled`. Refresh the invoice, wallet, coupons and
  credits immediately; do not wait for finance. The lead's code is freed
  (`already_invoiced = false`), so it can be used to create a new pre-invoice.
- **`finance_approved` / `supply`:** the request stays `pending` until finance
  decides.
- Persist the pending state with:
  - `cancellation_status` / `cancellation_status_label`
  - `cancellation_pending` (boolean)
  - `cancellation` (latest request object, including `id`, `status`, reason, notes)
- When `cancellation_pending = true`, show **«در انتظار تایید مالی»** and hide
  the request-cancellation button.
- Request cancellation with reason + notes.
- Finance list: `cancellation-requests?status=pending`.
- Finance approve modal must include **cancellation_penalty** (>= 0) and may
  send `cancellation_notes`.
- Finance reject modal uses a `pre_invoice` reason; after rejection sales can
  request again.
- Supply order flagged with `can_be_cancelled = true` shows the warning box and
  a confirmation modal; call the supplier before cancelling.
- Do not show the supply-order cancel action once `warehouse_status` is set.
- Payment decisions:
  - show `decision_required` / `decision_type` / `allowed_actions`
  - cheque: mark paid / mark bounced; bounced can still be marked paid
  - credit: extend due date / mark overdue
- Customer debt screens use `finance/customer-debts`.

## 11. Errors

| HTTP | When |
|---|---|
| 401 | Missing/invalid admin token |
| 403 | Missing permission |
| 404 | Invoice / cancellation request / supply order not found |
| 422 | Cancellation not allowed in status, pending payment, decision required, pending request, invalid reason, negative penalty, supply order not flagged, supply order already received, add payment on a cancelled invoice, invalid `status` filter |

## 12. Confirmed decisions

1. Cancellation is allowed only in `pre_invoice`, `finance_approved`, `supply`, `production` (disabled from `ready_for_delivery` onward).
2. Pending payments and payments needing a decision block cancellation.
3. Finance approves/rejects cancellation requests; rejection is dead and sale can re-request.
4. Finance must enter `cancellation_penalty` on approval.
5. Refund = `max(0, refundable_paid - cancellation_penalty)` to wallet.
6. Consumed/active credits are cancelled (and their credit payments); no wallet credit for credits.
7. Used coupons become `cancelled` (unusable); the coupon budget is recharged (counted under `returned_amount`).
8. Lead: before conversion returns to `funnel_3` (code freed); after conversion `cancelled`. The active assignment SLA is reset for the target stage (`funnel_3` timer rule; `cancelled` clears `deadline`/`sla_minutes`) and `sla_expired_at` is cleared. Design projects → `cancelled`.
9. Unfinished production batches cancelled and their capacity released; completed batches stay; stock reservations released.
10. Supply orders auto-cancel while stage 1 (`buying`) is not done; after stage 1 they are flagged for admin cancellation; after warehouse receipt they cannot be cancelled.
11. Bounced / overdue payments are excluded from paid sums.
12. Customer debt listing is customer-scoped.
13. A `pre_invoice` is auto-cancelled without finance approval; the request is
    recorded as approved with a zero penalty. Converted invoices
    (`finance_approved` / `supply` / `production`) still require finance approval.
    Sales SLA expiry in `funnel_4` triggers this auto-cancel (reason «انقضای مهلت
    SLA») and then moves the lead to `cold_pool` with `cold_pool_source = sales`;
    blocked auto-cancel leaves the lead in `funnel_4` with `sla_expired_at` set
    and retries on later `leads:sla` runs.
14. A pre-invoice cancelled before conversion frees the lead's one-time code
    (`pre_invoice_created_at` cleared) so a new pre-invoice can be created with
    the same code. A converted invoice keeps the lead `cancelled`.
