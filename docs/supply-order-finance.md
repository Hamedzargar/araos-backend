# Supply-order finance flow

Base path: `/admin` · auth: Sanctum `admin-api` Bearer token.
Amounts use the same unit as invoice/supply-order amounts.

Permissions: `finance.supply-order-payment-requests.view` / `.manage` (payment
requests), `finance.supply-order-payment-orders.view` / `.manage` / `.pay`
(payment orders), `finance.supply-orders.view` / `.manage` (supplier payments
group). `manage` does not grant `pay`; `pay` is required to submit payment.

## 1. What changed

The finance gate is now part of the **خرید کالا (`buying`) checklist**, not a
supply-order creation step.

- Supply order is created normally.
- `buying` stage contains the finance-approval part.
- Every supply order gets a **Payment Request** — the payable record finance must
  pay to the supplier.
- A Payment Request may be auto-approved (no gate) or wait for finance.
- Finance creates **payment orders** under a pending request. Creating the first
  payment order approves the request and marks the supply order finance-approved.
  There is no manual approve action.
- **Cash:** the first payment order must be **paid** and **supplier-approved**
  before `buying` completes. The supplier sees the order's payment orders and
  approves the paid one.
- **Credit:** the purchase invoice is uploaded at stage 4 (`invoice_upload`).
  Uploading it auto-completes the stage and starts `final_settlement`. Finance
  approval is still required and is derived by creating the first payment order.
  There is no invoice-level supplier approval; supplier approval is per payment
  order (same as cash).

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
- `pending_finance` — payment request awaiting finance action
- `approved` — finance approved (auto, or first payment order created)
- `rejected` — payment request rejected

> `pending_payment_orders` is a legacy value and is no longer set by the flow.

## 2. Payment Request

The existing `supply_order_requests` table is reused as the Payment Request.

Added fields:

- `system_amount` — snapshot of the supplier-quote-based amount
- `approval_mode` — `manual` or `automatic`
- `created_by`

Request statuses:

- `pending` — waiting for finance action
- `approved` — derived when the first payment order is created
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
- Blocked `422` (`requires_finance_approval`) for a cancelled supply order or a
  free (same-supplier complementary) supply order.

### 4.3 Payment request creation (gate required)

`POST /admin/supply-orders/{order}/payment-requests`

```json
{
  "receipt_media_id": 91,
  "document_amount": 1200000,
  "requested_amount": 1000000,
  "supplier_bank_account_id": 3
}
```

- `document_amount` is the stated total.
- `requested_amount` can be from 1 upward, independent of `system_amount`.
- Request status becomes `pending`; supply order `finance_status = pending_finance`.
- Blocked `422` (`payment_request`) for a cancelled supply order or a free
  (same-supplier complementary) supply order.
- **Supplier profile gate:** the order's supplier must have `is_profile_completed = true`, otherwise `422` with `errors.supplier` («پروفایل تامین‌کننده تکمیل نشده است.»). The automatic `not_required` request (credit/no-gate path) is **not** gated.
- **Bank selection:** send `supplier_bank_account_id` (an account saved on the supplier) **or** plain-text `bank_name` / `bank_account_holder` / `bank_account_number` / `bank_card_number` / `bank_sheba_number`. Plain text is snapshotted on the request (`bank_snapshot`) and is **not** saved to the supplier. If neither is sent, the supplier's default account is snapshotted. Plain-text bank fields are digits only: `bank_account_number` 1–16 digits, `bank_card_number` exactly 16 digits, `bank_sheba_number` `IR` + 24 digits (see `docs/validation-formats.md`). See `docs/flows/11-suppliers.md` §11.

Credit/term orders auto-create a `not_required` payment request. When the
invoice is uploaded in stage 4, the same request is updated with the real
`document_amount` / `requested_amount` and moved to `pending`, and the
`invoice_upload` stage is auto-marked `done`. The supply-order resource returns
`document_amount` from the latest payment request when one exists, otherwise
from `supply_orders.document_amount`.


### 4.4 Reject a payment request

`POST /admin/finance/supply-order-payment-requests/{request}/reject`

```json
{ "rejection_reason_id": 12, "rejection_notes": "..." }
```

- Only a `pending` request with **no active payment order** can be rejected.
- `rejection_reason_id` must be a `supply_order` context reason.
- Marks the request `rejected` and stores the reason/title/notes.
- The uploaded receipt and stated/requested amounts are dead and excluded from
  the order amounts.
- **Cash:** `finance_status = pending_payment_request`; the supplier creates a
  new payment request with a new receipt.
