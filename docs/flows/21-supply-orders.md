# 21 — Supply orders (linear lifecycle)

- Flow ID: `production.supply-orders`
- Status: canonical
- Audience: Admin frontend (Supply/Production, Design, Finance)
- Base path: `/admin/supply-orders`
- Auth: `auth:admin-api`
- Permissions: `production.supply-orders.view`, `production.supply-orders.manage`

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
  every active payment order is paid and supplier-approved and the paid total
  reaches the requested amount. Finance can add more payment orders until then.
- Received stock for an invoice-linked order is reserved for that invoice
  (`stock_reservations`) and cannot be consumed by another order. Manual
  (invoice-less) orders are warehouse replenishment and are not reserved.

## 1. Create

**Automatic:** when an invoice reaches `finance_approved`,
`ScheduleProductionAction` reserves the main-warehouse stock and creates one
supply order per component **only for the stock shortfall**. A component fully
covered by stock gets no supply order.

**Manual:** `POST /admin/supply-orders`

```json
{ "supplier_id": 3, "warehouse_id": 1, "items": [ { "product_id": 12, "quantity": 100 } ] }
```

- `supplier_id` required.
- `warehouse_id` optional; defaults to the main warehouse.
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
  "check_national_id": "...",
  "check_due_date": "1405/02/12",
  "check_description": "...",
  "invoice_media_id": 91
}
```

- `document_amount` is the total stated on the uploaded purchase invoice.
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
{ "receipt_media_id": 91, "document_amount": 1200000, "requested_amount": 1000000 }
```

- Requires `requires_finance_approval = true` and feasibility done.
- Creating a payment request **auto-accepts the order** if it was not accepted
  yet (`supplier_accepted_at` set, `buying` stage → `in_progress`), so the
  stage reflects the finance work instead of staying "در انتظار پذیرش".
- There is **no reject action** for payment requests. Finance either creates the
  first payment order (which approves the request) or leaves it pending.

`POST /admin/supply-orders/{order}/payments`

```json
{ "amount": 2000000, "method": "bank_transfer", "reference": "..." }
```

- Requires `finance_status = approved`.

### 3.4b Finance payment requests & mismatch

- Finance lists requests at `GET /admin/finance/supply-order-payment-requests`.
- There is **no reject action** for payment requests.
- Payment orders: `POST .../{request}/payment-orders` with `orders[]`.
  Creating the first order approves the request and marks the order
  finance-approved, but **does not complete `buying`**.
- When the request has a mismatch (`has_mismatch = true`), every payment order
  must include `mismatch_type` from `config/supply_order.php`
  (`WE` | `WS` | `BS`). No mismatch  omit it.
- Options: `GET /admin/finance/supply-order-payment-requests/mismatch-types`.

### 3.4c Cash: pay + supplier approval

Cash orders require the **first payment order** to be paid and approved by the
supplier before `buying` can complete.

`POST /admin/finance/supply-order-payment-orders/{paymentOrder}/pay`

```json
{ "payment_date": "1404/01/01", "method": "bank_transfer", "reference": "..." }
```

- Marks the payment order `paid`.

`POST /admin/supply-orders/{order}/payment-orders/{paymentOrder}/approve`

- The supplier approves the paid payment order.
- Sets `supplier_approved_at` / `supplier_approved_by` and completes `buying`.
- Rejected with `422` when the order is not `paid` yet.

### 3.4d Credit: invoice approval

Credit orders do not create payment orders. After the supplier uploads the
purchase invoice, the supplier approves it; approval only proceeds the
`invoice_upload` stage (buying/delivery may already be done).

`POST /admin/supply-orders/{order}/invoice/approve`

- Sets `supplier_invoice_approved_at` / `supplier_invoice_approved_by`.
- Required for `invoice_upload` to become `done` when
  `settlement_method = credit`.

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

`POST /admin/supply-orders/{order}/stages/warehouse_delivery/reject`

```json
{ "rejection_reason_id": 12, "notes": "..." }
```

- `rejection_reason_id` — context `supply_order`.
- Releases the supplier capacity; stage → `rejected`.
- Logged in `supply_order_rejections` with the stage's previous status.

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
  quantity).
- `status` — `accepted` | `accepted_with_issues` | `rejected`.
- `accepted` → the full delivered quantity is receipted; stage done.
- `accepted_with_issues` → only `accepted_quantity` is receipted;
  `missing_quantity` / `damaged_quantity` are recorded as `scraps`
  (`missing` / `scrap`); `decide_after = now + warehouse_buffer_days`.
- `rejected` → nothing receipted; the full delivered quantity is recorded as missing;
  `decide_after` set.
- Completes `warehouse_delivery` and advances `warehouse_approval`.
- Releases the supplier capacity for the received quantity.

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
shift for the delayed part. Stock coverage runs first: unreserved warehouse stock
is reserved, and only the uncovered quantity creates a delayed supply order
linked to the parent (`parent_supply_order_id`). The source order is flagged
`is_delayed = true` and the invoice badge is recomputed. See
`26-operation-decisions.md` for the payload and rules.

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

## 6. Invoice upload (بارگذاری فاکتور)

The invoice-upload section collects: invoice file (`invoice_media_id`), total
invoice amount (`document_amount`), requested amount (`requested_amount`), and
invoice type (`invoice_type`).

