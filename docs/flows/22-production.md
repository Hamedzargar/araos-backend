# 22 — Production

- Flow ID: `production.batches`
- Status: draft
- Audience: Admin frontend (Production, Warehouse)
- Base path: `/admin`
- Auth: `auth:admin-api`
- Permissions: `production.batches.view`, `production.batches.manage`,
  `production.operations.view`, `production.operations.manage`,
  `production.monitoring.view`, `production.finalized-batches.view`,
  `production.finalized-batches.manage`, `production.deliveries.view`,
  `production.deliveries.manage`, `production.slots.view`,
  `production.slots.manage`, `warehouses.view`, `warehouses.manage`,
  `warehouses.manage.own`, `warehouses.stock.adjust`

## Permissions split

- **Batches screen** (`/dashboard/production/batches`): batch read endpoints
  (`GET /admin/production-batches`, `GET /admin/production-batches/{batch}`,
  `GET .../barcodes`) use `production.batches.view` (or `.manage`).
- **Operations screen** (`/dashboard/production/operations`): operations read
  endpoints (monitoring, stop reasons, active stop, config) accept
  `production.operations.view` (or the existing `production.monitoring.view` /
  `production.slots.view`). Operations actions use
  `production.operations.manage`.
- `production.batches.manage` no longer grants operations actions.

## Purpose

Production turns an invoice's bundle lines into assembled, QC-passed packages.
It starts when the invoice reaches `finance_approved`, runs in parallel with
supply/design, and ends when every batch is completed and handed to delivery.

## Rules

- One **batch** = a quantity of one invoice item scheduled into one slot.
- One **unit** = one package; barcode `{batch_id}-{seq}`.
- Capacity is measured in **employee-minutes**.
- Auto (customer) batches consume ≤ **70%** of a slot; manual (admin) batches may
  use the whole slot.
- Production is committed at `finance_approved`; the invoice advances to
  `production` when `supply_done` (warehouse approval) is true. `design_done`
  does not block the invoice status.
- A batch must be explicitly **started** after line assignment. Only started
  batches appear in monitoring.
- QC scan does **not** auto-complete a batch; completion is explicit.
- Scrap/missing records store the detection **location**:
  `warehouse_delivery`, `warehouse_receipt`, or `production_line`.
- Stock is reserved **per invoice** (`stock_reservations`). Stock received from a
  supply order is reserved for that invoice and cannot be consumed by another
  order. A batch can only be approved once its items are reserved for the invoice.

## 1. Trigger & scheduling

When an invoice reaches `finance_approved`, `ScheduleProductionAction` runs:

1. Each bundle must have `assemble_time`; otherwise `422`.
2. Supplier capacity is checked for the required materials.
3. Main-warehouse stock is reserved for the invoice (a `stock_reservations` row).
4. One **supply order per component** is created **only for the shortfall**:
   - `ordered_quantity = required − reserved`
   - a component fully covered by stock gets **no** supply order; its stock is
     reserved for the invoice.
   - a supply order for the shortfall gets a `pending` reservation that becomes
     `reserved` when the warehouse receives it.
5. Assembly is scheduled into open future slots.

### Capacity math

```
total_capacity    = shift_minutes × headcount
critical_capacity = round(total_capacity × 0.30)
auto_ceiling      = total_capacity − critical_capacity   // ≤ 70%
manual_ceiling    = total_capacity
operation_available = total_capacity − auto_consumed − manual_consumed
batch capacity    = assemble_time × batch_quantity
```

- Auto (sale) batches fill up to `auto_ceiling`.
- Operation (delayed) batches may use the **whole** `critical_capacity` safety
  reserve: `operation_available = total_capacity − auto_consumed −
  manual_consumed`.
- At a warehouse shortfall the blocked production units are released from the
  original auto batches **LIFO (last filled first)**. The operation decision only
  reserves the delayed batch on the chosen shift.

Scheduling fills open slots in date/shift order:

```
free = auto_ceiling − auto_consumed
batch_quantity = intdiv(min(free, remaining_minutes), assemble_time)
```

If capacity runs out → `422`.

Each scheduled batch gets:

- `production_batch_items` (product + required quantity)
- one `production_unit` per package (`queued`)

### Production slots

`GET /admin/production-slots?status&from&to&per_page`
`POST /admin/production-slots` · `PUT /admin/production-slots/{slot}`

- Admin opens each shift manually with `date`, `shift`, `headcount`, `status`.
- `date` must be today or later; past slots cannot be edited.
- Capacity is computed server-side (never sent).
- Only `open` slots are used by scheduling.

## 2. Batch lifecycle

