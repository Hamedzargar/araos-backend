# Production & Warehouse

Reference spec for the production scheduling + warehouse/stock module.

## 1. Concept

- **Warehouses** hold **products (variations)** — never bundles.
- **Production** lives inside the **main** warehouse: materials delivered to the main
  warehouse are available to production.
- **Supply orders** (minimal) bring products from a supplier into a warehouse.
- **Production** turns products into bundles, scheduled into **slots** (date + shift).
- An order commits production when the invoice reaches **`finance_approved`**.

## 2. Capacity model

- `assemble_time` (bundle, minutes) = employee-minutes one employee spends per bundle.
- Slot capacity = `shift_duration × headcount` (employee-minutes).
- **Auto** batches consume ≤ **70%** of a slot; **manual** batches use the reserved
  **30%** (critical), which is always free.

## 3. Supplier capacity (`product_supplier`)

| Column | Notes |
|---|---|
| `max_capacity` | total, synced from the top lead-time tier on save |
| `used_capacity` | default 0; held by open supply orders |
| `available_capacity` | derived = `max_capacity − used_capacity` |

- **Tier save guard:** `new max_capacity ≥ used_capacity`, else reject.
- **Order guard:** `required (order_qty × BOM_qty) ≤ available_capacity`, else reject.
  The old "double the largest tier" behaviour is **removed**.
- **Supply order:** `used_capacity += qty` on create; `used_capacity −= qty` on delivered.

## 4. Warehouses & stock

### `warehouses`
`id`, `name`, `is_main` (exactly one true), `is_active`, timestamps.

### `warehouse_stock`
`id`, `warehouse_id`, `product_id`, `on_hand`, `reserved`, timestamps ·
unique(`warehouse_id`, `product_id`) · `available = on_hand − reserved`.

### `stock_movements`
`id`, `warehouse_id`, `product_id`, `type` (`receipt`|`issue`|`adjustment`|`transfer`),
`quantity`, `reference_type`, `reference_id`, `notes`, `created_by`, `created_at`.

## 5. Supply orders (minimal)

### `supply_orders`
`id`, `supplier_id`, `warehouse_id` (main), `invoice_id` (nullable), `status`
(`draft`|`ordered`|`delivered`|`cancelled`), `ordered_at`, `delivered_at`,
`created_by`, timestamps.

### `invoice_item_components` (the line table)
See `design-operation.md` §2. One row **per effective product**; it doubles as the
supply order line (`supply_order_id`, `ordered_quantity`, `delivered_quantity`) and
the design workspace row.

One supply order **per supplier** per order. On `delivered` → `receipt` movement →
main warehouse `on_hand +=`.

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

### `production_scraps`
`id`, `production_batch_id`, `product_id`, `unit_id` (nullable), `quantity`,
`type` (`missing`|`scrap`), `reason`, `created_by`, `created_at`.

## 7. Flow

1. **Order placed (`finance_approved`):**
   - explode each `invoice_item`'s BOM **selection-aware** → products;
   - **supplier capacity check** per product (`required ≤ available`) else reject;
   - **material:** reserve main-warehouse stock; shortfall → supply orders (per supplier);
   - **production:** sort items by **lead time ascending**; simulate capacity (auto ≤70%);
     create batches + units (barcodes).
2. **Supply order delivered** → main warehouse stock → materials available to production.
3. **Production:** units `queued → assembled → qc_passed`. Missing/scrap reported →
   `production_scraps` → re-request (warehouse → supplier) + manual re-assign.
4. **Stop:** release the batch's capacity; the remainder becomes a **new manual batch**
   (critical). Split: original = done portion, new batch = remainder.
5. **Cancel/reject:** release production capacity + stock reservations.

### Auto-computed affected units
On a missing/scrap report of `q` of product P: `affected_units = ceil(q / per_unit_bom_qty)`.
The system suggests the remainder; the admin confirms the split.

## 8. Preview (`earliest_date`)

Three timings combine: **supply → process/buffer → production**.

Per item:
- supplier capacity check → `exceeds_capacity` + `capacity_shortfalls`;
- `material_ready_date = today + supply_lead_time` (**0 if the main warehouse covers it**);
  it is **`null` when `exceeds_capacity`** (the supplier can't cover the item, so
  there is no meaningful material-ready date);
