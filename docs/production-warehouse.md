# Production & Warehouse

Reference spec for the production scheduling + warehouse/stock module.

## 1. Concept

- **Warehouses** hold **products (variations)** — never bundles.
- **Depot warehouses** (`is_depot = true`) are product-specific storage. A
  product can be assigned to one depot (`products.warehouse_id`); its stock is
  received into and consumed from that depot (when the depot is active),
  otherwise the main warehouse. Production reservations, pre-invoice stock
  checks, and supply orders all route by the product's destination warehouse.
- **Production** lives inside the **main** warehouse: materials delivered to the main
  warehouse are available to production.
- **Supply orders** (minimal) bring products from a supplier into a warehouse.
- **Production** turns products into bundles, scheduled into **slots** (date + shift).
- An order commits production when the invoice reaches **`finance_approved`**.

## 2. Capacity model

- `assemble_time` (bundle, minutes) = employee-minutes one employee spends per bundle.
- Slot capacity = `shift_duration × headcount` (employee-minutes).
- **Auto** (system) batches consume ≤ **70%** of a slot (`auto_ceiling`); **manual**
  (admin) batches may use the **whole slot** (`manual_ceiling = total_capacity`).

## 3. Supplier capacity (`product_supplier`)

| Column | Notes |
|---|---|
| `max_capacity` | total, synced from the top lead-time tier on save |
| `used_capacity` | default 0; held by open supply orders |
| `available_capacity` | derived = `max_capacity − used_capacity` |

- **Tier save guard:** `new max_capacity ≥ used_capacity`, else reject.
- **Order guard:** `required (order_qty × BOM_qty) ≤ available_capacity`, else reject.
  The old "double the largest tier" behaviour is **removed**.
- **Supply order:** `used_capacity += qty` on create; `used_capacity −= qty` on warehouse receipt.

## 4. Warehouses & stock

### `warehouses`
`id`, `name`, `is_main` (exactly one true), `is_depot` (default false),
`is_active`, timestamps. Main and depot cannot both be true
(`422 warehouse_type_conflict`).

### `products.warehouse_id`
Nullable FK to `warehouses` (`nullOnDelete`); only depot warehouses are valid.
`null` means the main warehouse. Variations inherit the root's value.

### `warehouse_stock`
`id`, `warehouse_id`, `product_id`, `on_hand`, `reserved`, timestamps ·
unique(`warehouse_id`, `product_id`) · `available = on_hand − reserved`.

### `stock_reservations`
`id`, `warehouse_id`, `product_id`, `invoice_id` (nullable), `invoice_item_component_id`
(nullable), `supply_order_id` (nullable), `quantity`, `issued_quantity`, `status`
(`pending`|`reserved`|`issued`|`released`), timestamps. One row per reservation;
received supply orders are reserved for their invoice so another order cannot consume
them. `warehouse_stock.reserved` is the aggregate.

### `stock_movements`
`id`, `warehouse_id`, `product_id`, `type` (`receipt`|`issue`|`adjustment`|`transfer`),
`quantity`, `reference_type`, `reference_id`, `notes`, `created_by`, `created_at`.

## 5. Supply orders (minimal)

### `supply_orders`
`id`, `supplier_id` (nullable — blank until re-sourced), `warehouse_id`
(destination warehouse: the product's active depot, otherwise main),
`invoice_id` (nullable), `invoice_item_component_id`, `status`
(`draft`|`ordered`|`delivered`|`cancelled`), `ordered_at`, `delivered_at`,
`supplier_accepted_at`, `expected_date`, `is_overdue`, `warehouse_status`,
`accepted_quantity`, `missing_quantity`, `damaged_quantity`, `decide_after`,
`created_by`, timestamps.

### `invoice_item_components` (the line table)
See `design-operation.md` §2. One row **per effective product**; it doubles as the
supply order line (`supply_order_id`, `ordered_quantity`, `delivered_quantity`) and
the design workspace row.

One supply order **per product**. On warehouse approval → `receipt` movement →
that order's warehouse `on_hand +=` (§16.11).

## 6. Production

### `production_slots`
`id`, `date` (date), `shift` (enum 1|2|3), `headcount`, `status` (`open`|`locked`|`closed`),
`total_capacity` (computed on create), `critical_capacity` (computed on create = 30%),
`consumed_capacity` (default 0), timestamps · unique(`date`, `shift`).

Fixed shift hours come from **config**. Admin **manually opens** each shift and sets
`headcount`. No generator.

### `production_batches` (slot → batch → unit)
`id`, `production_slot_id`, `invoice_item_id`, `quantity`,
`capacity_minutes` (snapshot `assemble_time × quantity`), `source` (`auto`|`manual`),
`status` (`queued`|`in_progress`|`completed`|`stopped`|`cancelled`),
`production_line` (enum 1..6, nullable), timestamps.

### `production_batch_items`
`id`, `production_batch_id`, `product_id`, `required_quantity`, `issued_quantity`, timestamps.

### `production_units`
`id`, `production_batch_id`, `assemble_barcode` (unique, `{batch_id}-{seq}`),
`status` (`queued`|`assembled`|`qc_passed`|`scrap`|`stopped`), `assembled_at`,
`scrap_reason`, timestamps.

### `scraps` (polymorphic)
`id`, `source_type`/`source_id` (`production_batch` | `supply_order`), `product_id`,
`unit_id` (nullable), `quantity`, `type` (`missing`|`scrap`), `reason`, `created_by`,
`created_at` — see §16.12.

## 7. Flow

1. **Order placed (`finance_approved`):**
   - explode each `invoice_item`'s BOM **selection-aware** → products;
   - **supplier capacity check** per product (`required ≤ available`) else reject;
   - **material:** reserve each product's destination-warehouse stock (active
     depot if assigned, otherwise main); shortfall → **one supply order per
     product (component)** for that destination warehouse;
   - **production:** sort items by **lead time ascending**; simulate capacity (auto ≤70%);
     create batches + units (barcodes).
2. **Supply order delivered → warehouse approval** → destination warehouse stock → materials
   available to production (§16.11).
3. **Production:** units `queued → assembled → qc_passed`. Missing/scrap reported →
   `scraps` → re-request (warehouse → supplier) + manual re-assign.
4. **Stop:** release the batch's capacity; the remainder becomes a **new manual batch**.
   Split: original = done portion, new batch = remainder.
5. **Cancel/reject:** release production capacity + stock reservations.

### Auto-computed affected units
On a missing/scrap report of `q` of product P: `affected_units = ceil(q / per_unit_bom_qty)`.
The system suggests the remainder; the admin confirms the split.

## 8. Preview (`earliest_date`)

Three timings combine: **supply → process/buffer → production**.

