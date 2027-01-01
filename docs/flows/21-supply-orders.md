# 21 — Supply orders (linear lifecycle)

- Flow ID: `production.supply-orders`
- Status: canonical
- Audience: Admin frontend (Supply/Production, Design, Finance)
- Base path: `/admin/supply-orders`
- Auth: `auth:admin-api`
- Permissions: supply-role permissions `supply.officer`, `supply.printed-officer`, `supply.manager`, `supply.printed-manager` (supply orders are supply-role only; the legacy `production.supply-orders.*` permissions are removed).

## Purpose

A supply order is a **per-product** purchase order to a supplier. It moves
through a **linear** lifecycle: design → feasibility → settlement → finance →
delivery → warehouse approval → invoice upload → final settlement. Every action
checks the current stage, so the frontend cannot skip steps.

## Rules

- One supply order = one product (`component`).
- Stages are seeded on creation and advance **in order**:
  `buying → warehouse_delivery → warehouse_approval → invoice_upload →
  final_settlement`.
- `updateStage` can only change the **current** stage; skipping is rejected.
- Design is frozen into a **versioned order-level snapshot**; the supply order
  references the snapshot version it was approved against.
- A design file replacement creates a new snapshot version; the supplier must
  re-approve it.
- Finance is a gate inside `buying`; delivery is blocked until `buying` is done.
- Warehouse approval is blocked until delivery is done.
- `invoice_upload` and `final_settlement` are supply-order bookkeeping only; they
  do **not** block the invoice status. The invoice advances after warehouse
  approval (`supply_done`).
- `final_settlement` is **derived**, not manual. It completes automatically when
  the sum of payment orders approved by the supplier reaches the requested
  amount. Rejected/cancelled orders are dead and do not count. Finance can add more payment orders until then.
- Received stock for an invoice-linked order is reserved for that invoice
  (`stock_reservations`) and cannot be consumed by another order. Manual
  (invoice-less) orders are warehouse replenishment and are not reserved.