- production starts at `material_ready_date + buffer_days` (the process/buffer gap,
  **always applied**, even when the main warehouse covers the materials) and consumes
  `assemble_time × quantity` employee-minutes across open slots (auto ≤70%), spilling
  into later slots when a slot fills;
- `earliest_date = production_ready_date` (requires `assemble_time` non-null, else no date).

Order-level: consolidated = max of items; split = per item.

### Preview contract

Request `POST /admin/pre-invoices/preview`:

```json
{
  "sale_method": "online",
  "payment_mode": "advance",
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
  "capacity_shortfalls": [ { "product_id": 55, "required": 300, "available": 200 } ],
  "normal_days": 7,
  "vip_days": 3,
  "material_ready_date": "1405/08/01",
  "production_ready_date": "1405/08/05",
  "earliest_date": "1405/08/05",
  "over_horizon": false,
  "unavailable_reason": null
}
```

Totals block: `items_subtotal`, `vip_amount`, `sale_method_amount`, `tax_amount`,
`total`, `advance_amount`, `remaining_amount`, `complete`.

### Frontend rules

Block checkout (and show a message) when any of these is set:

| Flag | Message |
|---|---|
| `below_moq` | quantity is below the required MOQ |
| `missing_pricing` | a product has no sale price |
| `exceeds_capacity` | supplier capacity exceeded (see `capacity_shortfalls`) |
| `missing_lead_time` | no supplier tier supports the quantity |
| `missing_process_time` | the bundle has no `assemble_time` |
| `over_horizon` + `unavailable_reason = "no_slots"` | **no production slots** (admin must open shifts) |
| `over_horizon` + `unavailable_reason = "capacity_exhausted"` | production capacity is full within the horizon |

`unavailable_reason` is `null` when a date was produced. When `over_horizon` is
true, `production_ready_date` / `earliest_date` are `null`.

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
orders to suppliers · material-delivery gating beyond main-warehouse stock.

## 11. Routes

All under `/admin`, `auth:admin-api`, gated by `production.*` permissions.

| Method | Path | Purpose |
|---|---|---|
| GET | `/admin/production/config` | shift windows + capacity rates (see §12) |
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
| POST | `/admin/supply-orders/{supplyOrder}/deliver` | mark delivered (receipts stock) |
| GET/POST | `/admin/production-slots` | list / open a shift |
| PUT | `/admin/production-slots/{productionSlot}` | update headcount/status |
| GET | `/admin/production-batches` | list |
| GET | `/admin/production-batches/{productionBatch}` | show |
| POST | `/admin/production-batches/{productionBatch}/line` | assign production line |
| POST | `/admin/production-batches/{productionBatch}/stop` | stop (releases capacity) |
| POST | `/admin/production-batches/{productionBatch}/split` | split done vs remainder |
| POST | `/admin/production-batches/{productionBatch}/scrap` | report missing/scrap |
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
- `auto_fill_rate` / `critical_rate` explain the 70/30 split; `horizon_days` is the
  preview lookahead; `buffer_days` is the process/buffer gap added after
  `material_ready_date` before production starts.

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
| `critical_capacity` | reserved 30% (manual/admin batches only) |
| `auto_ceiling` | 70% auto batches may consume |
| `consumed_capacity` | Σ of the slot's batches' `capacity_minutes` |
| `remaining_capacity` | `total_capacity − consumed_capacity` |
| `batches_count` | number of batches in the slot |

### 14.5 Notes

- Unique per (`date`, `shift`) — opening the same shift twice returns a validation error.
- Past dates are rejected: `POST` requires `date ≥ today`; `PUT` rejects editing a slot whose date is before today.
- `status` gates scheduling: only `open` slots are used by auto-fill and the preview.
- Capacity is employee-minutes; a batch consumes `assemble_time × quantity`.
- `consumed_capacity` is maintained by the production actions (schedule / stop / split / cancel).

## 15. Warehouses — API contract

Base: `/admin/warehouses` · `auth:admin-api` · permission `production.warehouses.view`
(read) / `production.warehouses.manage` (write).

### 15.1 CRUD

`GET /admin/warehouses?per_page=15` → paginated `WarehouseResource`:

```json
{
  "data": [
    { "id": 1, "name": "انبار مرکزی", "address": "تهران", "is_main": true, "is_active": true,
      "stock_count": 12, "users_count": 3, "created_at": "...", "updated_at": "..." }
  ],
  "links": { "...": "..." },
  "meta": { "...": "..." }
}
```