Per item:
- supplier capacity check → `exceeds_capacity` + `capacity_shortfalls`;
- `material_ready_date = today + supply_lead_time` (**0 if the product's destination warehouse covers it**);
  it is **`null` when `exceeds_capacity`** (the supplier can't cover the item, so
  there is no meaningful material-ready date);
- production starts at `material_ready_date + buffer_days` (the process/buffer gap,
  **always applied**, even when the destination warehouse covers the materials) and consumes
  `assemble_time × quantity` employee-minutes across open slots (auto ≤70%), spilling
  into later slots when a slot fills;
- `earliest_date = production_ready_date` (requires `assemble_time` non-null, else no date).

Order-level: consolidated = max of items; split = per item.

### Preview contract

Request `POST /admin/pre-invoices/preview`:

```json
{
  "sale_method": "online",
  "items": [ { "bundle_id": 7, "quantity": 100, "delivery_timing": "vip", "selections": { } } ]
}
```

Per item response:

```json
{
  "bundle_id": 7,
  "quantity": 100,
  "delivery_timing": "vip",
  "unit_price": 1400000,
  "line_total": 140000000,
  "required_moq": 100,
  "below_moq": false,
  "missing_pricing": false,
  "exceeds_capacity": false,
  "capacity_shortfalls": [ { "product_id": 55, "product_name": "لیوان کاغذی", "required": 300, "available": 200 } ],
  "missing_lead_time": false,
  "normal_days": 7,
  "vip_days": 3,
  "missing_process_time": false,
  "material_ready_date": "1405/08/01",
  "production_ready_date": "1405/08/05",
  "earliest_date": "1405/08/05",
  "over_horizon": false,
  "unavailable_reason": []
}
```

Totals block: `items_subtotal`, `vip_amount`, `sale_method_amount`, `tax_amount`,
`total`, `advance_amount`, `remaining_amount`, `complete`. `advance_amount` and
`remaining_amount` are always `0`; payments are added after creation.

### Frontend rules

Block checkout (and show a message) when any of these is set:

| Flag | Message |
|---|---|
| `below_moq` | quantity is below the required MOQ |
| `missing_pricing` | a product has no sale price |
| `exceeds_capacity` | supplier capacity exceeded (see `capacity_shortfalls`) |
| `missing_lead_time` | no supplier tier supports the quantity |
| `missing_process_time` | the bundle has no `assemble_time` |
| `over_horizon` + `unavailable_reason` contains "شیفت تولید" | **no production slots** (admin must open shifts) |
| `over_horizon` + `unavailable_reason` contains "ظرفیت تولید" | production capacity is full within the horizon |

`unavailable_reason` is an array of specific reasons (capacity shortfalls,
missing pricing/lead time/process time, MOQ, production slots/capacity). It is
empty when a date was produced. When `over_horizon` is true,
`production_ready_date` / `earliest_date` are `null`.

Rules:
- Block checkout when `below_moq`, `missing_pricing`, `exceeds_capacity`, or `over_horizon`.
- Within one order: items simulated in ascending lead time; consolidated = max.
- Preview is live and non-persistent.
- `delivery_date` must be ≥ `earliest_date`.

## 9. Config

`config/production.php`:
- `auto_fill_rate = 0.70`
- `critical_rate = 0.30`
- `shifts` (fixed windows per shift)
- `horizon_days` (lookahead for the preview simulation)
- `buffer_days = 1` (process/buffer gap between material readiness and production start)

## 10. Deferred (later)

Transfers between warehouses · full warehouse management · actually *sending* supply
orders to suppliers · material-delivery gating beyond destination-warehouse stock.

## 11. Routes

All under `/admin`, `auth:admin-api`, gated by `production.*` permissions.

| Method | Path | Purpose |
|---|---|---|
| GET | `/admin/production/config` | shift windows + capacity rates (see §12) |
| GET | `/admin/production/monitoring` | live shift monitoring dashboard (see §14c) |
| GET/POST | `/admin/warehouses` | list / create |
| GET | `/admin/warehouses/{warehouse}` | show |
| PUT | `/admin/warehouses/{warehouse}` | update |
| DELETE | `/admin/warehouses/{warehouse}` | delete (guards) |
| GET/POST | `/admin/warehouses/{warehouse}/users` | list / assign admins |
| DELETE | `/admin/warehouses/{warehouse}/users/{admin}` | unassign |
| GET | `/admin/warehouse-stock` | list stock (items) |
| POST | `/admin/warehouse-stock/adjust` | adjust on-hand |
| GET/POST | `/admin/supply-orders` | list / create |
| GET | `/admin/supply-orders/{supplyOrder}` | show |
| POST | `/admin/supply-orders/{supplyOrder}/delivery-date` | announce the promised delivery date (no stock; see §16.10) |
| GET/POST | `/admin/production-slots` | list / open a shift |
| PUT | `/admin/production-slots/{productionSlot}` | update headcount/status |
| GET | `/admin/production-batches` | list |
| GET | `/admin/production-batches/{productionBatch}` | show |
| POST | `/admin/production-batches/{productionBatch}/line` | assign production line |
| POST | `/admin/production-batches/{productionBatch}/start` | start the batch |
| POST | `/admin/production-batches/{productionBatch}/split` | split done vs remainder |
| POST | `/admin/production-batches/{productionBatch}/scrap` | report missing/scrap |
| POST | `/admin/production-batches/{productionBatch}/scraps` | bulk scrap → warehouse request |
| POST | `/admin/production-batches/{productionBatch}/qc-scan` | scan a package barcode for QC |
| POST | `/admin/production-batches/{productionBatch}/complete` | manual batch completion |
| POST | `/admin/production-batches/{productionBatch}/send-to-delivery` | deliver completed batch to delivery unit |
| GET | `/admin/production/stop-reasons` | active production-stop reasons |
| GET | `/admin/production/stops/active` | current production stop |
| POST | `/admin/production/stop` | total production stop |
| POST | `/admin/production-stops/{stop}/resume` | resume total production stop |
| GET | `/admin/production/finalized-batches` | finalized batches report |
| GET | `/admin/production-scrap-requests` | warehouse scrap queue |
| GET | `/admin/production-scrap-requests/{request}` | scrap request detail |
| POST | `/admin/production-scrap-requests/{request}/resolve` | issue stock / create supply orders |
| POST | `/admin/production-units/{productionUnit}/status` | update a unit |

## 12. Frontend note — `finance_approved` commits production

The invoice lifecycle is advanced with:

`POST /admin/pre-invoices/{invoice}/status` · body `{ "status": "..." }`

Allowed transitions:

```
pre_invoice → finance_approved → supply → production → ready_for_delivery → completed
              (any non-terminal → cancelled)
```

- `customer_approved` is a boolean **flag** on the invoice (set by the sales SLA
  upload), not a status.
- Reaching **`finance_approved`** runs production scheduling: capacity is reserved,
  supply orders are created, and batches + units are generated. It is reached via
  the status endpoint, or automatically when finance approves payments and the paid
  share reaches the conversion threshold while the `customer_approved` flag is set.
- Reaching **`cancelled`** releases the production capacity and the supplier capacity
  held by the invoice's supply orders.
- The frontend must treat `finance_approved` as the point that commits production.

## 13. Shift hours & rates — where the UI gets them

Shift working hours and the nominal capacity (minutes per shift) live in
`config/production.php`, so the UI must **not** hardcode them. Read them from:

`GET /admin/production/config` (permission `production.slots.view`)

```json
{
  "data": {
    "shifts": [
      { "value": 1, "label": "شیفت ۱", "start": "08:00", "end": "16:00", "minutes": 480 },
      { "value": 2, "label": "شیفت ۲", "start": "16:00", "end": "00:00", "minutes": 480 },
      { "value": 3, "label": "شیفت ۳", "start": "00:00", "end": "08:00", "minutes": 480 }
    ],
    "auto_fill_rate": 0.7,
    "critical_rate": 0.3,
    "horizon_days": 60,
    "buffer_days": 1
  }
}
```

- Use `shifts` to render the shift picker and to show the working window.
- `minutes` is the shift duration used for capacity (`total_capacity = minutes × headcount`).
- `auto_fill_rate` (auto ≤ 70%) / `critical_rate` (30% reserve) describe the
  auto ceiling; **manual** batches may use the whole slot (`manual_ceiling`).
  `horizon_days` is the preview lookahead; `buffer_days` is the process/buffer gap
  added after `material_ready_date` before production starts.

Each `production_slots` row also carries its window inline
(`shift_start`, `shift_end`, `shift_minutes`) so a slot list is self-contained.

## 14. Production slots — API contract

Base: `/admin/production-slots` · `auth:admin-api` · permission `production.slots.view`
(read) / `production.slots.manage` (write). Admin opens each shift manually.

### 14.1 List

`GET /admin/production-slots`

| Query | Notes |
|---|---|
| `status` | `open` \| `locked` \| `closed` |
| `from` / `to` | Jalali date range (`1405/08/01`) |
| `per_page` | default 30 |

Response (paginated resource collection):

```json
{
  "data": [
    {
      "id": 12,
      "date": "1405/08/01",
      "shift": 1,
      "shift_label": "شیفت ۱",
      "shift_start": "08:00",
      "shift_end": "16:00",
      "shift_minutes": 480,
      "headcount": 10,
      "status": "open",
      "status_label": "باز",
      "total_capacity": 4800,
      "critical_capacity": 1440,
      "auto_ceiling": 3360,
      "manual_ceiling": 4800,
      "consumed_capacity": 1500,
      "remaining_capacity": 3300,
      "batches_count": 2,
      "created_at": "1405/07/28 13:05"
    }
  ],
  "links": { "...": "..." },
  "meta": { "current_page": 1, "last_page": 3, "per_page": 30, "total": 60, "from": 1, "to": 30 }
}
```

### 14.2 Open a shift

`POST /admin/production-slots`

```json
{ "date": "1405/08/01", "shift": 1, "headcount": 10, "status": "open" }
```

- `date` — Jalali `Y/m/d` (required). **Must be today or later** — a past date returns a `422` on `date`.
- `shift` — `1` \| `2` \| `3` (required).
- `headcount` — integer ≥ 1 (required).
- `status` — optional, defaults to `open`.

Response `{ "data": { "slot": { ... } } }` (same shape as §14.1).

**Capacity is computed server-side** (never sent):

```
total_capacity    = shift.minutes × headcount          // 480 × 10 = 4800
critical_capacity = round(total_capacity × 0.30)       // 1440
auto_ceiling      = total_capacity − critical_capacity // 3360
consumed_capacity = 0
```

`shift.minutes` comes from `GET /admin/production/config` (§13).

### 14.3 Update a shift

`PUT /admin/production-slots/{productionSlot}`

```json
{ "headcount": 12, "status": "locked" }
```

- `headcount` — optional; when sent, `total_capacity` / `critical_capacity` are recomputed.
- `status` — optional (`open` \| `locked` \| `closed`).

**A past slot cannot be edited** — if the slot's date is before today, the request returns a `422` on `date`.

Response `{ "data": { "slot": { ... } } }`.

### 14.4 Field reference

| Field | Meaning |
|---|---|
| `total_capacity` | employee-minutes available in the shift |
| `critical_capacity` | reserved 30% safety portion |
| `auto_ceiling` | 70% auto (system) batches may consume |
| `manual_ceiling` | capacity manual (admin) batches may consume (`= total_capacity`) |
| `auto_consumed_capacity` | Σ auto batch minutes (reserved/sale) |
| `manual_consumed_capacity` | Σ manual (delayed) batch minutes |
| `auto_remaining_capacity` | `auto_ceiling − auto_consumed_capacity` (remaining sale capacity) |
| `operation_available_capacity` | `total_capacity − auto_consumed_capacity − manual_consumed_capacity` (selectable for operation decisions; alias `available_capacity`) |
| `consumed_capacity` | Σ of the slot's batches' `capacity_minutes` |
| `remaining_capacity` | `total_capacity − consumed_capacity` |
| `batches_count` | number of batches in the slot |

### 14.5 Notes

- Unique per (`date`, `shift`) — opening the same shift twice returns a validation error.
- Past dates are rejected: `POST` requires `date ≥ today`; `PUT` rejects editing a slot whose date is before today.
- `status` gates scheduling: only `open` slots are used by auto-fill and the preview.
- Capacity is employee-minutes; a batch consumes `assemble_time × quantity`.
- `consumed_capacity` is maintained by the production actions (schedule / stop / split / cancel).

## 14b. Production batches — API contract

Base `/admin/production-batches` · `auth:admin-api` · `production.batches.view` (read)
/ `production.operations.manage` (operations actions).

`GET /admin/production-batches?status&source&production_slot_id&production_line&invoice_item_id&sort&per_page`

- `sort` — `newest` (default) | `oldest`.
- `per_page` — default 15.

`GET /admin/production-batches/{productionBatch}` → `{ "data": { "batch": { ... } } }`
(loads `items`, `units`, `scraps`).

```json
{
  "id": 4, "production_number": 4,
  "production_slot_id": 12,
  "slot": { "id": 12, "date": "1405/08/01", "weekday_label": "شنبه",
            "shift": 1, "shift_label": "شیفت ۱", "shift_start": "08:00", "shift_end": "16:00" },
  "invoice_item_id": 51, "invoice_number": 88,
  "bundle": { "id": 7, "name": "پک شب یلدا", "bundle_type": "odm", "featured_image": "https://..." },
  "brief": { "description": "...", "image": "https://...", "gallery": [ ... ], "notes": "...",
             "files": [ ... ], "approved": true, "approved_at": "1405/08/02 10:00" },
  "customer": { "id": 4, "legal_name": "شرکت درجی کالا" },
  "quantity": 50, "total_quantity": 50, "capacity_minutes": 1500,
  "source": "auto", "source_label": "سیستمی",
  "is_extra": false, "is_delayed": false,
  "status": "waiting_for_warehouse_receipt", "status_label": "در انتظار دریافت اقلام از انبار",
  "production_line": null, "production_line_label": null,
  "items": [ { "id": 7, "product_id": 12, "product": { "id": 12, "name": "..." },
              "required_quantity": 100, "per_product_quantity": 2, "issued_quantity": 0 } ],
  "units": [
    { "id": 21, "production_batch_id": 4, "assemble_barcode": "4-0001",
      "status": "queued", "status_label": "?? ??", "assembled_at": null,
      "assembled_by_id": null, "assembled_by": null,
      "qc_passed_at": null, "qc_passed_by_id": null, "qc_passed_by": null, "scrap_reason": null }
  ],
  "scraps": [ ... ],
  "delivery_date": "1405/08/28",
  "qc": { "target": 50, "scanned": 0, "remaining": 50, "progress_percent": 0, "is_complete": false },
  "started_at": null, "completed_at": null,
  "elapsed_seconds": 0,
  "completed_by": null, "completion_notes": null,
  "delivered_to_delivery_at": null, "delivered_to_delivery_by": null,
  "delivery_status": "pending", "needs_reschedule": false,
  "stopped_at": null,
  "stop_reason": null, "stop_reason_id": null, "stop_reason_title": null,
  "stop_notes": null, "stopped_by": null, "referred_at": null, "referred_to": null,
  "created_at": "1405/07/28 13:05"
}
```

| Field | Meaning |
|---|---|
| `production_number` | the batch id (display) |
| `invoice_number` | the invoice id of the batch's invoice item |
| `bundle` / `customer` | from the invoice item / its invoice (`bundle.featured_image` = the bundle's featured image) |
| `brief` | from the **design process** final brief — frozen `snapshots` + design `notes`/`files` (§16.11). `description` = `design_final_briefs.snapshots.brief_description`, `gallery` = `snapshots.brief_gallery`, `image` = `gallery[0].url`; `approved` = `approved_at !== null`. `null` only when the invoice item has no design project. When the brief is **not yet approved** (`approved_at = null`), `brief` is still returned with `approved = false`, `approved_at = null`, and empty `description`/`image`/`gallery`/`notes`/`files` (no previous snapshot content) — so the UI can show the “pending approval” state. |
| `total_quantity` | = `quantity` |
| `items[].per_product_quantity` | per-single-bundle quantity = `required_quantity ÷ quantity` |
| `items[].required_quantity` | total quantity needed for this batch item |
| `items[].reserved_quantity` | stock reserved for this invoice + product (`stock_reservations`, status `reserved`) |
| `items[].shortage_quantity` | `max(0, required_quantity − reserved_quantity)` |
| `items[].is_ready` | `reserved_quantity >= required_quantity` |
| `items[].issued_quantity` | quantity issued to production (set by `approve-items`) |
| `warehouse_receipt_ready` | `true` when every item `is_ready`; the frontend should gate `approve-items` on this |
| `is_extra` | `source = manual` (admin-created) |
| `is_delayed` | a supply order feeding the batch's items has announced a delay |
| `status` | `waiting_for_warehouse_receipt` → `waiting_for_production_line` → `waiting_for_start` → `started` → `completed` (+ `stopped`/`cancelled`) |
| `units[]` | `id`, `production_batch_id`, `assemble_barcode`, `status`, `status_label`, `assembled_at`, `scrap_reason` |

Actions (`production.operations.manage`): `POST .../{batch}/line`,
`.../{batch}/start`, `.../{batch}/split`, `.../{batch}/approve-items`,
`.../{batch}/scrap`, `.../{batch}/scraps`, `.../{batch}/qc-scan`,
`.../{batch}/qc-scan-all`, `.../{batch}/complete`,
`.../{batch}/send-to-delivery`, `POST /admin/production-units/{unit}/status`.

**Package barcode cards** — `GET /admin/production-batches/{batch}/barcodes`
(permission `production.batches.view`) returns an **A4 portrait PDF** with one
**linear-barcode card per package (unit)** — bundle name, invoice id, customer
name, a Code128 barcode of the unit's `assemble_barcode`, and its text. The
barcode is rendered wide with vertical spacing from the header text above and
the code text below; the code text is always LTR. Available from
`waiting_for_start` onward (`409` before that).

### 14b.1 Batch items approval (تایید اقلام BOM)

The warehouse approves the batch's BOM items, **per product** (array), mirroring
the supply-order warehouse approval (§16.11):

`POST /admin/production-batches/{batch}/approve-items`

```json
{ "items": [ { "product_id": 12, "accepted_quantity": 90, "missing_quantity": 10, "damaged_quantity": 0, "reason": "..." } ] }
```

- Requires the batch to be `waiting_for_warehouse_receipt`.
- **Requires the order's design brief to be approved.** If the batch's invoice
  item has a `design_final_briefs` row whose `approved_at` is `null`, the request
  returns `422` with `errors.brief` (`بریف اجرایی هنوز تایید نشده است.`). This
  guard runs before the stock checks. The batch resource already exposes
  `brief.approved` / `brief.approved_at` — use it to gate the button. Orders with
  no brief row keep the legacy behaviour (not blocked).
- Every batch item must be fully covered by stock **reserved for this invoice**
  (stock already in the warehouse or received from a supply order), else `422`
  (`errors.items`).
- `accepted_quantity + missing_quantity + damaged_quantity` must equal the batch
  item's `required_quantity`.
- Accepted quantities are issued from the reservation (`on_hand`/`reserved`
  decrease, `stock_movements.type = issue`).
- Missing / damaged quantities are recorded as `scraps` with
  `location = warehouse_receipt`.
- A `production_scrap_request` is created; the affected units are marked `scrap`.
- The delayed batch is split immediately at the control; the replacement batch
  is created and linked to the scrap request.
- Moves the batch from `waiting_for_warehouse_receipt` to `waiting_for_production_line`.

### 14b.2 Start

`POST /admin/production-batches/{batch}/start`

- Requires `waiting_for_start`.
- Sets `started` + `started_at`.
- Only started batches appear in monitoring.

### 14c. Live monitoring — API contract

`GET /admin/production/monitoring?date&shift&production_line&slot_id`
· `auth:admin-api` · permission `production.monitoring.view` /
`production.operations.view`.

| Query | Notes |
|---|---|
| `date` | Jalali `Y/m/d` (optional). Defaults to today. |
| `shift` | `1` \| `2` \| `3` (optional). Defaults to the current Tehran shift when `date` is today, otherwise shift 1. |
| `production_line` | `1..6` (optional). When sent, only that line is returned. |
| `slot_id` | select a specific slot directly (used by the shift switcher). |

Only batches with `started_at` are included.

Default is the current slot based on the current Tehran time. `started_slots[]`
lists slots that currently have started batches (`id`, `date`, `shift`,
`shift_label`, `batches_count`, `is_current`).

When the selected slot does not exist it still returns `200` with
`shift = null`, `summary = null`, `current_order = null`, empty `lines`, and
`started_slots[]`.

```json
{
  "shift": {
    "id": 12, "date": "1405/08/23", "weekday_label": "یکشنبه",
    "shift": 1, "shift_label": "شیفت ۱", "shift_start": "08:00", "shift_end": "16:00",
    "shift_minutes": 480, "headcount": 8, "status": "open", "status_label": "باز",
    "is_active": true, "total_capacity": 3840, "consumed_capacity": 2400,
    "remaining_capacity": 1440
  },
  "summary": {
    "active_headcount": 8, "planned_products": 43,
    "useful_work_minutes": 3840, "reserved_work_minutes": 2400,
    "done_work_minutes": 500, "remaining_work_minutes": 1900,
    "progress_percent": 21
  },
  "selected_line": null,
  "lines": [
    {
      "production_line": 1, "production_line_label": "لاین ۱",
      "batches_count": 3, "is_active": true,
      "batches": [ { "id": 4, "production_number": 4, "display_status": "started", "display_status_label": "شروع شده", "is_current": true, "target_quantity": 25, "assembled_quantity": 17, "healthy_quantity": 12, "remaining_quantity": 13, "progress_percent": 48, "estimated_work_minutes": 750, "estimated_duration_minutes": 94, "elapsed_seconds": 1632, "started_at": "1405/08/23 10:15", "completed_at": null, "stopped_at": null } ]
    }
  ],
  "current_order": { "id": 4, "production_line": 1, "display_status": "started", "target_quantity": 25, "healthy_quantity": 12, "remaining_quantity": 13, "progress_percent": 48, "estimated_duration_minutes": 94, "elapsed_seconds": 1632 },
  "events": [
    { "id": "stop-4", "type": "stop", "type_label": "توقف ثبت شد", "reason": "خرابی ابزار/تجهیزات", "batch_id": 4, "production_line": 1, "occurred_at": "1405/08/23 11:20" },
    { "id": "scrap-9", "type": "scrap_request", "type_label": "درخواست ضایعات", "quantity": 5, "product": { "id": 12, "name": "..." }, "batch_id": 4, "production_line": 1, "occurred_at": "1405/08/23 11:05" }
  ]
}
```

**Batch card fields:** `id`, `production_number`, `production_line(_label)`,
`bundle { id, name, featured_image }`, `brief { image, description }`,
`invoice { id, number, pre_invoice_code, status, status_label }`,
`customer { id, legal_name }`, `delivery_date`, actual `status(_label)`, derived
`display_status(_label)`, `is_current`, `target_quantity`, `assembled_quantity`,
`healthy_quantity`, `remaining_quantity`, `scrapped_quantity`,
`stopped_quantity`, `progress_percent`, `qc { target, scanned, remaining,
progress_percent, is_complete }`, `estimated_work_minutes`,
`estimated_duration_minutes`, `elapsed_seconds`, `started_at`, `completed_at`,
`completed_by`, `completion_notes`, `delivered_to_delivery_at`,
`delivered_to_delivery_by`, `delivery_status`, `needs_reschedule`,
`stopped_at`, `stop_reason`, `created_at`.

- `healthy_quantity` = units with `qc_passed`; `assembled_quantity` includes them.
- `progress_percent` = `healthy_quantity ÷ target_quantity`.
- `display_status` is `delivered` (“تحویل به واحد تحویل”) only when the batch is
  `completed` **and** its invoice is `ready_for_delivery`/`completed`; otherwise a
  completed batch is `completed` (“تکمیل شده”).
- `estimated_work_minutes` = `capacity_minutes`;
  `estimated_duration_minutes` = `ceil(capacity_minutes ÷ slot.headcount)`.
- `elapsed_seconds` = `completed_at|stopped_at|now − started_at`.
- `started_at` is set on the first unit that becomes `assembled`/`qc_passed`;
  `completed_at` when all units are `qc_passed`; `stopped_at` + `stop_reason` on
  `POST .../{batch}/stop`.

**Summary formulas**

```
planned_products      = Σ batch.quantity (excluding cancelled)
useful_work_minutes   = slot.total_capacity
reserved_work_minutes = slot.consumed_capacity
done_work_minutes     = Σ capacity_minutes × (qc_passed_units ÷ batch.quantity)
progress_percent      = round(done_work_minutes ÷ reserved_work_minutes × 100)
```

**Events** are built from stopped batches (`type = stop`) and the existing
`scraps` rows (`type = scrap_request`), newest first. No separate scrap-request
state is stored.

### 14d. QC scan — API contract

`POST /admin/production-batches/{batch}/qc-scan`
· `auth:admin-api` · permission `production.operations.manage`.

```json
{ "barcode": "4-0001" }
```

- The barcode is matched against the selected batch's `production_units.assemble_barcode`.
- Only units in `assembled` status can be scanned.
- Scanning an already `qc_passed` barcode is **idempotent**: `200` with
  `already_scanned = true` and the current progress.
- Unknown or non-assembled barcodes return `422` on `barcode`.

Response:

```json
{
  "unit": {
    "id": 21, "production_batch_id": 4, "assemble_barcode": "4-0001",
    "status": "qc_passed", "status_label": "کیفیت پاس شد",
    "assembled_at": "1405/08/23 10:15", "qc_passed_at": "1405/08/23 10:32",
    "qc_passed_by_id": 5, "qc_passed_by": { "id": 5, "name": "..." },
    "scrap_reason": null
  },
  "already_scanned": false,
  "qc": { "target": 20, "scanned": 5, "remaining": 15, "progress_percent": 25, "is_complete": false },
  "batch": { "id": 4, "status": "started", "status_label": "شروع شده", "completed_at": null }
}
```

- `production_units` stores `qc_passed_at` and `qc_passed_by` at scan time.
- The batch becomes `completed` automatically when every unit is `qc_passed`.
- “Finish assembly” is frontend-only; there is no finish endpoint.
- `GET /admin/production-batches/{batch}` returns the `qc` summary and the
  `units[]` list (filter `status = qc_passed` for the scanned list).
- Batch payload also carries `delivery_date` from the invoice item.

### 14e. Production scrap requests — API contract

Bulk scrap reporting creates a **warehouse scrap request** and records the scrap
rows for monitoring.

`POST /admin/production-batches/{batch}/scraps`
· `auth:admin-api` · permission `production.operations.manage`.

```json
{
  "notes": "درخواست ضایعات شیفت",
  "items": [
    { "product_id": 12, "quantity": 2, "type": "scrap", "reason": "شکستگی" },
    { "product_id": 15, "quantity": 300, "type": "missing", "reason": "کمبود" }
  ]
}
```

- Each product must belong to the batch BOM; quantity must be between `1` and
  the batch item's `required_quantity`.
- `type` is `scrap` (default) or `missing`.
- Affected units = `max(ceil(item_qty ÷ per_unit_bom_qty))` across items, capped
  to the queued units and batch quantity. Those units become `scrap`.
- Creates `production_scrap_requests` + linked `scraps` rows with status
  `pending`.
- The existing single-item `POST .../{batch}/scrap` remains available and uses
  the same request flow.
- Batch items expose `product.unit_of_measure` so the UI can render `عدد`/`گرم`.

Response: `{ "affected_units", "request": { ... }, "batch": { ... } }`.

#### Warehouse endpoints

Base `/admin/production-scrap-requests` · permission
`warehouses.view` (read) / `warehouses.manage` (resolve).

| Method | Path | Purpose |
|---|---|---|
| GET | `/admin/production-scrap-requests?status&production_batch_id&per_page` | warehouse queue |
| GET | `/admin/production-scrap-requests/{request}` | request detail |
| POST | `/admin/production-scrap-requests/{request}/resolve` | issue stock / create shortages |

`resolve`:

1. For each item, issue stock **reserved for the invoice**
   (`stock_movements.type = issue`).
2. If the reservation is insufficient, create a supply order for the shortage
   using the product's **primary supplier** (linked to the invoice, with a
   `pending` reservation that becomes `reserved` on receipt).
3. When every item is issued (stock was available, or the linked supply order
   was warehouse-approved), mark the request `completed`.
4. If any item is still waiting for supply, request status becomes
   `awaiting_supply`.

The delayed batch is already split at the control; the replacement batch exists
and is linked to the request. Warehouse approval of a linked supply order
automatically re-runs `resolve`, so received materials are issued without a
second manual call.

Request statuses: `pending`, `awaiting_supply`, `completed`, `cancelled`.
Item statuses: `pending`, `issued`, `supply_pending`.

`GET .../{request}` returns the batch/product summary, scrap items with
`issued_quantity`/`supply_quantity`/linked supply order, totals, requester, and
`replacement_batch` when created.

### 14f. Production stop / resume — API contract

`GET /admin/production/stop-reasons`
· `auth:admin-api` · permission `production.monitoring.view` /
`production.operations.view`.

Returns active `rejection_reasons` with context `production_stop`:

```json
{ "stop_reasons": [ { "id": 41, "title": "خرابی ابزار/تجهیزات" } ] }
```

Seed defaults live in `RejectionReasonSeeder` (equipment failure, material
shortage, quality issue, manpower shortage, other).

#### Total production stop

`POST /admin/production/stop`
· permission `production.operations.manage`.

```json
{ "reason_id": 41, "notes": "توقف کامل خط تولید", "referred_to": 5 }
```

- Creates a `production_stops` record (`scope = all`, status `active`).
- Pauses every active batch (`waiting_for_production_line`, `waiting_for_start`,
  `started`) by setting batch status `paused`; unit statuses and slot capacity
  remain unchanged.
- Creates `production_stop_batches` rows with each batch's `previous_status`.
- Notifies production managers (`ProductionHaltedNotification`), excluding the
  admin who stopped production.
- `GET /admin/production/stops/active` returns the active stop or `null`.

#### Resume

`POST /admin/production-stops/{stop}/resume`
· permission `production.operations.manage`.

- Restores each paused batch to its `previous_status` when its slot is still active.
- If the slot has ended, moves the batch to the next open slot with enough
  remaining capacity (updates both slots' `consumed_capacity`).
- If no slot has capacity, the batch becomes `waiting_for_production_line` with
  `needs_reschedule = true`.
- Marks the stop `resumed`, stores `resumed_at` / `resumed_by`, and marks pivot
  rows resumed.

### 14g. Manual batch completion & delivery handoff

`POST /admin/production-batches/{batch}/complete`
· permission `production.operations.manage`.

- QC scan no longer auto-completes a batch.
- The batch must be `started`.
- Completion is allowed only when `qc_passed_units >= batch.quantity`; otherwise
  returns `422` with the remaining unit count.
- Stores `completed_at`, `completed_by`, and optional `completion_notes`.
- Advances the invoice operations stage via `SyncInvoiceStageAction`.

`POST /admin/production-batches/{batch}/send-to-delivery`
· permission `production.finalized-batches.manage` only.

- Allowed only for completed batches; idempotent if already delivered.
- Stores `delivered_to_delivery_at` and `delivered_to_delivery_by`.
- Also advances the invoice operations stage via `SyncInvoiceStageAction`; when
  every batch is completed the invoice moves to `ready_for_delivery`.
- This is the explicit production → delivery handoff.

### 14h. Finalized batches report

`GET /admin/production/finalized-batches?date&shift&production_line&delivery_status&invoice_id&per_page`
· permission `production.finalized-batches.view` / `production.finalized-batches.manage`.

Returns completed batches with:

- `target_quantity`, `healthy_quantity`, `assembled_quantity`
- `scrap_records_count`, `scrapped_quantity`
- `stop_count` (production stops affecting the batch)
- `actual_seconds` / `elapsed_seconds` (production window minus overlapping stop durations)
- `completed_at`, `completed_by`, `completion_notes`
- `delivery_status` (`pending` / `delivered`) and delivery actor/time
- slot, bundle, invoice, customer, and production line

## 14j. Customer delivery

Base `/admin/deliveries` · `auth:admin-api` · permission
`production.deliveries.view` (read) / `production.deliveries.manage` (deliver).

Delivery waits for **all** production batches of the order: every batch must be
`completed` and handed to delivery (`delivered_to_delivery_at` set), and the
produced quantity must match the ordered quantity. The list/detail exposes
`can_deliver` and `blocked_reason` for the frontend gate.

| Method | Path | Purpose |
|---|---|---|
| GET | `/admin/deliveries?status&search&per_page` | delivery list |
| GET | `/admin/deliveries/{invoice}` | delivery detail |
| POST | `/admin/deliveries/{invoice}` | deliver the order |

`status` — `pending` (ready for delivery) | `delivered` (completed).

`POST /admin/deliveries/{invoice}`:

```json
{ "receiver_name": "علی", "notes": "تحویل در محل" }
```

- Requires the invoice to be `ready_for_delivery`.
- Requires every batch `completed` and `delivered_to_delivery_at` set.
- Requires `order_quantity === production_quantity`.
- Creates a `customer_deliveries` row with `delivered_at = now()`.
- Moves the invoice to `completed`.

List/detail row:

```json
{
  "id": 12,
  "pre_invoice_code": "12345",
  "status": "ready_for_delivery",
  "status_label": "آماده تحویل",
  "customer": { "id": 4, "legal_name": "شرکت نمونه" },
  "order_quantity": 100,
  "production_quantity": 100,
  "batches_count": 2,
  "completed_batches_count": 2,
  "delivered_to_delivery_count": 2,
  "can_deliver": true,
  "blocked_reason": null,
  "delivery": null,
  "qualification_average": null,
  "qualification_completed_at": null,
  "created_at": "1405/08/20 10:00"
}
```

### Order qualification

`GET /admin/deliveries/{invoice}/qualification`
`POST /admin/deliveries/{invoice}/qualification`

Permissions: `production.deliveries.view` (read) / `production.deliveries.manage` (save).

```json
{ "answers": [ { "question_id": 1, "answer_text": "...", "score": 8 } ] }
```

- Only delivered orders can be evaluated.
- Questions are the active CRM qualification questions.
- Scores are `1..10`; `answer_text` is required.
- When every active question is answered, `qualification_average` is stored on
  the invoice with one decimal and `qualification_completed_at` is set.

## 15. Warehouses — API contract

Base: `/admin/warehouses` · `auth:admin-api` · permission `warehouses.view` /
`warehouses.manage` / `warehouses.manage.own` (read/write; `manage.own` = assigned warehouses only).

### 15.1 CRUD

`GET /admin/warehouses?per_page=15&is_depot=` → paginated `WarehouseResource`
(optional `is_depot` boolean filter):

```json
{
  "data": [
    { "id": 1, "name": "انبار مرکزی", "address": "تهران", "is_main": true, "is_depot": false, "is_active": true,
      "stock_count": 12, "users_count": 3, "created_at": "...", "updated_at": "..." }
  ],
  "links": { "...": "..." },
  "meta": { "...": "..." }
}
```

`GET /admin/warehouses/{warehouse}` → `{ "data": { "warehouse": { ... } } }`

`POST /admin/warehouses` · `{ "name", "address", "is_main", "is_depot", "is_active" }` → `{ "data": { "warehouse": { ... } } }`
- `address` is optional; `is_main`/`is_depot`/`is_active` default to `false`/`false`/`true`.
- Setting `is_main = true` clears the flag on any other warehouse.
- `is_main = true` and `is_depot = true` together are rejected with
  `422 warehouse_type_conflict`.

`PUT /admin/warehouses/{warehouse}` · `{ "name", "address", "is_depot", "is_active" }` → `{ "data": { "warehouse": { ... } } }`
- Setting `is_depot = true` on the main warehouse is rejected with
  `422 warehouse_type_conflict`.

`DELETE /admin/warehouses/{warehouse}` → `{ "data": { "message": "..." } }`
- `409 main_warehouse` — the main warehouse cannot be deleted.
- `409 warehouse_in_use` — the warehouse has stock, supply orders, or products
  assigned to it.

### 15.2 Warehouse users (assigned admins)

A warehouse user is an **existing admin** assigned to the warehouse (pivot
`warehouse_admin`). There is no free-form name/phone - admins are managed in the
admin module, so there is **no `PUT`** here.

Permissions: `warehouses.view` for listing; `warehouses.manage` / `warehouses.manage.own`
for assigning/unassigning (own = assigned warehouses only).

- **Department filter:** the acting admin can only assign admins who share at
  least one of their departments. The picker uses
  `GET /admin/admins?same_department=1`; the assignment returns `422` on
  `admin_id` when the selected admin is outside the acting admin's departments.
  Super-admins bypass the check; an acting admin with no departments is not
  restricted.

`GET /admin/warehouses/{warehouse}/users?page&per_page&search`

```json
{
  "data": [ { "id": 5, "name": "علی احمدی", "phone": "09120000000" } ],
  "meta": { "current_page": 1, "last_page": 1, "per_page": 15, "total": 1, "from": 1, "to": 1 }
}
```

`POST /admin/warehouses/{warehouse}/users` · `{ "admin_id": 5 }` → `{ "data": { "user": { "id": 5, "name": "...", "phone": "..." } } }`

`DELETE /admin/warehouses/{warehouse}/users/{admin}` → `{ "data": { "message": "..." } }`

### 15.3 Warehouse items (اقلام)

`GET /admin/warehouse-stock?warehouse_id={id}&page&per_page&search`

```json
{
  "data": [
    {
      "id": 9,
      "warehouse_id": 1,
      "product_id": 12,
      "product": { "id": 12, "name": "ماگ چاپی - مشکی", "sku": "ap-4-12" },
      "product_name": "ماگ چاپی - مشکی",
      "barcode": "ap-4-12",
      "quantity": 50,
      "on_hand": 50,
      "reserved": 10,
      "available": 40
    }
  ],
  "links": { "...": "..." },
  "meta": { "...": "..." }
}
```

- `quantity` = `on_hand` (flat convenience field).
- `barcode` = the product's **`sku`** — there is no separate product barcode column.
  If you need a real barcode, we add a `barcode` column to `products`.
- `available = on_hand − reserved`.
- `search` matches the product name/SKU.

## 16. Supply orders — API contract

Base: `/admin/supply-orders` · `auth:admin-api` · supply roles:
`supply.officer` / `supply.printed-officer` (write) and `supply.manager` /
`supply.printed-manager` (read). Warehouse approval uses `warehouses.manage` /
`warehouses.manage.own` / `warehouses.view` (assigned warehouse only for
`manage.own` and `view`).

### 16.1 Automatic vs manual

- **Automatic:** when an invoice reaches `finance_approved`, `ScheduleProductionAction`
  reserves each component's destination-warehouse stock (the product's active
  depot warehouse, otherwise the main warehouse) and creates **one supply order
  per component (product) for the stock shortfall only**. A component fully
  covered by stock gets no supply order; its stock is reserved for the invoice.
  A shortfall order gets a `pending` reservation that becomes `reserved` on
  warehouse receipt. The supply order uses the same destination warehouse.
  Components come from the invoice item (materialized when the pre-invoice was created).
- **Manual:** `POST /admin/supply-orders` creates one order per item in the payload
  (each order is one product). Manual orders are warehouse replenishment: stock is
  receipted but not reserved for an invoice.

> **Parent invoice cancelling:** while the parent invoice has a pending
> cancellation request (or is cancelled), the supply order is frozen — every
> mutation (stage updates, buying checklist, delivery date, delay, warehouse
> approval, payment orders, etc.) returns `422` with `errors.invoice`. Only the
> explicit `POST /admin/supply-orders/{order}/cancel` action is allowed.

### 16.2 Create

`POST /admin/supply-orders`

```json
{ "supplier_id": 3, "warehouse_id": 1, "items": [ { "product_id": 12, "quantity": 100 } ] }
```

- `supplier_id` — required.
- `warehouse_id` — **optional**; when omitted each item routes to the product's
  destination warehouse (its active depot warehouse, otherwise the main
  warehouse). When provided it overrides the destination for every item.
- `items[]` — `product_id` + `quantity` (≥ 1).

On create, each item's supplier `used_capacity += quantity`.

Response `{ "data": { "supply_order": { ... } } }`.

### 16.3 Announce the delivery date

`POST /admin/supply-orders/{supplyOrder}/delivery-date`

```json
{
  "promised_delivery_date": "1405/08/10",
  "deliverer_name": "علی",
  "delivery_description": "..."
}
```

- The supplier announces the date it will deliver on; this is a promise so the
  warehouse can be ready, not the actual delivery.
- `promised_delivery_date` must be within `[today, expected_date]` (§16.10).
- `deliverer_name` is required; `delivery_description` is optional.
- Stores the promise date, deliverer name, and description on the order
  (updatable; no delivery rows).
- Moves `warehouse_delivery` to `in_progress`; does **not** release capacity or stock.
- The actual receipt is recorded by warehouse approval (§16.11).

### 16.4 List

`GET /admin/supply-orders?status&supplier_id&warehouse_id&invoice_id&stage&stage_status&awaiting_warehouse_approval&per_page`

| Query | Notes |
|---|---|
| `status` | `draft` \| `ordered` \| `delivered` \| `cancelled` |
| `supplier_id` | filter by supplier |
| `warehouse_id` | filter by warehouse |
| `invoice_id` | filter by the invoice that generated it |
| `stage` | stage key (`buying`, `warehouse_delivery`, `warehouse_approval`, `invoice_upload`, `final_settlement`); returns orders where that stage is not `done` unless `stage_status` is sent |
| `stage_status` | `pending` \| `in_progress` \| `done` \| `rejected` (used with `stage`) |
| `awaiting_warehouse_approval` | `1` — warehouse queue: `promised_delivery_date` set and `warehouse_status` null |
| `per_page` | default 15 |

**Warehouse approval queue:** `GET /admin/supply-orders?awaiting_warehouse_approval=1`
(or `?stage=warehouse_approval&stage_status=pending`). This is the warehouse-side
list of orders whose supplier announced a delivery date and that are not yet approved.

`GET /admin/supply-orders/{supplyOrder}` → `{ "data": { "supply_order": { ... } } }`.

**List/show shape:**

```json
{
  "id": 4,
  "supplier_id": 3,
  "supplier": {
    "id": 3,
    "name": "تأمین‌کننده نمونه",
    "legal_name": "شرکت تأمین‌کننده نمونه",
    "national_id": "10101010101",
    "is_profile_completed": true,
    "account_holder": "شرکت تأمین‌کننده نمونه",
    "account_number": "1234567890",
    "card_number": "6037991234567890",
    "sheba_number": "IR123456789012345678901234"
  },
  "warehouse_id": 1,
  "warehouse": { "id": 1, "name": "انبار مرکزی" },
  "invoice_id": 88,
  "status": "ordered",
  "status_label": "سفارش شده",
  "overall_status": "awaiting_finance_requirement",
  "overall_status_label": "در انتظار تعیین نیاز مالی",
  "current_stage": "buying",
  "current_stage_label": "خریداری کالا",
  "current_stage_state": "awaiting_finance_requirement",
  "current_stage_state_label": "در انتظار تعیین نیاز مالی",
  "current_stage_badge": null,
  "ordered_at": "1405/07/28 13:05",
  "delivered_at": null,
  "component": {
    "id": 9, "supply_order_id": 4, "product_id": 12,
    "product": { "id": 12, "name": "ماگ چاپی - مشکی" },
    "quantity": 100, "ordered_quantity": 100, "delivered_quantity": 40,
    "is_bom": true, "is_branding": false, "is_custom_print": true, "is_cloud": true,
    "kinds": ["bom", "custom_print", "cloud"],
    "design_sync_needed": true, "design_review_needed": false,
    "supplier_design_approved": null, "supplier_approved": false,
    "snapshots": { "files": [ ... ], "branding": { ... } }
  },
  "created_at": "1405/07/28 13:05"
}
```

- A supply order is **per product**, so it carries a single `component`
  (see `InvoiceItemComponentResource`).
- `status` is only the order lifecycle (`ordered` | `delivered` | `cancelled`).
  Use **`overall_status` / `overall_status_label`** for the workflow badge. It is
  **exactly the current stage's `state` / `state_label`**, so the list and the
  detail cannot drift. `current_stage` / `current_stage_label` give the stage
  key/label, and `current_stage_state` / `current_stage_state_label` repeat the
  same values explicitly. The possible values are the per-stage states in
  `flows/21-supply-orders.md` (for example `awaiting_finance_requirement`,
  `awaiting_payment_request`, `awaiting_delivery_date`,
  `awaiting_warehouse_receipt`, `awaiting_invoice_upload`,
  `awaiting_payment_order`, `completed`).

### 16.4b Cartable metrics & specs grid

`GET /admin/supply-orders` → `meta.metrics` (supply orders only):

```json
{ "new": 30, "in_progress": 5, "awaiting_supplier": 7, "awaiting_warehouse_approval": 4, "completed": 25 }
```

- `new` — buying stage pending
- `in_progress` — buying stage in progress
- `awaiting_supplier` — buying done, not yet settled
- `completed` — final settlement done

Each order's `component` also carries the specs grid:

```json
{
  "net_need": 23,
  "claimed_price": 3000000,
  "lead_time_normal": 3,
  "lead_time_vip": 2,
  "delivery_date": "1405/05/20",
  "customer_payment_status": "approved",
  "product": { "id": 12, "name": "ماگ حرارتی مشکی", "sku": "MUG-HT-014",
    "category": { "id": 4, "name": "ماگ" }, "category_path": "ظروف و آشپزخانه / ماگ",
    "image": "https://..." }
}
```

- `net_need` = the component quantity; `claimed_price` = the chosen supplier's quoted price.
- `lead_time_normal` / `lead_time_vip` = the chosen supplier's lead-time days.
- `delivery_date` = the invoice item's delivery date; `customer_payment_status` = `approved` | `pending`.
- A supply order is **per product**; its `component` carries the specs grid.

The **list row** also carries `products` (distinct product names) and `total_quantity`
(Σ `ordered_quantity`). The `supplier` block carries the prefilled bank details:
`legal_name`, `national_id`, `is_profile_completed`, `account_holder`,
`account_number`, `card_number`, `sheba_number`. `is_profile_completed` is the
supplier's profile-completion flag (the same value used by the payment-request
gate), so the list badge does not need to fall back to the suppliers list.