- **Cash:** save the fields, then create the payment request with
  `document_amount` + `requested_amount`.
- **Credit/term:** save the same fields with `PUT /admin/supply-orders/{order}`
  (no payment request is created).

`POST /admin/supply-orders/{order}/stages/invoice_upload`

```json
{ "status": "done" }
```

- Requires `warehouse_approval = done`.
- Requires `invoice_media_id` to be set.

## 7. Final settlement (تسویه نهایی)

Final settlement is **derived from payment orders** — there is no manual
completion endpoint. The stage is marked `done` automatically when:

1. every active (non-cancelled) payment order of the latest request is `paid`,
2. every active payment order has `supplier_approved_at` set, and
3. the sum of active payment-order amounts is `>=` the requested amount
   (`latestRequest.requested_amount`, falling back to `document_amount`).

Finance can keep adding payment orders to the latest request until the total
reaches the requested amount. The sync runs after payment orders are created,
paid, or supplier-approved.

`POST /admin/supply-orders/{order}/stages/final_settlement` is rejected with
`422`; the stage cannot be completed by hand.

## Guards

| Action | Requires |
|---|---|
| `delivery-date` | `buying = done`; date ∈ `[today, expected_date]` |
| `delay` | `buying = done` (stage stays `in_progress`) |
| `warehouse-approve` | `buying = done` + `promised_delivery_date` set |
| `decide-issue` | `warehouse_status != accepted` + missing/damaged > 0 (`split`) |
| `invoice_upload` done | `warehouse_approval = done` + `invoice_media_id`; cash auto-passes |
| `final_settlement` done | derived: all active payment orders paid + supplier-approved + paid total ≥ requested |
| `updateStage` | only the current stage; no skipping |
| `design-approve` | snapshot part approved by design |
| `approve` (feasibility) | supplier design approved (if needed) |
| `payment-requirement` | feasibility done |
| `payment-requests` | finance gate + feasibility done |
| `payments` | `finance_status = approved` |

## Statuses

| Entity | Values |
|---|---|
| Supply order | `draft`, `ordered`, `delivered`, `cancelled` |
| Stage | `pending`, `in_progress`, `done`, `rejected` |
| Finance | `pending_requirement`, `pending_payment_request`, `pending_finance`, `approved`, `rejected` (`pending_payment_orders` is legacy) |
| Warehouse | `accepted`, `accepted_with_issues`, `rejected` |
| Warehouse delivery outcome | promised (stage `in_progress`), received (stage `done`), couldn't supply (stage `rejected`) |
| Design snapshot | `draft`, `approved`, `rejected` |
| Design part | `not_applicable`, `not_started`, `design_approved`, `awaiting_supplier`, `supplier_approved`, `supplier_rejected` |

### Listing status

`status` is only the order lifecycle (`ordered` | `delivered` | `cancelled`).
The listing/show payload also carries a derived workflow status:

- `overall_status` / `overall_status_label` — the current stage + sub-state:
  `awaiting_finance`, `buying`, `finance_rejected`, `buying_rejected`,
  `awaiting_delivery_date`, `awaiting_warehouse_delivery`, `delivery_rejected`,
  `awaiting_warehouse_approval`, `warehouse_decision`, `warehouse_rejected`,
  `awaiting_invoice_upload`, `awaiting_supplier_invoice_approval`,
  `awaiting_final_settlement`, `final_settlement_rejected`, `completed`,
  `cancelled`.
- Use `overall_status` for the list badge; keep `status` for the order lifecycle.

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
  (buying), and `awaiting_warehouse_receipt` (warehouse_delivery). The
  matching API endpoints still work; the flag only disables the UI button.
- Cash `buying` states: `pending`, `awaiting_design`,
  `awaiting_supplier_design`, `awaiting_feasibility`,
  `awaiting_finance_requirement`, `awaiting_payment_request`,
  `awaiting_finance_approval`, `awaiting_payment`,
  `awaiting_supplier_approval`, `ready_to_complete`, `done`, `rejected`.
- Credit `invoice_upload` states: `awaiting_invoice_upload`,
  `awaiting_supplier_approval`, `ready_to_complete`, `done`, `rejected`.
- Cash `invoice_upload` auto-passes: the stored stage row is marked `done`
  (no invoice upload needed), so `status`, `state`, and `stage_status_label`
  all agree. `final_settlement` is the next stage. The row is synced when the
  order is created/updated with `settlement_method = cash` and when the
  warehouse approval completes.
- `final_settlement` states: `awaiting_payment_order` (no active orders, or
  paid total below requested — `next_action: add_payment_order`),
  `awaiting_payment` (an active order is unpaid — `next_action:
  pay_payment_order`), `awaiting_supplier_approval` (a paid order is not yet
  supplier-approved — `next_action: approve_payment`), `done`, `rejected`.
  The stored row is synced to `done` when the derived condition is met.

## Errors

| HTTP | When |
|---|---|
| 401 | Missing/invalid admin token |
| 403 | Missing `production.supply-orders.*` |
| 404 | Supply order/component/request not found |
| 422 | Stage skipped, previous stage not done, design not approved, feasibility not approved, finance not approved, payment order not paid/supplier-approved (cash), invoice not supplier-approved (credit), delivery before buying, warehouse approval before delivery, invoice upload before warehouse approval |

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