```
waiting_for_warehouse_receipt
  → approve-items
  → waiting_for_production_line
  → assign line
  → waiting_for_start
  → start
  → started
  → complete (all units QC-passed)
  → completed
  → send-to-delivery
```

### 2.1 Warehouse receipt (BOM check)

`POST /admin/production-batches/{batch}/approve-items`

```json
{
  "items": [
    { "product_id": 12, "accepted_quantity": 90, "missing_quantity": 10, "damaged_quantity": 0, "reason": "..." }
  ]
}
```

- Requires the batch to be `waiting_for_warehouse_receipt`.
- Requires the order's **design brief to be approved**. If the invoice item has a
  `design_final_briefs` row with `approved_at = null`, returns `422`
  `errors.brief` (`بریف اجرایی هنوز تایید نشده است.`); this runs before the stock
  checks. Orders without a brief row are not blocked.
- Every batch item must be fully covered by stock **reserved for this invoice**
  (stock already in the warehouse or received from a supply order), else `422`.
- `accepted_quantity + missing_quantity + damaged_quantity` must equal the
  batch item's `required_quantity`.
- Accepted quantities are issued from the reservation
  (`on_hand`/`reserved` decrease, `stock_movements.type = issue`).
- Missing/damaged quantities become `scraps` with
  `location = warehouse_receipt`.
- A `production_scrap_request` is created; affected units are marked `scrap`.
- The batch moves to `waiting_for_production_line`.
- The delayed batch is split immediately at the control: the replacement batch
  is created and linked to the scrap request (`replacement_batch_id`).

### 2.2 Assign production line

`POST /admin/production-batches/{batch}/line`

```json
{ "production_line": 1 }
```

- Sets `production_line` and moves the batch to `waiting_for_start`.
- Barcode PDF is available from this point.

### 2.3 Start

`POST /admin/production-batches/{batch}/start`

- Requires `waiting_for_start`.
- Sets `started` + `started_at`.
- Only started batches appear in monitoring.

### 2.4 Assembly & QC

Units: `queued → assembled → qc_passed`.

- `POST /admin/production-units/{unit}/status` — manual unit update.
- `POST /admin/production-batches/{batch}/qc-scan` — scan a package barcode.

```json
{ "barcode": "4-0001" }
```

- Only allowed when the batch is `started`.
- Only `assembled` units can be scanned.
- Re-scanning a `qc_passed` unit is idempotent (`already_scanned = true`).
- QC scan does **not** complete the batch.

### 2.5 Complete

`POST /admin/production-batches/{batch}/complete`

```json
{ "notes": "..." }
```

- Requires the batch to be `started` and every unit `qc_passed`.
- Blocked when `paused`, `stopped`, `cancelled`, or `needs_reschedule`.
- Sets `completed`, `completed_at`, `completed_by`, `completion_notes`.

### 2.6 Send to delivery

`POST /admin/production-batches/{batch}/send-to-delivery`

- Completed batches only; idempotent.
- Sets `delivered_to_delivery_at` / `delivered_to_delivery_by`.
- Also syncs the invoice stage: when every batch is completed the invoice moves
  to `ready_for_delivery`.
- Permission: `production.finalized-batches.manage` only.

### 2.7 Split

`POST /admin/production-batches/{batch}/split`

```json
{ "done_quantity": 30, "production_slot_id": 12 }
```

- The original keeps the done units and becomes `completed`.
- The remainder becomes a new **manual** batch (`waiting_for_production_line`).
- Capacity is released from the original slot and consumed by the new slot.

## 3. Scrap / shortage

`POST /admin/production-batches/{batch}/scrap` (single) or `.../scraps` (bulk):

```json
{
  "notes": "درخواست ضایعات شیفت",
  "items": [
    { "product_id": 12, "quantity": 2, "type": "scrap", "reason": "شکستگی" },
    { "product_id": 15, "quantity": 300, "type": "missing", "reason": "کمبود" }
  ]
}
```

- Creates a `production_scrap_request` (`pending`).
- Marks the affected queued units as `scrap`.
- Each item starts `pending` with `location = production_line`.
- Warehouse receipt scraps use `location = warehouse_receipt`.

The delayed batch is already split at the control. Warehouse resolves the supply
side with `POST /admin/production-scrap-requests/{request}/resolve`:

1. Issue stock **reserved for the invoice** (`stock_movements.type = issue`).
2. If the reservation is short, create a supply order for the shortage (with a
   `pending` reservation that becomes `reserved` on receipt).
3. When every item is issued, mark the request `completed`.
4. Otherwise, set `awaiting_supply`.

Warehouse approval of a linked supply order automatically re-runs `resolve`.

The operation decision for the delayed batch is recorded separately at
`POST /admin/production-batches/{batch}/operation-decision`. See
`26-operation-decisions.md`.