### 16.5 Supplier approval (two steps)
Each component is approved by the supplier in up to two steps. Components that require design sync (branding, custom print, cloud, or mandatory) go through step 1.

`POST /admin/supply-orders/{supplyOrder}/components/{component}/design-approve`
(step 1 — design files)

```json
{ "approved": true, "rejection_reason_id": null, "notes": null }
```

- `approved = true` → `supplier_design_approved = true`.
- `approved = false` → `supplier_design_approved = false` (the row goes back to the design team), and the latest rejection is stored with
  `rejection_context = "supply_order_design"`.

`POST /admin/supply-orders/{supplyOrder}/components/{component}/approve`
(step 2 — the supply line)

```json
{ "approved": true, "rejection_reason_id": null, "notes": null }
```

- `approved = true` → `supplier_approved = true`.
- `approved = false` → `supplier_approved = false` with
  `rejection_context = "supply_order"`.

`rejection_reason_id` must reference a `rejection_reasons` row for the matching
`context`. Both endpoints return the refreshed `supply_order`.

### 16.6 Workflow stages (checklist)

Every supply order has **5 stages**, seeded on creation:

| # | `key` | Label |
|---|---|---|
| 1 | `buying` | خریداری کالا |
| 2 | `warehouse_delivery` | تحویل به انبار |
| 3 | `warehouse_approval` | تایید انبار |
| 4 | `invoice_upload` | بارگذاری فاکتور |
| 5 | `final_settlement` | تسویه نهایی |