- **Credit:** the order's `invoice_media_id` / `document_amount` /
  `requested_amount` are cleared, `invoice_upload` is reopened, and a fresh
  `not_required` request is prepared for the next upload.
- The request resource exposes `can_reject` so the frontend can gate the action.

`GET /admin/finance/supply-order-payment-requests`

Filters: `status`, `finance_status`, `supplier_id`, `supply_order_id`, `search`, `per_page`.

Response includes `meta.metrics` with counts and amounts:

- `pending`, `pending_amount`
- `approved`, `approved_amount`
- `rejected`, `rejected_amount`
- `not_required`, `not_required_amount`
- `total`, `total_system_amount`, `total_requested_amount`

There is **no manual approve endpoint**. A request is approved only by creating
its first payment order (see 4.5).

### 4.5 Create payment orders (derives approval)

`POST /admin/finance/supply-order-payment-requests/{request}/payment-orders`

```json
{
  "orders": [
    { "amount": 400000, "due_date": "1405/09/01", "method": "bank_transfer" },
    { "amount": 600000, "due_date": "1405/10/01", "method": "cash" }
  ]
}
```

- Allowed for a `pending` or `approved` request.
- Blocked `422` (`payment_request`) for a cancelled supply order or a free
  (same-supplier complementary) supply order.
- Creates payment-order rows with status `pending`.
- The **mismatch type** belongs to the payment request, not the payment order.
  When the request has a mismatch (`has_mismatch = true`) and no type is stored
  yet, the first payment-order creation must send `mismatch_type` (top-level, or
  on the first order row) from `config/supply_order.php` (`WE` | `WS` | `BS`).
  It is stored once on the request; later payment orders do not need it. When
  there is no mismatch, `mismatch_type` must be omitted.
- The cap is the request total: the sum of active payment orders may not exceed
  `document_amount` (the receipt/invoice total). Before a credit invoice is
  uploaded (`document_amount` is null) the cap is `system_amount`.
- Creating the first payment order derives approval: the request becomes
  `approved` (`approved_by` / `approved_at` set) and the supply order
  `finance_status = approved`.
- `buying` stays `in_progress`; it is **not** completed here.

### 4.6 Pay a payment order

`POST /admin/finance/supply-order-payment-orders/{paymentOrder}/pay`

Permission: `finance.supply-order-payment-orders.pay` (`manage` alone returns
`403`).

```json
{ "method": "bank_transfer", "payment_date": "1405/09/05", "reference": "..." }
```

Marks the payment order `paid`.

### 4.7 Supplier approves or rejects the payment order

`POST /admin/supply-orders/{order}/payment-orders/{paymentOrder}/approve`

- The supplier approves a **paid** payment order.
- Sets `supplier_approved_at` / `supplier_approved_by` on the payment order.
- Completes `buying` so the order can proceed to delivery.
- Rejected with `422` when the order is not `paid`.

`POST /admin/supply-orders/{order}/payment-orders/{paymentOrder}/reject`

```json
{ "rejection_reason_id": 12, "rejection_notes": "..." }
```

- Only a **paid** payment order can be rejected, and it must not already be
  supplier-approved.
- `rejection_reason_id` must be a `payment` context reason.
- Sets `status = rejected` (label «رد تامین») and stores `rejection_reason_id`,
  `rejection_reason_title`, `rejection_notes`, `rejected_at`, `rejected_by`
  (`{ id, name }` of the rejecting admin).
- **The rejected order is dead:** it is excluded from the active totals, the
  request cap, the cash `buying` gate, and final settlement. It cannot be paid
  or approved again. Finance must create a **new payment order** on the same
  request; the rejected row stays for audit.
- Final settlement is derived from the **sum of supplier-approved payment
  orders** (rejected/cancelled excluded) reaching the requested amount.

### 4.8 Credit invoice upload updates the payment request

Credit orders auto-create a `not_required` payment request with fallback
`system_amount`. When the invoice is uploaded in stage 4, the same request is
updated with the real `document_amount` / `requested_amount` and moved to
`pending`; the `invoice_upload` stage is auto-marked `done` and
`final_settlement` starts. Finance approval is still required: creating the
first payment order approves the request and marks the supply order
finance-approved. There is no invoice-level supplier approval; supplier approval
is per payment order (same as cash).

### 4.9 Late receipt for no-gate request

`PUT /admin/supply-orders/{order}/payment-requests/{request}/receipt`

```json
{
  "receipt_media_id": 91,
  "document_amount": 1200000,
  "supplier_bank_account_id": 3
}
```

Only allowed for `not_required` requests. It updates the real total/receipt
without reopening finance approval. Bank selection is optional (same rules as
§4.3); plain text is snapshotted only.