Missing/scrap quantities in the operation decision are **product-scoped**, not
bundle-scoped. A bundle with several components sharing the same product produces
one supply order per product. Stock coverage depends on the supplier decision:
same supplier ignores unreserved stock; new supplier consumes it first.

Request statuses: `pending`, `awaiting_supply`, `completed`, `cancelled`.
Item statuses: `pending`, `issued`, `supply_pending`.

## 4. Total production stop / resume

### 4.1 Total production stop

`POST /admin/production/stop`

```json
{ "reason_id": 41, "notes": "...", "referred_to": 5 }
```

- Creates a `production_stops` row (`scope = all`, `active`).
- Pauses every active batch (`waiting_for_production_line`,
  `waiting_for_start`, `started`).
- Stores each batch's previous status in `production_stop_batches`.
- Notifies production managers.

### 4.2 Resume

`POST /admin/production-stops/{stop}/resume`

- Restores each paused batch to its previous status when its slot is still active.
- If the slot ended, moves the batch to the next open slot with enough capacity.
- If no slot has capacity → `waiting_for_production_line` + `needs_reschedule`.
- Marks the stop `resumed`.

## 5. Batch list & detail

`GET /admin/production-batches?status&warehouse_receipt_ready&source&production_slot_id&production_line&invoice_item_id&sort&per_page`

- `sort` — `newest` (default) | `oldest`.
- `per_page` — default 15.
- `warehouse_receipt_ready` — `1` only batches whose items are fully covered by
  stock (reserved remaining + issued), `0` only batches not yet covered.

`GET /admin/production-batches/stats`

Permission: `production.batches.view` or `production.batches.manage`.

```json
{
  "data": {
    "waiting_for_warehouse_receipt": 3,
    "waiting_for_production_line": 2,
    "waiting_for_start": 1,
    "started": 4,
    "completed": 5,
    "cancelled": 0,
    "total": 15,
    "waiting_for_stock": 2,
    "warehouse_ready": 1
  }
}
```

- Every `ProductionBatchStatus` value is present (0 when none) plus `total`.
- `waiting_for_stock` / `warehouse_ready` split the
  `waiting_for_warehouse_receipt` batches by stock coverage.

`GET /admin/production-batches/{batch}` returns the batch with `slot`, `items`,
`units`, `scraps`, `brief`, `customer`, `qc`, and stop/delivery fields.

Key batch fields:

- `production_number` = batch id.
- `bundle`, `customer`, `invoice_number`, `delivery_date`.
- `brief` — frozen design brief (`description`, `image`, `gallery`, `notes`, `files`, `approved`).
- `quantity` / `total_quantity`, `capacity_minutes`.
- `source` (`auto` | `manual`), `is_extra`, `is_delayed`.
- `status`, `production_line`.
- `warehouse_receipt_ready` — `true` when every batch item is fully covered by
  stock reserved for the invoice plus `issued_quantity` (the same check
  `approve-items` enforces).
- `items[]` — product (incl. `featured_image`), `required_quantity`,
  `reserved_quantity`, `shortage_quantity`, `is_ready`, `issued_quantity`,
  per-product quantity.
- `units[]` — barcode, status, assembled/QC timestamps and actors.
- `qc` — `target`, `scanned`, `remaining`, `progress_percent`, `is_complete`.
- `delivery_status` (`pending` | `delivered`), `needs_reschedule`.
- `started_at` / `completed_at` — absolute Jalali datetime (`1405/08/23 10:15`).
- `elapsed_seconds` — production window minus overlapping stop durations. For a
  running batch the window ends at `now()`; for a stopped batch at `stopped_at`;
  for a completed batch at `completed_at`. It is `0` only before `started_at`.
- stop fields: `stopped_at`, `stop_reason(_id/_title)`, `stop_notes`, `stopped_by`, `referred_to`.

## 6. Monitoring & reports

| Method | Path | Permission | Purpose |
|---|---|---|---|
| GET | `/admin/production/config` | `production.slots.view` / `production.monitoring.view` / `production.operations.view` | shift windows + capacity rates |
| GET | `/admin/production/monitoring` | `production.monitoring.view` / `production.operations.view` | live shift dashboard |
| GET | `/admin/production/finalized-batches` | `production.finalized-batches.view` / `.manage` | completed batches report |
| GET | `/admin/production-batches/{batch}/barcodes` | `production.batches.view` / `.manage` | A4 barcode cards PDF |
| GET | `/admin/production/stop-reasons` | `production.monitoring.view` / `production.operations.view` | stop reasons |
| GET | `/admin/production/stops/active` | `production.monitoring.view` / `production.operations.view` | active stop |
| POST | `/admin/production/stop` | `production.operations.manage` | total production stop |
| POST | `/admin/production-stops/{stop}/resume` | `production.operations.manage` | resume production |