Each stage carries `status` (`pending` | `in_progress` | `done` | `rejected`),
`started_at`, `completed_at`, `rejected_at`, `notes`.

`خریداری کالا` is a **frontend multi-step form** that completes the stage when
published:

| Sub-step | Source |
|---|---|
| تایید فایل‌های چاپ (conditional) | components that require design sync → `.../components/{c}/design-approve` (§16.5) |
| امکان خرید | `.../components/{c}/approve` (§16.5) |
| تسویه و اعتبار | `PUT /admin/supply-orders/{order}` (§16.7) |
| review / publish | `POST /admin/supply-orders/{order}/stages/buying` `{ "status": "done" }` |

Rejection contexts: `supply_order_design` (file sub-step) and `supply_order`
(feasibility). Fetch the reason list from `GET /admin/rejection-reasons?context=…`.
The mockup header «۴ از ۷» is stale — use `stages_progress.total` (5).

`warehouse_delivery` is started by `delivery-date` (§16.3) and completed by
`warehouse-approve` (§16.11); `warehouse_approval` is advanced by
`warehouse-approve`. `invoice_upload` is **derived**: cash auto-passes it, and a
credit order completes it as soon as `invoice_media_id` is uploaded. There is no
manual `complete_invoice_upload` action. `final_settlement` is **derived** from
payment orders: it completes automatically when the sum of payment orders
**approved by the supplier** (rejected/cancelled excluded) reaches the requested
amount. Every `final_settlement` stage state has `next_action = null` /
`can_act = false`; finance and supplier actions live in the payment table. The
generic stages endpoint rejects manual `final_settlement` completion.