`GET /admin/warehouses/{warehouse}` → `{ "data": { "warehouse": { ... } } }`

`POST /admin/warehouses` · `{ "name", "address", "is_main", "is_active" }` → `{ "data": { "warehouse": { ... } } }`
- `address` is optional; `is_main`/`is_active` default to `false`/`true`.
- Setting `is_main = true` clears the flag on any other warehouse.

`PUT /admin/warehouses/{warehouse}` · `{ "name", "address", "is_active" }` → `{ "data": { "warehouse": { ... } } }`

`DELETE /admin/warehouses/{warehouse}` → `{ "data": { "message": "..." } }`
- `409 main_warehouse` — the main warehouse cannot be deleted.
- `409 warehouse_in_use` — the warehouse has stock or supply orders.

### 15.2 Warehouse users (assigned admins)

A warehouse user is an **existing admin** assigned to the warehouse (pivot
`warehouse_admin`). There is no free-form name/phone — admins are managed in the
admin module, so there is **no `PUT`** here.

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

Base: `/admin/supply-orders` · `auth:admin-api` · permission
`production.supply-orders.view` (read) / `production.supply-orders.manage` (write).

### 16.1 Automatic vs manual

- **Automatic:** when an invoice reaches `finance_approved`, `ScheduleProductionAction`
  reserves main-warehouse stock and creates **one supply order per component (product)**.
  The ordered quantity is the stock **shortfall**; a component fully covered by stock
  still gets an order (quantity 0) so its design/approval flags exist for the supplier.
  Components come from the invoice item (materialized when the pre-invoice was created).
- **Manual:** `POST /admin/supply-orders` creates one order per item in the payload
  (each order is one product).

### 16.2 Create

`POST /admin/supply-orders`

```json
{ "supplier_id": 3, "warehouse_id": 1, "items": [ { "product_id": 12, "quantity": 100 } ] }
```

- `supplier_id` — required.
- `warehouse_id` — **optional**; defaults to the **main** warehouse. (Only the main
  warehouse exists for now, so it is effectively always main.)
- `items[]` — `product_id` + `quantity` (≥ 1).

On create, each item's supplier `used_capacity += quantity`.

Response `{ "data": { "supply_order": { ... } } }`.

### 16.3 Deliver

`POST /admin/supply-orders/{supplyOrder}/deliver`

- **Full delivery:** send no body → every remaining item is delivered.
- **Partial delivery:** send per-item quantities:

```json
{ "items": [ { "id": 9, "delivered_quantity": 40 } ] }
```

`delivered_quantity` is the **cumulative** total delivered so far for that item
(**not** the delta of this call). Example: item quantity 100, first call
`delivered_quantity: 40` → 40 received; second call `delivered_quantity: 100` →
the remaining 60 received. `items[].id` is an **`invoice_item_components` id**.

Each delivery receipts stock into the warehouse and releases the supplier's
`used_capacity`. The order becomes `delivered` only when **all** items are fully
delivered; otherwise it stays `ordered`.

### 16.4 List

`GET /admin/supply-orders?status&supplier_id&warehouse_id&invoice_id&per_page`

| Query | Notes |
|---|---|
| `status` | `draft` \| `ordered` \| `delivered` \| `cancelled` |
| `supplier_id` | filter by supplier |
| `warehouse_id` | filter by warehouse |
| `invoice_id` | filter by the invoice that generated it |
| `per_page` | default 15 |

`GET /admin/supply-orders/{supplyOrder}` → `{ "data": { "supply_order": { ... } } }`.

**List/show shape:**

```json
{
  "id": 4,
  "supplier_id": 3,
  "supplier": { "id": 3, "name": "تأمین‌کننده نمونه" },
  "warehouse_id": 1,
  "warehouse": { "id": 1, "name": "انبار مرکزی" },
  "invoice_id": 88,
  "status": "ordered",
  "status_label": "سفارش شده",
  "ordered_at": "1405/07/28 13:05",
  "delivered_at": null,
  "items_count": 2,
  "items": [
    {
      "id": 9, "supply_order_id": 4, "product_id": 12,
      "product": { "id": 12, "name": "ماگ چاپی - مشکی" },
      "quantity": 100, "ordered_quantity": 100, "delivered_quantity": 40,
      "is_bom": true, "is_branding": false, "is_custom_print": true, "is_cloud": true,
      "kinds": ["bom", "custom_print", "cloud"],
      "design_sync_needed": true, "design_review_needed": false,
      "supplier_design_approved": null, "supplier_approved": false,
      "snapshots": { "files": [ ... ], "branding": { ... } }
    }
  ],
  "created_at": "1405/07/28 13:05"
}
```