Monitoring is **view only** (`production.monitoring.view` or
`production.operations.view`); stop/resume actions use
`production.operations.manage`.

### Monitoring

`GET /admin/production/monitoring?date&shift&production_line&slot_id`

Returns `shift`, `summary`, `selected_line`, `lines[]`, `current_order`,
`active_stop`, `events[]`, `started_slots[]`. Only batches with `started_at`
are included.

- Default: the current slot based on the current Tehran time.
- `date` / `shift`: select a specific slot.
- `slot_id`: select a specific slot directly (used by the shift switcher).
- `started_slots[]`: slots that currently have started batches
  (`id`, `date`, `shift`, `shift_label`, `batches_count`, `is_current`).

When the selected slot does not exist it returns `200` with `shift = null`,
`summary = null`, `current_order = null`, empty `lines`, and `started_slots[]`.

### Finalized batches

`GET /admin/production/finalized-batches?date&shift&production_line&delivery_status&invoice_id&per_page`

Returns completed batches with `target_quantity`, `healthy_quantity`,
`assembled_quantity`, `scrap_records_count`, `scrapped_quantity`, `stop_count`,
`actual_seconds`, `elapsed_seconds`, `delivery_status`, and actor/time fields.

## 7. Invoice stage sync

`SyncInvoiceStageAction` advances the invoice:

- `supply → production` when `supply_done` (warehouse approval) is true.
  `design_done` does not block it.
- The supply order's `invoice_upload` and `final_settlement` stages do not
  block the invoice status.
- `production → ready_for_delivery` when every batch of the invoice is
  `completed`.
- `ready_for_delivery → completed` via the status endpoint.

## Guards

| Action | Requires |
|---|---|
| `approve-items` | batch in `waiting_for_warehouse_receipt`; design brief approved; every item reserved for the invoice |
| `line` | batch in `waiting_for_production_line` (not enforced yet) |
| `start` | batch in `waiting_for_start` |
| `qc-scan` | batch `started`; unit `assembled` (or already `qc_passed`) |
| `complete` | batch `started`; all units `qc_passed` |
| `send-to-delivery` | batch `completed` |
| `split` | `done_quantity ≤ batch.quantity` |
| `scrap` | product belongs to the batch BOM; `1 ≤ quantity ≤ required_quantity` |
| `resolve` | main warehouse exists; supplier exists when stock is short |

## Statuses

| Entity | Values |
|---|---|
| Batch | `waiting_for_warehouse_receipt`, `waiting_for_production_line`, `waiting_for_start`, `started`, `paused`, `completed`, `stopped`, `cancelled` |
| Unit | `queued`, `assembled`, `qc_passed`, `scrap`, `stopped` |
| Slot | `open`, `locked`, `closed` |
| Scrap request | `pending`, `awaiting_supply`, `completed`, `cancelled` |
| Scrap item | `pending`, `issued`, `supply_pending` |
| Scrap location | `warehouse_delivery`, `warehouse_receipt`, `production_line` |
| Production stop | `active`, `resumed` |

## Errors

| HTTP | When |
|---|---|
| 401 | Missing/invalid admin token |
| 403 | Missing `production.*` permission |
| 404 | Batch/unit/scrap request not found |
| 409 | Barcode cards requested before `waiting_for_start` |
| 422 | No capacity, missing `assemble_time`, supplier capacity shortfall, invalid barcode, unit not assembled, incomplete QC, invalid scrap quantity, batch not started, batch not completable |

## Current code gaps

- `line` does not enforce `waiting_for_production_line`.
- `split` sets the original batch `completed` without `completed_by`/notes.

## Confirmed decisions

1. Production is committed at `finance_approved`.
2. Auto batches consume ≤ 70%; manual batches may use the full slot.
3. One supply order per component; shortfall quantity only. Fully stock-covered
   components get no supply order.
4. Stock is reserved per invoice (`stock_reservations`). Received supply orders
   are reserved for that invoice and cannot be consumed by another order.
4. A batch must be explicitly started after line assignment.
5. Only started batches appear in monitoring.
6. QC scan is idempotent and does not auto-complete.
7. Completion is explicit, requires `started`, and requires all units QC-passed.
8. Warehouse receipt and production line both create scrap requests. The
   delayed batch is split immediately at the control; the replacement batch is
   created and linked to the scrap request.
9. Scrap/missing records store the detection location.
10. Only the batch barcode PDF is kept; no barcode report/management.
11. Batch-level stop is removed; only total production stop remains.