`POST /admin/supply-orders/{supplyOrder}/stages/{stage}` - body
`{ "status": "done", "notes": null }`. `{stage}` is a stage key. Returns the
refreshed `supply_order`. `warehouse-approve` marks `warehouse_delivery` done
automatically.

The show/list payload includes:

```json
"stages": [
  { "key": "buying", "label": "خریداری کالا", "status": "done", "status_label": "انجام شده",
    "started_at": "1405/07/28 13:05", "completed_at": "1405/07/28 14:00", "rejected_at": null, "notes": null },
  { "key": "warehouse_delivery", "label": "تحویل به انبار", "status": "in_progress", "status_label": "در حال انجام",
    "started_at": "1405/07/28 14:00", "completed_at": null, "rejected_at": null, "notes": null }
],
"stages_progress": { "done": 1, "total": 5 }
```

### 16.7 Settlement & credit (تسویه و اعتبار)

`PUT /admin/supply-orders/{supplyOrder}` — all fields optional:

```json
{
  "settlement_method": "credit",
  "invoice_type": "official",
  "net_total": 69000000,
  "tax_amount": 5000000,
  "final_amount": 74000000,
  "requested_amount": 74000000,
  "payment_execution": "check",
  "bank_account": "کارت بانک ملت - 1234...",
  "check_beneficiary": "شرکت پارس هدیه ایرانیان",
  "check_national_id": "1400987654",
  "check_due_date": "1405/02/12",
  "check_description": "خرید کالای ماگ حرارتی مشکی",
  "invoice_media_id": 91
}
```

