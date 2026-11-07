# Supply-order finance flow

Base path: `/admin` · auth: Sanctum `admin-api` Bearer token.
Amounts use the same unit as invoice/supply-order amounts.

## 1. What changed

The finance gate is now part of the **خرید کالا (`buying`) checklist**, not a
supply-order creation step.

- Supply order is created normally.
- `buying` stage contains the finance-approval part.
- Every supply order gets a **Payment Request** — the payable record finance must
  pay to the supplier.
- A Payment Request may be auto-approved (no gate) or wait for finance.
- Finance creates **payment orders** under an approved request. Creating the
  first payment order marks the supply order finance-approved.

### Naming

On `supply_orders`:

| Field | Meaning |
|---|---|
| `requires_finance_approval` | nullable boolean; set inside the buying checklist |
| `finance_status` | current finance state |
| `finance_requirement_set_at/by` | who set the gate and when |
| `finance_approved_at/by` | final finance approval |

`finance_status` values:

- `pending_requirement` — not decided yet
- `pending_payment_request` — approval required, no request yet
- `pending_finance` — payment request awaiting finance approval
- `pending_payment_orders` — request approved, waiting for payment orders
- `approved` — finance approved (auto or first payment order created)
- `rejected` — payment request rejected

## 2. Payment Request

The existing `supply_order_requests` table is reused as the Payment Request.

Added fields:

- `system_amount` — snapshot of the supplier-quote-based amount
- `approval_mode` — `manual` or `automatic`
- `created_by`

Request statuses:

- `pending` — waiting for finance approval
- `approved` — finance approved; payment orders may be created
- `rejected` — finance rejected
- `not_required` — auto-approved because the buying checklist does not require a finance gate

`system_amount` is calculated as:

1. `supply_orders.final_amount` when set, otherwise
2. latest supplier quote `offered_price × ordered_quantity`.

## 3. Payment Orders

Stored in `supply_order_payment_orders`:

- `supply_order_id`, `supply_order_request_id`
- `amount`, `due_date`, `method`
- `status` — `pending` / `paid` / `cancelled`
- `paid_at`, `payment_date`, `reference`, bank snapshot, notes, `created_by`

A payment request has many payment orders. The request amount is only a
supplier-to-finance state; payment orders are manual.

---

## 4. Flow

### 4.1 Supply order created

No finance gate at creation. `buying` stage is pending.

### 4.2 Buying checklist decision

`PATCH /admin/supply-orders/{order}/payment-requirement`

```json
{ "requires_finance_approval": true }
```

- `true` → `finance_status = pending_payment_request`.
- `false` → creates an automatic Payment Request:
  - `document_amount = null`
  - `requested_amount = null`
  - `system_amount = fallback system amount`
  - `approval_mode = automatic`
  - `status = not_required`
  - supply order `finance_status = approved`
  - `buying` stage becomes `done`
  - The request **still appears** in the finance payment-requests listing.

### 4.3 Payment request creation (gate required)

`POST /admin/supply-orders/{order}/payment-requests`

```json
{
  "receipt_media_id": 91,
  "document_amount": 1200000,
  "requested_amount": 1000000
}
```

- `document_amount` is the stated total.
- `requested_amount` can be from 1 upward, independent of `system_amount`.
- Request status becomes `pending`; supply order `finance_status = pending_finance`.

### 4.4 Finance approval/rejection

`GET /admin/finance/supply-order-payment-requests`

Filters: `status`, `finance_status`, `supplier_id`, `supply_order_id`, `search`, `per_page`.

Response includes `meta.metrics` with counts and amounts:

- `pending`, `pending_amount`
- `approved`, `approved_amount`
- `rejected`, `rejected_amount`
- `not_required`, `not_required_amount`
- `total`, `total_system_amount`, `total_requested_amount`

`POST /admin/finance/supply-order-payment-requests/{request}/approve`

- Request becomes `approved`.
- Supply order becomes `pending_payment_orders`.
- Buying is **not** completed yet.

`POST .../{request}/reject`

```json
{
  "rejection_reason_id": 12,
  "rejection_notes": "مبلغ اصلاح شود."
}
```

- Request becomes `rejected`.
- Supply order `finance_status = rejected`.

### 4.5 Create payment orders

`POST /admin/finance/supply-order-payment-requests/{request}/payment-orders`

```json
{
  "orders": [
    { "amount": 400000, "due_date": "1405/09/01", "method": "bank_transfer" },
    { "amount": 600000, "due_date": "1405/10/01", "method": "cash" }
  ]
}
```

- Creates payment-order rows with status `pending`.
- First payment-order creation marks supply order `finance_status = approved`.
- `buying` stage becomes `done`.

### 4.6 Pay a payment order

`POST /admin/finance/supply-order-payment-orders/{paymentOrder}/pay`

```json
{ "method": "bank_transfer", "payment_date": "1405/09/05", "reference": "..." }
```

Marks the payment order `paid`.

### 4.7 Late receipt for no-gate request