- Supply-role access:
  - `supply.manager` sees all supply orders, read-only.
  - `supply.printed-manager` sees only printed product supply orders (`component.product.product_type = printed`), read-only.
  - `supply.officer` / `supply.printed-officer` see only their own supply orders (`supplier.assigned_admin_id = current admin`) and can act on supply-side actions.
  - Supply-side actions: `index`, `show`, `store`, `update`, stages, `accept`, `payment-requirement`, `payment-requests`, receipt, `requests`, `payments`, payment-order approve/reject, `cancel`, `delivery-date`, `delay`, `decide-issue`, `delayed-receipt`, `design-approve`, `approve`.
  - Warehouse/production/operations endpoints keep existing permissions: `warehouseIncoming` (`warehouses.view|manage|manage.own`), `warehouse-approve` (`warehouses.manage|manage.own|view`); operation decisions/shifts use `operation-decisions.view` / `operation-decisions.manage`. `operation-decisions.*` and `finance.supply-order-payment-requests.*` / `finance.supply-order-payment-orders.*` can read supply orders. `GET /admin/supply-orders/{order}` also allows `warehouses.manage` / `warehouses.manage.own` / `warehouses.view` for orders with `promised_delivery_date` set and not cancelled (warehouse approval panel; `manage.own` and `view` are limited to the order's assigned warehouse).

## 1. Create

**Automatic:** when an invoice reaches `finance_approved`,
`ScheduleProductionAction` reserves each component's destination-warehouse stock
(the product's active depot warehouse, otherwise the main warehouse) and creates
one supply order per component **only for the stock shortfall**. A component
fully covered by stock gets no supply order; any created supply order uses the
same destination warehouse.

**Manual:** `POST /admin/supply-orders`

```json
{ "supplier_id": 3, "warehouse_id": 1, "items": [ { "product_id": 12, "quantity": 100 } ] }
```

- `supplier_id` required.
- `warehouse_id` optional; when omitted each item routes to its product's
  destination warehouse (active depot, otherwise main). When provided it
  overrides the destination for every item.
- `items[]` — `product_id` + `quantity` (≥ 1).

On create, the supplier's `used_capacity += quantity`.

## 2. Design snapshot (order-level, versioned)

The design parts of an invoice item are frozen into a `design_snapshots` row.
Each part has a `first_touch`: `design` or `supply`.

| Part | Source | `first_touch` |
|---|---|---|
| `needs_file` | product files (`is_cloud`) + `check_mode = mandatory` | `supply` for cloud; `design` for mandatory when any alternative is used, else `supply` |
| `custom_design` | components with `is_custom_print` (not branding) | `design` |
| `branding` | components with `is_branding` | `design` |
| `brief` | the invoice item's final brief (file + description) | `design` |

- `needs_file` contains product-file items (`is_cloud`) and mandatory items
  (`check_mode = mandatory`), excluding branding/custom-print rows.
- A product with files (`is_cloud`) uses the product's **resolved**
  `product-files` (parent variation counts). An alternative uses the alternative
  product's files.
- `first_touch = design`: design must update/approve the snapshot before supply
  can approve. On supply rejection → back to design (new version).
- `first_touch = supply`: supply reviews the existing file first. On rejection →
  `supplier_design_approved = false`, design uploads a new version, then supply
  re-approves.
- Mandatory is order-scoped: if **any** alternative is used in the order, every
  mandatory item becomes design-first; otherwise it is supply-first (like cloud).
- If the supplier rejects a file, the `needs_file` part re-opens
  (`supplier_rejected`, action `review`).
- Parts with no matching rows are **not applicable** (`status = not_applicable`,
  `applicable = false`); the frontend hides them.
- `brief` is **auto-approved** when the item has no alternative and no custom
  design (no design update needed).

Each part stores `files`, `description` (brief), `approved_at` (design team),
`supplier_approved_at`, `supplier_rejected_at`.

- The supply order carries `design_snapshot_id` → the snapshot version.
- A design file replacement creates a **new version**; the supply order points
  at the new version.

## 3. Buying (خریداری کالا)

`buying` is the multi-step checklist. It can only become `done` when:

1. **Design** — every `first_touch = design` component has a snapshot part
   approved by the design team (`approved_at`), and the supplier approved the
   design (`supplier_design_approved = true`). `first_touch = supply` components
   can be approved by supply without design approval.
2. **Feasibility** — every component has `supplier_approved = true`.
3. **Settlement/credit** — `PUT /admin/supply-orders/{order}`.
4. **Finance** — if `requires_finance_approval = true`, a payment request is
   approved and payment orders exist; if `false`, it is auto-approved.

### 3.1 Design approval

`POST /admin/supply-orders/{order}/components/{component}/design-approve`

```json
{ "approved": true, "rejection_reason_id": null, "notes": null }
```

- `first_touch = design` (branding / custom print / mandatory with an alternative
  in the order): the design team must approve the snapshot part first.
- `first_touch = supply` (cloud / mandatory without an alternative): supply may
  approve without design approval; on rejection it goes to design for a new
  version.
- `approved = true` → `supplier_design_approved = true`; snapshot part
  `supplier_approved_at`.
- `approved = false` → `supplier_design_approved = false`; snapshot part
  `supplier_rejected_at`; design must upload a new version.

### 3.2 Feasibility

`POST /admin/supply-orders/{order}/components/{component}/approve`

```json
{ "approved": true, "rejection_reason_id": null, "notes": null }
```

- Requires the supplier design step (`design-approve`) when the component
  requires design sync (branding, custom print, cloud, or mandatory).
- `approved = true` → `supplier_approved = true`.

### 3.3 Settlement & credit

`PUT /admin/supply-orders/{order}`

```json
{
  "settlement_method": "credit",
  "invoice_type": "official",
  "net_total": 69000000,
  "tax_amount": 5000000,
  "final_amount": 74000000,
  "document_amount": 74500000,
  "requested_amount": 74000000,
  "payment_execution": "check",
  "bank_account": "...",
  "check_beneficiary": "...",
  "check_national_id": "1234567890",
  "check_due_date": "1405/02/12",
  "check_description": "...",
  "invoice_media_id": 91
}
```

- `document_amount` is the total stated on the uploaded purchase invoice.
- `check_national_id` is optional and must be exactly 10 digits (national code,
  digits only); it is a separate field from supplier/customer `national_id`
  (11 digits). A mismatch returns `422 check_national_id`.
- Cash orders send it on `POST .../payment-requests` (stored on the request).
- Credit/term orders never create a payment request, so they send it here; it is
  stored on `supply_orders.document_amount`.
- The resource `document_amount` prefers the latest payment request, then falls
  back to the order column.

### 3.4 Finance

`PATCH /admin/supply-orders/{order}/payment-requirement`

```json
{ "requires_finance_approval": true }
```

- Requires feasibility done.
- `true` → `finance_status = pending_payment_request`.
- `false` → auto-approved payment request; `finance_status = approved`.

`POST /admin/supply-orders/{order}/payment-requests`

```json
{
  "receipt_media_id": 91,
  "document_amount": 1200000,
  "requested_amount": 1000000,
  "supplier_bank_account_id": 3
}
```

- Requires `requires_finance_approval = true` and feasibility done.
- **Supplier profile gate:** the supplier must have `is_profile_completed = true`,
  otherwise `422` `errors.supplier`. The automatic `not_required` request is not
  gated.
- **Bank selection:** `supplier_bank_account_id` (saved account) or plain-text
  `bank_name` / `bank_account_holder` / `bank_account_number` /
  `bank_card_number` / `bank_sheba_number` (snapshotted only). Plain-text bank
  fields are digits only: `bank_account_number` 1–16 digits, `bank_card_number`
  exactly 16 digits, `bank_sheba_number` `IR` + 24 digits. See
  `docs/flows/11-suppliers.md` §11 and `docs/validation-formats.md`.
- Creating a payment request **auto-accepts the order** if it was not accepted
  yet (`supplier_accepted_at` set, `buying` stage → `in_progress`), so the
  stage reflects the finance work instead of staying "در انتظار پذیرش".
- Finance can reject the request with
  `POST /admin/finance/supply-order-payment-requests/{request}/reject`
  (reason context `supply_order`). The rejected request is dead: its uploaded
  receipt and stated/requested amounts no longer count, and the supplier must
  upload a new receipt. For cash the `buying` stage state becomes
  `payment_request_rejected` (label «درخواست پرداخت رد شده») with
  `next_action = create_payment_request`; for credit it reopens `invoice_upload`.
  Rejection is blocked when the request already has an active payment order.

`POST /admin/supply-orders/{order}/payments`

```json
{ "amount": 2000000, "method": "bank_transfer", "reference": "..." }
```

- Requires `finance_status = approved`.

### 3.4b Finance payment requests & mismatch

- Finance lists requests at `GET /admin/finance/supply-order-payment-requests`
  (`finance.supply-order-payment-requests.view`).
- Finance can reject a pending request with
  `POST /admin/finance/supply-order-payment-requests/{request}/reject`:
  ```json
  { "rejection_reason_id": 12, "rejection_notes": "..." }
  ```
  - Only a `pending` request with **no active payment order** can be rejected.
  - The request becomes `rejected`; its receipt/document/requested amounts are
    dead and excluded from the order amounts.
  - **Cash:** `finance_status = pending_payment_request`; the `buying` stage
    state becomes `payment_request_rejected` (label «درخواست پرداخت رد شده»)
    and the supplier creates a new payment request (new receipt).
  - **Credit:** the order's `invoice_media_id` / `document_amount` /
    `requested_amount` are cleared, `invoice_upload` is reopened, and a fresh
    `not_required` request is prepared for the next upload.
- Payment orders: `POST .../{request}/payment-orders` with `orders[]`.
  Creating the first order approves the request and marks the order
  finance-approved, but **does not complete `buying`**.
- The mismatch type is stored once on the **payment request**, not per payment
  order. On the first payment-order creation, when `has_mismatch = true` and no
  type is stored yet, send `mismatch_type` (top-level, or on the first order
  row) from `config/supply_order.php` (`WE` | `WS` | `BS`). Later payment orders
  omit it. No mismatch -> omit it.
- Options: `GET /admin/finance/supply-order-payment-requests/mismatch-types`.

### 3.4b1 Amount guards

Two hard guards protect the money flow. Both are enforced in the backend and
surfaced to the frontend so the UI can disable the action before the request.

**Guard 1 — requested amount ≤ receipt amount**

`requested_amount` may never exceed `document_amount` (the receipt/invoice
amount). This applies to every write path:

- `PUT /admin/supply-orders/{order}` (cash step 1 and credit step 4)
- `POST /admin/supply-orders/{order}/payment-requests`
- `PUT /admin/supply-orders/{order}/payment-requests/{request}/receipt`
- `POST /admin/supply-orders/{order}/delayed-receipt`

Returns `422` on `requested_amount` when the requested amount is greater than
the document amount. Partial updates compare against the stored value for the
field that was not sent.

**Guard 2 — sum of payment orders ≤ request cap**

When adding payment orders to a request, the sum of all active (non-rejected,
non-cancelled) payment orders may never exceed the request cap:

| State | Cap |
|---|---|
| `document_amount` set (cash, or credit after invoice upload) | `document_amount` |
| credit before invoice upload (`document_amount` null) | `system_amount` |
| fallback | `requested_amount` |

Returns `422` on `orders` when the sum would exceed the cap. The check counts
existing active orders plus the incoming rows, so multiple batches cannot
overshoot.

**Guard 3 — payment order eligibility**

Finance cannot create payment orders when:

- the supply order is **cancelled** (`status = cancelled`), or
- the supply order is a **same-supplier complementary order** (`isFree()`:
  `parent_supply_order_id` set and zero document/requested amount).

Both return `422` on `payment_request`. The same check is exposed as
`can_create_payment_orders = false` on `SupplyOrderRequestResource`, so the
frontend hides the create action.

### 3.4c Cash: pay + supplier approval

Cash orders require the **first active payment order** to be paid and approved
by the supplier before `buying` can complete. Rejected/cancelled orders are dead
and are skipped when choosing the first active order.

`POST /admin/finance/supply-order-payment-orders/{paymentOrder}/pay`

Permission: `finance.supply-order-payment-orders.pay` (`manage` alone returns
`403`).

```json
{ "payment_date": "1404/01/01", "method": "bank_transfer", "reference": "..." }
```

- Marks the payment order `paid`.

`POST /admin/supply-orders/{order}/payment-orders/{paymentOrder}/approve`

- The supplier approves the paid payment order.
- Sets `supplier_approved_at` / `supplier_approved_by` and completes `buying`.
- Rejected with `422` when the order is not `paid` yet.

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
- **The rejected payment order is dead:** it is excluded from the active totals,
  the request cap, `buying`, and final settlement. It cannot be paid or approved
  again. Finance must create a **new payment order** on the same request.
- `buying` goes back to `awaiting_payment_order` (label «در انتظار دستور پرداخت»)
  / `next_action: create_payment_order` when the request is already `approved`
  and no active payment order remains. A still-`pending` request stays
  `awaiting_finance_approval`.
- The payment request keeps `status = approved`; its
  `latest_payment_order_status` / `latest_payment_order_status_label` reflect the
  most recent payment order (`rejected` / «رد تامین»).

### 3.4d Credit: invoice upload updates the payment request

Credit orders auto-create a `not_required` payment request with fallback
`system_amount` when the order is set up. There is **no** separate invoice-level
supplier approval. When the invoice is uploaded in stage 4, the same request is
updated with the real `document_amount` / `requested_amount` and moved to
`pending`, so finance can create payment orders against it. Supplier approval is
per payment order (same as cash).

### 3.5 Publish

`POST /admin/supply-orders/{order}/stages/buying`

```json
{ "status": "done" }
```

- Only allowed when design, feasibility, and finance are complete.
- For cash (`requires_finance_approval = true`), the first payment order must be
  `paid` and supplier-approved.
- For credit (`requires_finance_approval = false`), finance is auto-approved and
  `buying` completes immediately.

## 4. Warehouse delivery (تحویل به انبار)

The `warehouse_delivery` stage starts after `buying = done`. The system sets
`expected_date = ordered_at + supplier lead time` (the must-deliver date); a daily
command (`supply-orders:flag-overdue`) sets `is_overdue = true` when
`today > expected_date`.

The supplier only **announces the date it will deliver on** — a promise so the
warehouse can be ready. It is not the actual delivery.

### 4.1 Announce the promised delivery date

`POST /admin/supply-orders/{order}/delivery-date`

```json
{
  "promised_delivery_date": "1405/08/10",
  "deliverer_name": "علی",
  "delivery_description": "..."
}
```

- Requires `buying = done`.
- `promised_delivery_date` must be between **today** and `expected_date`.
- `deliverer_name` is required; `delivery_description` is optional.
- Stores the promise date, deliverer name, and description on the order
  (updatable; no delivery rows).
- Moves `warehouse_delivery` to `in_progress`.
- Does **not** release capacity or stock.

### 4.2 Couldn't supply

`POST /admin/supply-orders/{order}/stages/{buying|warehouse_delivery}/reject`

```json
{
  "rejection_reason_id": 12,
  "notes": "..."
}
```

- Only `buying` and `warehouse_delivery` can be rejected this way, and only
  while that stage is the **current** stage.
- `rejection_reason_id` - context `supply_order`.
- Releases the supplier capacity; stage → `rejected`.
- Logged in `supply_order_rejections` with the stage's previous status.
- Uses the **same pattern as the warehouse missing/scrap flow**:
  - the full ordered quantity is recorded as a `missing` scrap
    (`location = warehouse_delivery`),
  - `warehouse_status = rejected`, `accepted_quantity = 0`,
    `missing_quantity = ordered_quantity`, `is_delayed = true`,
  - a **pending operation decision** is created (`delay_cause = supply`,
    `delayed_quantity = ordered_quantity`),
  - production units are released and the invoice delay badge is synced,
  - `warehouse_approval` is marked `done` with the discrepancy badge.
- The order is **not** cancelled. The operations team completes the pending
  decision via `POST /admin/supply-orders/{order}/operation-decision`
  (same / new supplier), which creates the complementary supply order.
- The generic `POST .../stages/{stage}` endpoint cannot set `rejected`; use this
  endpoint.

### 4.3 Delay

`POST /admin/supply-orders/{order}/delay`

```json
{ "reason_id": 12, "description": "...", "announced_date": "1405/08/20" }
```

- `reason_id` must be a `rejection_reasons` row with context `supply_order`.
- Stores `announced_date` + `system_date` (the expected date at the time).
- Releases the supplier capacity; stage stays `in_progress`.
- `announced_date` becomes the new `expected_date`; `promised_delivery_date` is
  cleared; `is_overdue` reset to false.

The payload carries `expected_date`, `promised_delivery_date`, `deliverer_name`,
`delivery_description`, `is_overdue`, `delays[]`.

## 5. Warehouse receipt & approval (تایید انبار)

Requires `buying = done` and a `promised_delivery_date`. The warehouse records the
actual receipt here — **stock enters at approval, not at the promise date**.
Until the promised date is set, the `warehouse_approval` stage state is
`awaiting_delivery_date` with `can_act = false` (the action belongs to
`warehouse_delivery`).

`POST /admin/supply-orders/{order}/warehouse-approve`

```json
{
  "status": "accepted_with_issues",
  "delivered_quantity": 100,
  "accepted_quantity": 90,
  "missing_quantity": 10,
  "damaged_quantity": 0,
  "rejection_reason_id": null,
  "notes": "..."
}
```

- `delivered_quantity` — the quantity actually received (defaults to the ordered
  quantity; forced to `0` for `rejected`).
- `status` — `accepted` | `accepted_with_issues` | `rejected`.
- `accepted` → the full delivered quantity is receipted; stage done.
- `accepted_with_issues` → only `accepted_quantity` is receipted;
  `missing_quantity` / `damaged_quantity` are recorded as `scraps`
  (`missing` / `scrap`); `decide_after = now + warehouse_buffer_days`.
  `accepted_quantity + missing_quantity + damaged_quantity` must equal the
  ordered quantity.
- `rejected` → nothing receipted; `accepted_quantity = 0`,
  `missing_quantity = ordered_quantity`; the order is **not** marked `delivered`
  and `invoice.supply_done` stays false; `is_delayed = true`; the rejection
  reason is logged in `supply_order_rejections`; `decide_after` set.
- Completes `warehouse_delivery` and advances `warehouse_approval`.
- Releases the supplier capacity for the received quantity (for `rejected`, the
  full ordered quantity).
- **`warehouse_approval` is always marked `done`** when the warehouse records the
  receipt, even for `accepted_with_issues` / `rejected`. The discrepancy is not a
  stuck stage: the order carries `has_discrepancy = true` and the
  `warehouse_approval` stage state includes `badge = "مغایرت"` so the frontend can
  show the badge. The operation decision (5.1b) is still required to resolve the
  delayed quantity.

Stock effect for `accepted` / `accepted_with_issues`:

- `warehouse_stock.on_hand += accepted_quantity`
- `stock_movements` row: `type = receipt`, `reference_type = SupplyOrder`,
  `reference_id = order.id`, `quantity = accepted_quantity`.
- If the order belongs to an invoice, the received quantity is **reserved for
  that invoice**: `warehouse_stock.reserved += accepted_quantity` and its
  `stock_reservations` row becomes `reserved`. It is not available to other
  orders.
- Manual orders (no `invoice_id`) are warehouse replenishment: stock is receipted
  but **not** reserved.

Payload: `warehouse_status`, `accepted_quantity`, `missing_quantity`,
`damaged_quantity`, `decide_after`, `scraps[]`.

### 5.1 Decide the issue (after the buffer)

`decide_after` is informational (not hard-enforced). Once
`warehouse_status !== "accepted"`, the admin decides:

`POST /admin/supply-orders/{order}/decide-issue`

```json
{ "action": "split", "supplier_id": 3, "expected_date": "1405/09/01" }
```

- `split` (partial): the original keeps the accepted part and completes
  `warehouse_approval`; `missing + damaged` becomes a **new supply order**
  (new component + order, `status = ordered`, `expected_date` from the payload).
- `resource` (fully rejected): assigns a different supplier + new
  `expected_date`, resets delivery/approval data, and re-opens
  `warehouse_delivery` + `warehouse_approval` as `pending`.
- The rejected/missing part releases the supplier capacity.

### 5.1b Operation decision (canonical delay path)

`POST /admin/supply-orders/{order}/operation-decision`

The operation decision is the canonical path for a delayed supply order. It
records the supply decision (same / new systematic supplier) and the production
shift for the delayed part. Stock coverage depends on the supplier decision:

- **same supplier**: unreserved warehouse stock is ignored; the whole delayed
  quantity becomes a complementary supply order.
- **new supplier**: unreserved warehouse stock is consumed first; only the
  uncovered quantity becomes a complementary supply order.

The complementary order is linked to the parent (`parent_supply_order_id`) and
labelled `complementary`. It is free (zero amounts) when the supplier is **same**;
when the supplier is **new**, it behaves like a normal order. The source order is
flagged `is_delayed = true` and the invoice badge is recomputed. See
`26-operation-decisions.md` for the payload and rules.

For a **same-supplier** complementary order the `buying` stage is **auto-approved**
(`done`) on creation: the supplier completes the delayed order at no cost, so there
is nothing to buy. The order also skips finance (`requires_finance_approval = false`,
`is_free = true`).

If the supplier later rejects that same-supplier complementary order
("couldn't supply"):

- the parent order's `requested_amount` / `document_amount` are reduced by the
  **system value** of the undelivered quantity
  (`system_amount / ordered_quantity × undelivered_quantity`);
- a supplier credit is created for the **paid value** of the undelivered
  quantity (`paid_amount / ordered_quantity × undelivered_quantity`);
- if nothing was paid, only the parent payable is reduced (no credit).

When a **cash-mode** delayed order's shortfall is re-sourced to a **different
supplier** (operation decision `new`), the parent's effective invoice/requested
amounts are reduced by the shortfall's system value. If the parent was already
paid more than the effective invoice amount (the delivered value), the
overpayment becomes an open supplier credit (`paid money − effective invoice`),
so the supplier accounting shows the supplier owes us. The credit is created
once per parent order (`source_supply_order_id = parent id`).

### 5.1c Supply order labels

Every supply order carries a `label` for filtering:

| Label | Meaning |
|---|---|
| `normal` | Regular order created by the normal flow. |
| `delayed` | The original order the admin marked as delayed. |
| `complementary` | Created by an operation decision to complete a delayed order. |

`label` and `label_label` are exposed in `SupplyOrderResource`. Filter with
`GET /admin/supply-orders?label=normal|delayed|complementary`.

`SupplyOrderResource` also exposes `invoice_frozen` and `cancellation_pending`
(derived from the parent invoice) so the frontend does not need to call
`GET /admin/pre-invoices/{id}` for the freeze flag. `operation-decisions.*` and
`finance.supply-order-payment-requests.*` / `finance.supply-order-payment-orders.*`
can view supply orders (read-only).

### 5.1c2 Cancellation flag

When the parent invoice is cancelled, open supply orders are handled by stage:

- stage 1 (`buying`) is not done → automatically cancelled;
- stage 1 is done, before warehouse receipt → `can_be_cancelled = true` and
  `cancellation_requested_at` is set;
- after warehouse receipt → cannot be cancelled.

While the cancellation is pending finance approval (or after the invoice is
cancelled), the supply order is **frozen**: every mutation (stage updates,
buying checklist, delivery date, delay, warehouse approval, payment orders, etc.)
returns `422` with `errors.invoice`. Only the explicit
`POST /admin/supply-orders/{order}/cancel` action is allowed.

Admin cancels a flagged order after supplier confirmation:

`POST /admin/supply-orders/{order}/cancel`

Payload (optional):

```json
{ "cancellation_notes": "دلیل لغو" }
```

- `cancellation_notes` is optional; when sent it must be a non-empty string
  (whitespace-only returns `422` on `cancellation_notes`). Stored on the supply
  order and returned as `cancellation_notes` in `SupplyOrderResource`.
- Requires `can_be_cancelled = true`.
- Rejects with `422` after warehouse receipt.
- Releases remaining supplier capacity and stock reservations.
- Sets `status = cancelled` and `can_be_cancelled = false`.
- Cancels `pending` payment orders and turns the paid money into a supplier
  credit (flow 28 §6).

See [`27-invoice-cancellation.md`](27-invoice-cancellation.md).

### 5.1d Cash-mode delayed receipt

`POST /admin/supply-orders/{order}/delayed-receipt`

Guarded to **delayed** orders only (not complementary, not normal) and only for
`settlement_method = cash`. Upload a new receipt and replace the total amount:

```json
{
  "receipt_media_id": 12,
  "document_amount": 850000,
  "requested_amount": 850000
}
```

For **credit** mode the backend adjusts the payment request amount
systematically; no extra route is needed.

`decide-issue` remains available for the split / re-source paths.

### 5.2 Flow summary

```
buying done
   │
   ▼
warehouse_delivery (expected_date = ordered_at + lead time)
   ├─ delivery-date ───────────► promised_delivery_date set, stage in_progress
   ├─ delay ───────────────────► expected_date updated, promise cleared
   └─ reject (couldn't supply) ► stage rejected, capacity released
   │
   ▼
warehouse-approve (requires promised_delivery_date)
   ├─ accepted ────────────────► receipt stock (+ reserve for invoice), stage done
   ├─ accepted_with_issues ────► receipt accepted qty (+ reserve), scraps, decide_after
   └─ rejected ────────────────► no stock, decide_after
   │
   ▼ (if issues)
decide-issue
   ├─ split ───────────────────► original done + new supply order for shortage
   └─ resource ────────────────► re-source the same order
```

## 5.2 Warehouse incoming queue

`GET /admin/warehouse/supply-orders`

Permission: `warehouses.view` / `warehouses.manage` / `warehouses.manage.own`.
`warehouses.manage` sees all warehouses; `warehouses.manage.own` and
`warehouses.view` see only assigned warehouses (`warehouse_admin`).

Dedicated warehouse queue for supply orders whose **warehouse delivery date is
set** (`promised_delivery_date != null`). Cancelled orders are excluded.

Query:

| Param | Notes |
|---|---|
| `warehouse_status` | `all` \| `incoming` \| `accepted` \| `accepted_with_issues` \| `rejected` (default `all`) |
| `warehouse_id` | Filter by warehouse |
| `supplier_id` | Filter by supplier |
| `search` | Supplier name / product name / invoice `pre_invoice_code` |
| `per_page` | Default `15`, max `100` |

State mapping:

| `warehouse_status` | Meaning |
|---|---|
| `incoming` | `warehouse_status = null` (delivery date set, warehouse has not approved yet) |
| `accepted` | `warehouse_status = accepted` (approved) |
| `accepted_with_issues` | `warehouse_status = accepted_with_issues` (approved with issue) |
| `rejected` | `warehouse_status = rejected` |

Response: paginated `SupplyOrderResource` + `meta.metrics`:

```json
{
  "data": [ "...SupplyOrderResource..." ],
  "meta": {
    "current_page": 1,
    "last_page": 1,
    "per_page": 15,
    "total": 4,
    "from": 1,
    "to": 4,
    "warehouse_status": "all",
    "metrics": {
      "all": 4,
      "incoming": 1,
      "accepted": 1,
      "accepted_with_issues": 1,
      "rejected": 1
    }
  }
}
```

- The metrics are computed on the base queue (delivery date set, not cancelled)
  with `warehouse_id` / `supplier_id` / `search` applied, but **without** the
  `warehouse_status` filter, so the cards always show the overall counts.
- The list applies the selected `warehouse_status`.

## 6. Invoice upload (بارگذاری فاکتور)

The invoice-upload section collects: invoice file (`invoice_media_id`), total
invoice amount (`document_amount`), requested amount (`requested_amount`), and
invoice type (`invoice_type`).

- **Cash:** save the fields, then create the payment request with
  `document_amount` + `requested_amount`. The `invoice_upload` stage is
  auto-passed (cash never uploads a purchase invoice).
- **Credit/term:** save the same fields with `PUT /admin/supply-orders/{order}`.
  Uploading the invoice **auto-completes** the `invoice_upload` stage and starts
  `final_settlement` immediately.

### Credit flow order (strict)

1. **Upload the invoice** - `PUT /admin/supply-orders/{order}` with
   `invoice_media_id` (+ `document_amount`, `requested_amount`). Until this is
   done the summary is `awaiting_invoice_upload` and the stage state is
   `awaiting_invoice_upload` / `next_action: upload_invoice`. The upload also
   updates the auto-created `not_required` payment request and moves it to
   `pending`.
2. **Invoice upload is done automatically** - there is **no**
   `complete_invoice_upload` action and no manual stage completion. The stored
   `invoice_upload` row is marked `done` in the same request.
3. **Final settlement** - starts immediately. Finance creates the payment
   order(s); creating the first payment order is the finance approval. The
   supplier approves each paid payment order from the payment table (see
   section 7).

There is no invoice-level supplier approval. Supplier approval is per payment
order, exactly like cash orders. The only difference between cash and credit is
where the upload happens: cash at stage 1, credit at stage 4.

`POST /admin/supply-orders/{order}/stages/invoice_upload` is no longer part of
the flow. The stage is derived from `invoice_media_id`; calling the generic
stage endpoint after the upload returns `422` because the stage is already
`done` (it is not the current stage anymore).

- Requires `warehouse_approval = done` before the credit upload is meaningful.
- Requires `invoice_media_id` to be set.

## 7. Final settlement (تسویه نهایی)

Final settlement is **derived from payment orders** — there is no manual
completion endpoint. The stage is marked `done` automatically when:

1. the sum of payment orders **approved by the supplier**
   (`supplier_approved_at` set, status not `rejected` / `cancelled`) reaches the
   requested amount (`latestRequest.requested_amount`, falling back to
   `document_amount`).

Rejected and cancelled payment orders are dead and never count. A pending or
paid-but-not-approved order does not block final settlement once the approved
total already reaches the requested amount. Finance can keep adding payment
orders to the latest request until the approved total reaches the requested
amount. The sync runs after payment orders are created, paid, rejected, or
supplier-approved.

`POST /admin/supply-orders/{order}/stages/final_settlement` is rejected with
`422`; the stage cannot be completed by hand.

Final settlement is a **status-only stage**: every state has
`next_action = null` and `can_act = false`. Finance creates/pays payment orders
from the finance/payment screens, and the supplier approves paid orders in the
payment table. The stage only reflects the derived result.

## Guards

| Action | Requires |
|---|---|
| `delivery-date` | `buying = done`; date ∈ `[today, expected_date]` |
| `delay` | `buying = done` (stage stays `in_progress`) |
| `warehouse-approve` | `buying = done` + `promised_delivery_date` set |
| `cancel` | `can_be_cancelled = true` and warehouse has not received items |
| `decide-issue` | `warehouse_status != accepted` + missing/damaged > 0 (`split`) |
| `invoice_upload` done | derived: cash auto-passes; credit is done as soon as `invoice_media_id` is set (requires `warehouse_approval = done`) |
| `final_settlement` done | derived: sum of supplier-approved payment orders (rejected/cancelled excluded) ≥ requested amount |
| `updateStage` | only the current stage; no skipping |
| `design-approve` | snapshot part approved by design |
| `approve` (feasibility) | supplier design approved (if needed) |
| `payment-requirement` | feasibility done |
| `payment-requests` | finance gate + feasibility done |
| `payment-requests/{request}/reject` | request `pending` + no active payment order |
| `payments` | `finance_status = approved` |

## Statuses

| Entity | Values |
|---|---|
| Supply order | `draft`, `ordered`, `delivered`, `cancelled` |
| Stage | `pending`, `in_progress`, `done`, `rejected` |
| Payment order | `pending` (در انتظار پرداخت), `paid` (پرداخت شده), `rejected` (رد تامین), `cancelled` (لغو شده) |
| Finance | `pending_requirement`, `pending_payment_request`, `pending_finance`, `approved`, `rejected` (`pending_payment_orders` is legacy) |
| Warehouse | `accepted`, `accepted_with_issues`, `rejected` |
| Warehouse delivery outcome | promised (stage `in_progress`), received (stage `done`), couldn't supply (stage `rejected`) |
| Design snapshot | `draft`, `approved`, `rejected` |
| Design part | `not_applicable`, `not_started`, `design_approved`, `awaiting_supplier`, `supplier_approved`, `supplier_rejected` |

### Listing status

`status` is only the order lifecycle (`ordered` | `delivered` | `cancelled`).
The listing/show payload also carries a derived workflow status:

- `overall_status` / `overall_status_label` — **exactly the current stage's
  `state` / `state_label`**. The list and the detail use the same source, so
  they cannot drift. Values are the per-stage states listed under
  “Stage state & next action” below (e.g. `awaiting_finance_requirement`,
  `awaiting_payment_request`, `awaiting_delivery_date`,
  `awaiting_warehouse_receipt`, `awaiting_invoice_upload`,
  `awaiting_payment_order`, `completed`).
- `current_stage` / `current_stage_label` — the stage key and label the order is
  currently on (`null` when all stages are done).
- `current_stage_state` / `current_stage_state_label` — the same values as
  `overall_status` / `overall_status_label`, provided explicitly for the list.
- `current_stage_badge` — the stage badge when present (e.g. `مغایرت`).
- Use `overall_status` for the list badge; keep `status` for the order lifecycle.
- **Credit invoice upload:** when `invoice_media_id` is null the summary is
  `awaiting_invoice_upload`; after upload the stage is `done` and the summary is
  the final-settlement state (usually `awaiting_payment_order`). There is no
  `ready_to_complete_invoice_upload` state anymore. There is no invoice-level
  supplier approval - supplier approval is per payment order (same as cash).

### Listing endpoint

`GET /admin/supply-orders` returns paginated `SupplyOrderResource` rows ordered
`id desc`, plus pagination meta and `meta.metrics`.

Query params:

| Param | Notes |
|---|---|
| `status` | Order lifecycle: `draft` \| `ordered` \| `delivered` \| `cancelled` |
| `supplier_id` | Filter by supplier |
| `warehouse_id` | Filter by warehouse |
| `invoice_id` | Filter by parent invoice |
| `label` | `normal` \| `delayed` \| `complementary` |
| `search` | Supplier name/legal name, product name, warehouse name, or numeric order id |
| `stage` | Stage key (`buying`, `warehouse_delivery`, `warehouse_approval`, `invoice_upload`, `final_settlement`) |
| `stage_status` | Stage status; with `stage` it filters that stage row, without `stage` it matches any stage row with that status |
| `warehouse_status` | `accepted` \| `accepted_with_issues` \| `rejected` |
| `finance_status` | Finance status value |
| `request_status` | Latest payment request status (`pending`, `approved`, `rejected`, `not_required`) |
| `payment_order_status` | Any payment order status (`pending`, `paid`, `rejected`, `cancelled`) |
| `awaiting_warehouse_approval` | Boolean; `promised_delivery_date` set and `warehouse_status` null |
| `overall_status` | Comma-separated derived statuses (e.g. `pending,cancelled`); matches the row's `overall_status` |
| `per_page` | Default `15` |

`meta.metrics` (computed on the actor's scoped orders, independent of list
filters):

| Key | Meaning |
|---|---|
| `new` | Buying stage `pending` |
| `in_progress` | Buying stage `in_progress` |
| `awaiting_supplier` | Buying stage `done` and final settlement not `done` |
| `awaiting_warehouse_approval` | `promised_delivery_date` set and `warehouse_status` null |
| `completed` | Final settlement stage `done` |
| `all` | All scoped orders |
| `pending` | Derived `overall_status = pending` |
| `awaiting_design` | Derived `awaiting_design` + `awaiting_supplier_design` |
| `awaiting_warehouse_receipt` | Derived `awaiting_warehouse_receipt` |
| `cancelled` | Derived `cancelled` |

The `overall_status` filter and the derived metric counts are evaluated in SQL
by `App\Support\SupplyOrderOverallStatus` (same rules as
`SupplyOrderStageState` / `SupplyOrderWorkflow`), so no full order set is loaded
into memory. `ProductionWarehouseTest::test_supply_order_overall_status_filter_and_metrics_match_derived_status`
guards parity between the SQL filter and the resource's derived status.

### Stage state & next action

Each row in `stages[]` now carries the derived state and the single allowed
next action:

```json
{
  "key": "buying",
  "status": "in_progress",
  "state": "awaiting_payment",
  "state_label": "در انتظار پرداخت",
  "next_action": "pay_payment_order",
  "next_action_label": "پرداخت دستور پرداخت",
  "can_act": true,
  "blocked_reason": null
}
```

- `state` is the specific sub-state; `status` stays the raw stage status.
- `stage_status_label` is the display label to render on the stage row; it
  equals `state_label` (the detailed sub-state), so the frontend can use one
  field instead of choosing between `status_label` and `state_label`.
- `next_action` is `null` when the stage is done or blocked.
- `blocked_reason` explains why the stage cannot advance.
- `can_act` is the frontend gate: render the stage button only when `true`.
  It is `false` for `awaiting_payment`, `awaiting_supplier_approval`
  (buying), `awaiting_warehouse_receipt` (warehouse_delivery), and every
  `final_settlement` state. The matching API endpoints still work; the flag only
  disables the UI button.
- Cash `buying` states: `pending`, `awaiting_design`,
  `awaiting_supplier_design`, `awaiting_feasibility`,
  `awaiting_finance_requirement`, `awaiting_payment_request`,
  `awaiting_finance_approval`, `awaiting_payment_order`, `awaiting_payment`,
  `awaiting_supplier_approval`, `ready_to_complete`, `done`, `rejected`.
- `warehouse_delivery` states: `awaiting_delivery_date`,
  `awaiting_warehouse_receipt`, `done`, `rejected`.
- `warehouse_approval` states: `awaiting_warehouse_receipt`,
  `ready_to_complete`, `done`, `rejected`. A `done` state may carry
  `badge = "مغایرت"` when the receipt had issues; `overall_status` is still the
  current stage state, and `current_stage_badge` carries the badge.
- Credit `invoice_upload` states: `awaiting_invoice_upload`, `done`, `rejected`.
  The stage is derived from `invoice_media_id`; there is no
  `ready_to_complete` / `complete_invoice_upload` state.
- Cash `invoice_upload` auto-passes: the stored stage row is marked `done`
  (no invoice upload needed), so `status`, `state`, and `stage_status_label`
  all agree. `final_settlement` is the next stage. The row is synced when the
  order is created/updated with `settlement_method = cash` and when the
  warehouse approval completes.
- Credit `invoice_upload` auto-completes on upload: `PUT /admin/supply-orders/{order}`
  with `invoice_media_id` marks the stage `done` and final settlement starts in
  the same request.
- `final_settlement` states: `awaiting_payment_order` (no active orders, or the
  supplier-approved total is below requested), `awaiting_payment` (an active
  order is unpaid), `awaiting_supplier_approval` (a paid order is not yet
  supplier-approved), `done`, `rejected`. **No final-settlement state has a
  stage action** (`next_action = null`, `can_act = false`). Finance creates/pays
  payment orders and the supplier approves paid orders in the payment table; the
  stage only reflects the derived state. The stored row is synced to `done` when
  the **sum of supplier-approved orders reaches the requested amount**.

### Amount fields

The supply-order resource exposes the money totals the frontend needs to show
"how much is still owed to the supplier". A supply order may have several
payment requests, so the totals are aggregated across all of them.

| Field | Meaning |
|---|---|
| `system_amount` | System-calculated amount (supplier quotes + tax). |
| `document_amount` | Amount on the uploaded invoice/receipt. |
| `requested_amount` | Amount the supplier asked for. |
| `paid_amount` | Sum of finance payments (`payments` ledger). |
| `paid_order_amount` | Sum of **paid** payment orders. |
| `total_payable_amount` | **Sum of payment-request amounts − sum of paid payment orders.** The request amount is `requested_amount`, falling back to `document_amount` / `system_amount`. Rejected requests are excluded. |
| `unpaid_amount` | Sum of **pending** payment orders (created but not paid yet). |

Use `total_payable_amount` for the remaining amount that must be paid to the
supplier based on the payment requests. `unpaid_amount` is only the part that
already has a pending payment order; it can be `0` while
`total_payable_amount` is still positive when finance has not issued orders for
the rest. `paid_order_amount` is what has already been paid through payment
orders. These are computed from the order's `requests` and `payment_orders`
relations, which span every request on the order.

## Errors

| HTTP | When |
|---|---|
| 401 | Missing/invalid admin token |
| 403 | Missing supply role permission |
| 404 | Supply order/component/request not found |
| 422 | Stage skipped, previous stage not done, design not approved, feasibility not approved, finance not approved, payment order not paid/supplier-approved (cash), delivery before buying, warehouse approval before delivery, invoice upload before warehouse approval, requested amount > document amount, sum of payment orders > request cap |

## Seed data

`ProductionWarehouseTest` covers the linear lifecycle, design snapshots, and
finance gates.

## Current code gaps

None.

## Confirmed decisions

1. The lifecycle is linear; `updateStage` only advances the current stage.
2. Design is snapshotted at the **order level** (versioned); the supply order
   references the snapshot version.
3. A design file replacement creates a new snapshot version and requires
   supplier re-approval.
4. Delivery requires `buying = done`; warehouse approval requires delivery done.
5. Finance is a gate inside `buying`; payments require finance approval.
6. The requested amount may never exceed the receipt/document amount, on every
   write path (cash step 1 and credit step 4). The frontend must gate the input
   with the same rule.
7. The sum of active payment orders on a request may never exceed the request
   cap: cash → requested amount; credit → system amount before the invoice
   upload, requested amount after it.
8. The supply-order resource exposes `total_payable_amount` = **sum of
   payment-request amounts − sum of paid payment orders**, and `unpaid_amount`
   = pending payment orders. The frontend can show `total_payable_amount` as
   the remaining amount owed to the supplier even when no pending payment order
   has been created yet.
9. Supply-role access: managers are read-only; assigned officers act on their own supply orders; printed managers see only printed products.

## Frontend brief (invoice upload / final settlement)

1. Do not render a **«تکمیل بارگذاری فاکتور»** button. Uploading the invoice
   (`PUT /admin/supply-orders/{order}` with `invoice_media_id`) is the only
   action; the stage becomes `done` in the same response.
2. Use `stages[3].state` (`invoice_upload`) directly:
   - `awaiting_invoice_upload` → show the upload form (`next_action =
     upload_invoice`, `can_act = true`);
   - `done` → hide the upload action and show final settlement.
3. After the upload, `overall_status` is the current final-settlement state
   (usually `awaiting_payment_order`), matching `stages[4].state`. Remove
   `ready_to_complete_invoice_upload` and the old coarse
   `awaiting_final_settlement` badge from frontend enums/labels.
4. Final settlement is a **derived status only**. Do not render stage buttons
   for `final_settlement`; every state has `next_action = null` and
   `can_act = false`. Finance creates/pays payment orders and the supplier
   approves paid orders from the payment table (see `supply-order-finance.md`).
5. Finance approval for credit is still required: after the invoice upload the
   payment request moves to `pending`; creating the first payment order is the
   finance approval. Do not add a separate approve button on the stage.
6. Supplier approval is per payment order (`POST
   /admin/supply-orders/{order}/payment-orders/{paymentOrder}/approve`) and only
   when the order is `paid`. There is no invoice-level supplier approval.
7. Supplier rejection is per payment order (`POST
   /admin/supply-orders/{order}/payment-orders/{paymentOrder}/reject`) and only
   when the order is `paid` and not already approved. A rejected order is dead:
   hide approve/pay actions, show its rejection reason/notes/`rejected_at`/
   `rejected_by.name`, and prompt finance to create a **new payment order** on
   the same request. Do not reuse or edit the rejected row. The payment order
   status label is «رد تامین»; the payment request keeps `approved` and exposes
   `latest_payment_order_status` / `latest_payment_order_status_label`.
8. Finance can reject the uploaded receipt/amounts with
   `POST /admin/finance/supply-order-payment-requests/{request}/reject` when
   `can_reject = true` (request `pending`, no active payment order). The request
   becomes `rejected`; hide its payment-order actions. Cash returns to
   `awaiting_payment_request` / `create_payment_request`; credit returns to
   `awaiting_invoice_upload` / `upload_invoice`. The supplier must upload a new
   receipt.