- `settlement_method` — `cash` | `credit`.
- `invoice_type` — `official` | `unofficial`.
- `payment_execution` — `bank_transfer` | `check`.
- `check_national_id` — optional, digits only, exactly 10 digits (national code).
- `check_due_date` — Jalali `Y/m/d`.
- `invoice_media_id` — a `media` id (uploaded purchase invoice); returned as
  `invoice_media { id, url, file_name }`.

**Computed client-side (stored as sent):**
- `net_total` = Σ(`net_need` × `claimed_price`) over the order's items.
- `tax_amount` = `net_total` × **10%** when `invoice_type = official` (matches
  `config('pricing.pre_invoice_tax_rate')`), else `0`.
- `final_amount` = `net_total` + `tax_amount`.
- `requested_amount` — an input for `cash` / `bank_transfer` / `check`; for `credit`
  it equals `final_amount` (read-only) until the purchase invoice is uploaded.
- **`credit`** settlement uploads the purchase invoice at stage 4
  (`invoice_upload`). Uploading it auto-completes the stage and starts
  `final_settlement`. Finance approval is still required and is derived by
  creating the first payment order; there is no invoice-level supplier approval.

Returns `{ "data": { "supply_order": { ... } } }`.

### 16.8 Nav placement

Supply orders are **purchase orders to suppliers**, so put them under **«تامین»**
(supply/procurement), next to suppliers and inquiries — not under «انبار». The
warehouse section keeps stock/items; supply orders are the procurement side that
feeds it.