---

## 5. Frontend notes

> **Parent invoice cancelling:** while the parent invoice has a pending
> cancellation request (or is cancelled), all supply-order and finance
> payment-request mutations are blocked with `422` (`errors.invoice`). Only the
> explicit supply-order `cancel` action is allowed.

### Buying checklist

- Add a **finance approval part** inside the `buying` checklist.
- Use `PATCH .../payment-requirement` from that part.
- Show `finance_status` and `finance_status_label`.
- If `requires_finance_approval = false`, the finance part should show
  "auto-approved / no finance gate" and the request still appears in finance
  payment requests.
- `buying` completes automatically in the no-gate path. In the gated path it
  completes only after the first payment order is **paid** and **supplier-approved**.
- Show the order's `payment_orders` in the supplier view. Each order exposes
  `status`, `paid_at`, `supplier_approved_at`, `is_supplier_approved`,
  `is_rejected`, `rejection_reason_id`, `rejection_reason_title`,
  `rejection_notes`, `rejected_at`, `rejected_by` (`{ id, name }`).
- Supplier action (cash and credit): `POST .../payment-orders/{paymentOrder}/approve`
  when `status = paid` and not rejected. There is no separate invoice-level
  approval.
- Supplier rejection: `POST .../payment-orders/{paymentOrder}/reject` when
  `status = paid` and not already approved. A rejected order is dead: hide
  pay/approve actions, show the rejection reason, and prompt finance to create a
  new payment order. Do not reuse or edit the rejected row.

### Payment request listing

Use the finance-supply-order payment-request endpoints, not the old
`/supply-orders/{order}/requests/{request}/approve|reject` routes.

- Include **all** payment requests, including `not_required` auto-approved ones.
- Show `system_amount`, `document_amount`, `requested_amount`, status, supplier,
  supply order, and payment-order totals.
- Pending request actions: reject or add payment orders. There is no approve
  button; adding the first payment order approves the request.
- Show the reject action only when `can_reject = true` (pending request, no
  active payment order). Rejecting kills the uploaded receipt/amounts:
  - cash → `buying` returns to `awaiting_payment_request`; supplier creates a
    new payment request.
  - credit → `invoice_upload` returns to `awaiting_invoice_upload`; supplier
    uploads the invoice again.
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
| POST | `/admin/finance/supply-order-payment-requests/{request}/reject` | finance rejects the uploaded receipt/amounts; supplier uploads again |
| GET | `/admin/finance/supply-order-payment-orders` | treasury payment-order queue |
| GET | `/admin/finance/supply-order-payment-orders/{paymentOrder}` | payment-order detail |
| POST | `/admin/finance/supply-order-payment-orders/{paymentOrder}/pay` | mark payment order paid (`finance.supply-order-payment-orders.pay`) |
| POST | `/admin/supply-orders/{order}/payment-orders/{paymentOrder}/approve` | supplier approves a paid order (cash and credit) |
| POST | `/admin/supply-orders/{order}/payment-orders/{paymentOrder}/reject` | supplier rejects a paid order; finance must create a new one |

`GET /admin/finance/supply-order-payment-orders` filters:

`status`, `supply_order_id`, `supply_order_request_id`, `supplier_id`,
`due_from`, `due_to`, `search`, `per_page`.

`meta.metrics`: `pending`/`pending_amount`, `paid`/`paid_amount`,
`cancelled`/`cancelled_amount`, `total`/`total_amount`.

Additional payment-request metrics:

- `payment_orders_count` / `payment_orders_amount` — issued payment orders
- `mismatch` / `mismatch_amount` — requests where the stated receipt total
  (`document_amount`) differs from the calculated total (`system_amount`)
- `rejected` / `rejected_amount` remains the request rejection metric

Mismatch is computed as `document_amount - system_amount` (positive = the
uploaded receipt states more than the calculated quote + tax). When it exists,
finance selects a **mismatch type** once, on the first payment order:

- Config: `config/supply_order.php` → `mismatch_types` (`WE`, `WS`, `BS`).
- Endpoint: `GET /admin/finance/supply-order-payment-requests/mismatch-types`
  → `{ "data": { "mismatch_types": [ { "value": "WE", "label": "کد WE" }, ... ] } }`.
- The payment-request resource returns `mismatch_types` when
  `has_mismatch = true`, and `mismatch_type` / `mismatch_type_label` once stored.
- `mismatch_type` is stored on the **payment request**
  (`supply_order_requests.mismatch_type`), not on the payment order. The listing
  shows `mismatch_type_label` next to the «مغایرت» badge.

## 7. Frontend payload/response additions

### Payment request creation