`PUT /admin/supply-orders/{order}/payment-requests/{request}/receipt`

```json
{ "receipt_media_id": 91, "document_amount": 1200000 }
```

Only allowed for `not_required` requests. It updates the real total/receipt
without reopening finance approval.

---

## 5. Frontend notes

### Buying checklist

- Add a **finance approval part** inside the `buying` checklist.
- Use `PATCH .../payment-requirement` from that part.
- Show `finance_status` and `finance_status_label`.
- If `requires_finance_approval = false`, the finance part should show
  “auto-approved / no finance gate” and the request still appears in finance
  payment requests.
- `buying` completes automatically in the no-gate path; in the gated path it
  completes when the first payment order is created.

### Payment request listing

Use the finance-supply-order payment-request endpoints, not the old
`/supply-orders/{order}/requests/{request}/approve|reject` routes.

- Include **all** payment requests, including `not_required` auto-approved ones.
- Show `system_amount`, `document_amount`, `requested_amount`, status, supplier,
  supply order, and payment-order totals.
- Pending approval actions: approve/reject.
- Approved request: show “add payment orders” and existing orders.
- `not_required` request: show auto-approved badge and the late-receipt action.

### Legacy endpoints

The old supply-order request approval/rejection routes remain for backward
compatibility, but the new frontend should use the finance routes above.

---

## 6. Payment-order treasury endpoints

| Method | Path | Purpose |
|---|---|---|
| GET | `/admin/finance/supply-order-payment-requests/{request}` | payment-request detail |
| GET | `/admin/finance/supply-order-payment-orders` | treasury payment-order queue |
| GET | `/admin/finance/supply-order-payment-orders/{paymentOrder}` | payment-order detail |

`GET /admin/finance/supply-order-payment-orders` filters:

`status`, `supply_order_id`, `supply_order_request_id`, `supplier_id`,
`due_from`, `due_to`, `search`, `per_page`.

`meta.metrics`: `pending`/`pending_amount`, `paid`/`paid_amount`,
`cancelled`/`cancelled_amount`, `total`/`total_amount`.

Additional payment-request metrics:

- `payment_orders_count` / `payment_orders_amount` — issued payment orders
- `mismatch` / `mismatch_amount` — orders with `mismatch_acknowledged` or `mismatch_type`
- `rejected` / `rejected_amount` remains the request rejection metric

## 7. Frontend payload/response additions

### Payment request creation

`receipt_media_id` and `document_amount` are nullable for the credit/term path.

```json
{
  "receipt_media_id": null,
  "document_amount": null,
  "requested_amount": 1000000
}
```

### Payment order creation

Each order accepts:

```json
{
  "amount": 400000,
  "due_date": "1405/09/01",
  "method": "bank_transfer",
  "notes": "پرداخت اول",
  "mismatch_type": "amount_mismatch",
  "mismatch_acknowledged": true
}
```

### Paying a payment order

```json
{
  "method": "bank_transfer",
  "payment_date": "1405/09/05",
  "reference": "...",
  "receipt_media_id": 91,
  "cheque_media_id": null
}
```

The payment-order resource returns:

`receipt_media_id`, `receipt_url`, `cheque_media_id`, `cheque_url`, `notes`,
`mismatch_type`, `mismatch_acknowledged`, plus `supply_order` product/supplier
summary when loaded.

### Rejection context

Use `context=supply_order` for payment-request rejection. It is available from
`GET /admin/finance/supply-order-payment-requests/rejection-reasons`.

### Response envelopes

- `PATCH /admin/supply-orders/{order}/payment-requirement` → `data.supply_order`
- `POST /admin/supply-orders/{order}/payment-requests` → `data.payment_request` + `data.supply_order`
- `.../{request}/approve|reject` → `data.payment_request` (+ `data.supply_order`)
- `.../{request}/payment-orders` → `data.payment_orders` + `data.payment_request`
- `PUT .../{request}/receipt` → `data.payment_request` + `data.supply_order`
- `POST .../payment-orders/{paymentOrder}/pay` → `data.payment_order`

### Payment request resource shape

`GET /admin/finance/supply-order-payment-requests/{request}` returns:

- `supplier { id, name, legal_name, national_id, economic_code, account_holder, account_number, card_number, sheba_number }`
- `supply_order { id, product { id, name, sku }, invoice_number, invoice_type, invoice_type_label, net_total, tax_amount, final_amount, payment_execution, payment_execution_label, delivery_date, lead_time_normal, net_need, claimed_price, reference_invoice_number, reference_invoice_amount, invoice_media { id, url, file_name } }`
- `payments[] { id, amount, method, method_label, paid_at, reference, receipt_url, created_at }`
- `payment_orders[]` (full payment-order resource)
- `payment_orders_total`, `payment_orders_count`, `paid_amount`, `remaining_amount`
- `rejection_reason_title`, `rejection_notes`
- `invoice_media { id, url, file_name }` for the uploaded receipt