### 16.9 Supplier request & finance payments

> **Finance flow update:** finance approval now lives inside the `buying`
> (خرید کالا) checklist and uses the Payment Request / Payment Order flow in
> [`docs/supply-order-finance.md`](supply-order-finance.md). The endpoints below
> are kept as legacy compatibility routes.
>
> **Supplier profile gate:** manual receipt-upload payment requests
> (`POST .../payment-requests`, `POST .../delayed-receipt`, legacy
> `POST .../requests`) require `supplier.is_profile_completed = true`, otherwise
> `422` `errors.supplier`. The automatic `not_required` request is not gated.
> Bank details are chosen from the supplier's saved accounts or entered as plain
> text (snapshotted only). See `docs/flows/11-suppliers.md` §10–11.

A supply order is **per product**. The supplier accepts it, then uploads the
purchase invoice **and** states the amount in one action; finance approves and pays.

**Amounts** (per supply order):

| Field | Meaning |
|---|---|
| `system_amount` | system-calculated (`final_amount` = net + tax) |
| `document_amount` | the uploaded invoice's total |
| `requested_amount` | what the supplier asks for |
| `paid_amount` | Σ finance payments |

Goal: `paid_amount` = `document_amount` (finance-only).

**Supplier**

- `POST /admin/supply-orders/{order}/accept` — no body. Sets `supplier_accepted_at`
  and moves `buying` to **in_progress**.