- The **list** includes `supplier`, `warehouse`, `status_label`, `items_count`
  (and `items` too, since it is eager-loaded).
- The **show** includes the full `items` (components — see `InvoiceItemComponentResource`).

### 16.4b Cartable metrics & specs grid

`GET /admin/supply-orders` → `meta.metrics` (supply orders only):

```json
{ "new": 30, "in_progress": 5, "awaiting_supplier": 7, "completed": 25 }
```

- `new` — buying stage pending
- `in_progress` — buying stage in progress
- `awaiting_supplier` — buying done, not yet settled
- `completed` — final settlement done

Each `items[]` row also carries the specs grid:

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
- The detail is **per order** — iterate `items[]` (one card per component).

The **list row** also carries `products` (distinct product names) and `total_quantity`
(Σ `ordered_quantity`). The `supplier` block carries the prefilled bank details:
`legal_name`, `national_id`, `account_holder`, `account_number`, `card_number`, `sheba_number`.

### 16.5 Supplier approval (two steps)
Each component is approved by the supplier in up to two steps. Only lines with
`design_sync_needed = true` go through step 1.

`POST /admin/supply-orders/{supplyOrder}/components/{component}/design-approve`
(step 1 — design files)

```json
{ "approved": true, "rejection_reason_id": null, "notes": null }
```

- `approved = true` → `supplier_design_approved = true`.
- `approved = false` → `supplier_design_approved = false`, **`design_review_needed = true`**
  (the row goes back to the design team), and the latest rejection is stored with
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
| تایید فایل‌های چاپ (conditional) | components with `design_sync_needed = true` → `.../components/{c}/design-approve` (§16.5) |
| امکان خرید | `.../components/{c}/approve` (§16.5) |
| تسویه و اعتبار | `PUT /admin/supply-orders/{order}` (§16.7) |
| review / publish | `POST /admin/supply-orders/{order}/stages/buying` `{ "status": "done" }` |

Rejection contexts: `supply_order_design` (file sub-step) and `supply_order`
(feasibility). Fetch the reason list from `GET /admin/rejection-reasons?context=…`.
The mockup header «۴ از ۷» is stale — use `stages_progress.total` (5).

`warehouse_approval`, `invoice_upload` and `final_settlement` have no UI yet;
they advance with the generic stages endpoint.

`POST /admin/supply-orders/{supplyOrder}/stages/{stage}` — body
`{ "status": "done", "notes": null }`. `{stage}` is a stage key. Returns the
refreshed `supply_order`. `deliver` marks `warehouse_delivery` done automatically.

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
  "check_national_id": "14009876543",
  "check_due_date": "1405/02/12",
  "check_description": "خرید کالای ماگ حرارتی مشکی",
  "invoice_media_id": 91
}
```

- `settlement_method` — `cash` | `credit`.
- `invoice_type` — `official` | `unofficial`.
- `payment_execution` — `bank_transfer` | `check`.
- `check_due_date` — Jalali `Y/m/d`.
- `invoice_media_id` — a `media` id (uploaded purchase invoice); returned as
  `invoice_media { id, url, file_name }`.

**Computed client-side (stored as sent):**
- `net_total` = Σ(`net_need` × `claimed_price`) over the order's items.
- `tax_amount` = `net_total` × **10%** when `invoice_type = official` (matches
  `config('pricing.pre_invoice_tax_rate')`), else `0`.
- `final_amount` = `net_total` + `tax_amount`.
- `requested_amount` — an input for `cash` / `bank_transfer` / `check`; for `credit`
  it equals `final_amount` (read-only).
- **`credit`** settlement has **no** `payment_execution` / invoice upload — only the
  settlement fields + requested amount.

Returns `{ "data": { "supply_order": { ... } } }`.

### 16.8 Nav placement

Supply orders are **purchase orders to suppliers**, so put them under **«تامین»**
(supply/procurement), next to suppliers and inquiries — not under «انبار». The
warehouse section keeps stock/items; supply orders are the procurement side that
feeds it.

### 16.9 Supplier request & finance payments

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
are **snapshotted** on the request. The request starts `pending`.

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