`receipt_media_id` and `document_amount` are nullable for the credit/term path.

```json
{
  "receipt_media_id": null,
  "document_amount": null,
  "requested_amount": 1000000,
  "supplier_bank_account_id": 3
}
```

`supplier_bank_account_id` (or plain-text bank fields) is optional; see §4.3.

### Payment order creation

The payload accepts an optional top-level `mismatch_type` (preferred) and the
legacy per-order `orders[].mismatch_type`:

```json
{
  "amount": 400000,
  "due_date": "1405/09/01",
  "method": "bank_transfer",
  "notes": "پرداخت اول",
  "mismatch_type": "WE"
}
```

`mismatch_type` is required only on the **first** payment-order creation when
the request has a mismatch and no type is stored yet. It is stored once on the
payment request; later payment orders omit it. It must be one of the configured
values (`WE`, `WS`, `BS`).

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
plus `supply_order` product/supplier summary when loaded. `receipt_url` /
`cheque_url` are always present (null when no file is attached), including in
`payment_orders[]` embedded in supply-order responses.

### Response envelopes

- `PATCH /admin/supply-orders/{order}/payment-requirement` → `data.supply_order`
- `POST /admin/supply-orders/{order}/payment-requests` → `data.payment_request` + `data.supply_order`
- `.../{request}/payment-orders` → `data.payment_orders` + `data.payment_request` (also derives request approval)
- `PUT .../{request}/receipt` → `data.payment_request` + `data.supply_order`
- `POST .../payment-orders/{paymentOrder}/pay` → `data.payment_order`
- `POST /admin/supply-orders/{order}/payment-orders/{paymentOrder}/approve` → `data.supply_order`
- `POST /admin/supply-orders/{order}/payment-orders/{paymentOrder}/reject` → `data.supply_order`
- `POST /admin/finance/supply-order-payment-requests/{request}/reject` → `data.payment_request` + `data.supply_order`

### Payment request resource shape

`GET /admin/finance/supply-order-payment-requests/{request}` returns:

- `supplier { id, name, legal_name, national_id, economic_code, is_profile_completed, account_holder, account_number, card_number, sheba_number }`
- `supply_order { id, product { id, name, sku }, invoice_number (invoice id), pre_invoice_code, invoice_type, invoice_type_label, net_total, tax_amount, final_amount, payment_execution, payment_execution_label, delivery_date, lead_time_normal, net_need, claimed_price, reference_invoice_number, reference_invoice_amount, invoice_media { id, url, file_name } }`
- `payments[] { id, amount, method, method_label, paid_at, reference, receipt_url, created_at }`
- `payment_orders[]` (full payment-order resource)
- `payment_orders_total`, `payment_orders_count`, `paid_amount`, `remaining_amount`
- `latest_payment_order_status` / `latest_payment_order_status_label` — the most
  recent payment order's status (e.g. `rejected` / «رد تامین»), null when none
- `mismatch_amount` (`document_amount - system_amount`, null when either is missing)
- `has_mismatch` (boolean)
- `mismatch_type` (`WE` | `WS` | `BS` | null) - stored once on the request
- `mismatch_type_label`
- `mismatch_types[] { value, label }` — only when `has_mismatch = true`
- `can_create_payment_orders` (boolean) — `pending` or `approved`
- `can_reject` (boolean) — request `pending` and no active payment order
- `rejection_reason_id`, `rejection_reason_title`, `rejection_notes`
- `invoice_media { id, url, file_name }` for the uploaded receipt
- `supply_order.invoice_frozen` / `supply_order.cancellation_pending` — parent
  invoice freeze state (use instead of `GET /admin/pre-invoices/{id}`)

Payment-order resource additions:

- `can_pay` (boolean) — `true` when the acting admin has
  `finance.supply-order-payment-orders.pay` (or is super-admin) and the order is
  `pending`
- `supplier_approved_at`, `supplier_approved_by`, `is_supplier_approved`
- `is_rejected`, `rejection_reason_id`, `rejection_reason_title`,
  `rejection_notes`, `rejected_at`, `rejected_by` (`{ id, name }`)

## 8. Supplier credit on cancellation

When a supply order is cancelled after stage 1 and it already has paid payment
orders, the paid money becomes a supplier credit. Pending payment orders are
cancelled. The credit is managed by the supply module
(`/admin/supplier-accounting`, flow 28) and can be applied to the next supply
order as a `paid` + auto-approved payment order with `method = supplier_credit`.

Stage-1/stage-2 "couldn't supply" rejection is a shortfall, not a cancellation:
it creates a pending operation decision (flow 21 §4.2) and does not create a
supplier credit.