- `POST /admin/supply-orders/{order}/requests` — the invoice + amount (one action):

```json
{
  "invoice_media_id": 91,
  "document_amount": 5000000,
  "requested_amount": 3000000,
  "bank_account_holder": null,
  "bank_account_number": null,
  "bank_card_number": null,
  "bank_sheba_number": null,
  "notes": null
}
```

The bank fields are optional — omitted values fall back to the supplier profile and
are **snapshotted** on the request. When sent, they are digits only:
`bank_account_number` 1–16 digits, `bank_card_number` exactly 16 digits,
`bank_sheba_number` `IR` + 24 digits (see `docs/validation-formats.md`). The request starts `pending`.

**Finance**

- `POST /admin/supply-orders/{order}/requests/{request}/approve` — no body. Approves
  the request and completes `buying`.
- `POST /admin/supply-orders/{order}/requests/{request}/reject` —
  `{ "rejection_reason_id": 12, "rejection_notes": "..." }` (context `supply_order`).
- `POST /admin/supply-orders/{order}/payments` — records a payment (finance decides
  the amount, may be less than requested):

```json
{ "amount": 2000000, "method": "bank_transfer", "paid_at": null, "reference": null, "bank_snapshot": null, "notes": null }
```

**Rejection at any stage**

- `POST /admin/supply-orders/{order}/stages/{stage}/reject` —
  `{ "rejection_reason_id": 12, "notes": "..." }`. Logs the stage + the state it was
  in (`supply_order_rejections`), returned as `rejections[]`.

The show/list payload also carries `request` (latest), `requests[]`, `payments[]`,
`rejections[]`, `supplier_accepted_at`, and the four amounts.

### 16.10 Warehouse delivery outcomes (تحویل به انبار)

At the `warehouse_delivery` stage the supplier announces the date it will deliver
on; the warehouse records the actual receipt at approval. The promise only records
the date and does not release capacity — stock is receipted at approval (§16.11).
See the end-to-end flow in
[`flows/21-supply-orders.md`](flows/21-supply-orders.md) §4–5.

**System date** — `supply_orders.expected_date` = `ordered_at + the supplier's lead
time` (the material ready date). A daily command (`supply-orders:flag-overdue`) sets
`is_overdue = true` when `today > expected_date`.

**1. Announce the promised date** — `POST /admin/supply-orders/{order}/delivery-date`:

```json
{
  "promised_delivery_date": "1405/08/10",
  "deliverer_name": "علی",
  "delivery_description": "..."
}
```

- `promised_delivery_date` must be within `[today, expected_date]`.
- `deliverer_name` is required; `delivery_description` is optional.
- Blocked (`422`) when `is_overdue` - announce a delay or record "couldn't supply".
- Stores the promise date, deliverer name, and description; moves the stage to `in_progress`.
- No stock and no capacity release.

**2. Couldn't supply** — `POST /admin/supply-orders/{order}/stages/warehouse_delivery/reject`
(`rejection_reason_id` context `supply_order`, `notes?`). Releases the supplier
capacity; stage → `rejected`.

**3. Delay** — `POST /admin/supply-orders/{order}/delay`:

```json
{ "reason_id": 12, "description": "...", "announced_date": "1405/08/20" }
```

- Stores `announced_date` + `system_date` (the expected date at the time).
- Releases the supplier capacity; stage stays `in_progress`.
- `announced_date` becomes the new `expected_date`; `promised_delivery_date` is
  cleared; `is_overdue` reset.

The payload carries `expected_date`, `promised_delivery_date`, `deliverer_name`,
`delivery_description`, `is_overdue`, `delays[]`.

### 16.11 Warehouse approval (تایید انبار)

Requires `buying = done` and a `promised_delivery_date`. The warehouse records the
actual receipt here - **stock enters at approval, not at the promise date**.

`POST /admin/supply-orders/{order}/warehouse-approve`:

```json
{ "status": "accepted_with_issues", "delivered_quantity": 100, "accepted_quantity": 90, "missing_quantity": 10, "damaged_quantity": 0, "rejection_reason_id": null, "notes": "..." }
```

- `delivered_quantity` - the quantity actually received (defaults to the ordered quantity).
- `status` - `accepted` | `accepted_with_issues` | `rejected`.
- `accepted` → the full delivered quantity is receipted; stage done.
- `accepted_with_issues` → only `accepted_quantity` is receipted; `missing_quantity`
  / `damaged_quantity` are recorded as `scraps` (`missing`/`scrap`);
  `decide_after = now + warehouse_buffer_days`.
- `rejected` → nothing receipted; `decide_after` set.
- Completes `warehouse_delivery` and advances `warehouse_approval`.
- Releases the supplier capacity for the received quantity.
- `rejection_reason_id` — context `supply_order`
  (`GET /admin/rejection-reasons?context=supply_order`).
- Payload: `warehouse_status`, `accepted_quantity`, `missing_quantity`,
  `damaged_quantity`, `decide_after`, `scraps[]`.

**Stock effect** (`accepted` / `accepted_with_issues`):

- `warehouse_stock.on_hand += accepted_quantity`
- `stock_movements` row: `type = receipt`, `reference_type = SupplyOrder`,
  `reference_id = order.id`, `quantity = accepted_quantity`.
- If the order belongs to an invoice, `warehouse_stock.reserved += accepted_quantity`
  and its `stock_reservations` row becomes `reserved`. The stock is not available to
  other orders. Manual orders (no `invoice_id`) are not reserved.

**Production release on shortfall:** when `accepted_with_issues` or `rejected`
is recorded for an invoice-linked order, the blocked production units
(`missing + damaged`, in bundle units) are released immediately from the
original (auto) batches **LIFO (last filled first)**. The released minutes are
returned to their slots. The operation decision later reserves the delayed
batch on the chosen shift; it does not release the original batches again.

**`decide_after`** = the buffer deadline (`now + warehouse_buffer_days`). The frontend
may show the decide form as soon as `warehouse_status !== "accepted"` and
`decide_after` is set — the deadline is informational (not hard-enforced), so it is
**not** time-gated client-side.

After the buffer, decide with `POST /admin/supply-orders/{order}/decide-issue`:

```json
{ "action": "split", "supplier_id": 3, "expected_date": "1405/09/01" }
```

- `action = split` (partial): the original keeps the accepted part; the
  missing/scrap becomes a **new supply order** (supplier + material ready date).
- `action = resource` (fully rejected): a different supplier + a new material ready
  date; the order is reset to be re-ordered.

A rejected/missing part **releases the supplier capacity**.

### 16.12 Scraps

`scraps` (polymorphic on `source`): `source_type`/`source_id`
(`production_batch` | `supply_order`), `product_id`, `unit_id`, `quantity`,
`type` (`missing`|`scrap`), `location`
(`warehouse_delivery`|`warehouse_receipt`|`production_line`), `reason`,
`created_by` - so every missing/scrap says whether it came from production or
the warehouse and where it was detected.

```json
"scraps": [
  {
    "id": 1, "source_type": "App\\Models\\SupplyOrder", "source_id": 4,
    "product_id": 12, "product": { "id": 12, "name": "ماگ حرارتی مشکی" },
    "quantity": 10, "type": "missing", "type_label": "کمبود",
    "reason": "...", "created_at": "1405/08/10 10:00"
  }
]
```

### 16.13 Manual capacity

- Auto (system) batches: `auto_ceiling = total − critical` (≤ 70%).
- Manual (admin) batches: `manual_ceiling = total_capacity` (the **whole slot**).
- Operation (delayed) batches: `operation_available = total − auto_consumed −
  manual_consumed`. The whole `critical_capacity` (30% safety reserve) is
  available to the operation team, not only 30% of it.
- At a warehouse shortfall (`accepted_with_issues` / `rejected`) the blocked
  production units are released from the original auto batches **LIFO (last
  filled first)**. The operation decision only reserves the delayed batch on the
  chosen shift.






