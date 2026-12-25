# 26 - Operation decisions & delays

- Flow ID: `production.operation-decisions`
- Status: draft
- Audience: Admin frontend (operations team, warehouse, production)
- Base path: `/admin`
- Auth: `auth:admin-api`
- Permissions:
  - `operation-decisions.view` (list decisions, operation shifts)
  - `operation-decisions.manage` (control-1/2/3 decisions)

## Purpose

When a control finds missing, damaged, or rejected items, the operations team
records one **operation decision** per control event. The decision covers two
parts:

1. **Supply** — cover the delayed quantity from unreserved warehouse stock first,
   then from a systematic supplier (same supplier or a new one).
2. **Production shift** — schedule the delayed production quantity on a slot.

The decision creates the delayed supply order(s) and/or delayed batch, and the
invoice gets a delay badge. Delivery is blocked while any delayed supply order or
delayed batch is still open.

## Controls

| Control | Source | Trigger | Delay cause |
|---|---|---|---|
| Control-1 | `supply_order` | Warehouse approval with `accepted_with_issues` or `rejected` | `supply` |
| Control-2 | `production_batch` | Warehouse receipt of batch items with missing/damaged | `warehouse` |
| Control-3 | `production_batch` | Production scrap reported during/after production | `production` |

`delay_cause` is **derived from the control/source** (supply order → `supply`,
warehouse receipt → `warehouse`, production scrap → `production`). It is not a
separate user choice. The invoice badge uses the earliest cause across open
delays (`supply` → `warehouse` → `production`).

## Rules

- One decision per control event (one supply order at control-1, one batch at
  control-2/3).
- The control event **auto-creates a pending decision** in
  `/admin/operation-decisions` (`status = pending`, `decided_at = null`). The
  operations team completes it via the operation-decision endpoint.
- A decision is only allowed when the source is actually delayed:
  - supply order: `warehouse_status` is `accepted_with_issues` or `rejected`.
  - production batch: it has scraps or a delayed replacement batch.
- `rejected` at control-1 is treated as **all delivered quantity missing**.
- The delayed quantity defaults to the source's missing + damaged quantity
  (supply order) or the delayed batch quantity / scrap sum (batch).
- Stock coverage depends on the supplier decision:
  - **same supplier**: unreserved warehouse stock is **ignored**; the whole
    delayed quantity becomes a complementary supply order.
  - **new supplier**: unreserved warehouse stock is consumed first; only the
    uncovered quantity becomes a complementary supply order.
- There is no "no supply" option.
- The only decision is the supplier: **same** or **new**.
- The expected delivery date is **systematic**: it is computed from the chosen
  supplier's systematic lead time, not selected by the client.
- The chosen supplier must be **systematic** for the product: a `SupplierQuote`
  with a price, a future `price_ttl`, and a lead time with `normal_days`.
  `PriceInquiryQuote` (24h manual inquiry) does **not** count.
- The delayed supply order is linked to its parent (`parent_supply_order_id`) and
  flagged `is_delayed = true`.
- The delayed batch is flagged `is_delayed = true` and linked to the original
  batch's scrap request (`replacement_batch_id`).
- **Auto-split:** the chosen `production_slot_id` is the **starting shift**. The
  server fills that shift to 100% of its `operation_available_capacity`
  (including the critical reserve), then continues with the following eligible
  shifts (date, then shift) until the whole delayed quantity is covered. One
  delayed batch is created per shift. If the total capacity of the starting
  shift and the following eligible shifts is insufficient, the decision returns
  `422` with a `production_slot_id` error.
- The invoice badge is recomputed after every decision and after every delayed
  supply order / batch completes.

### Order production release & re-split (control-1)

The production allocation is handled in two separate steps:

1. **At the shortfall (warehouse approval).** As soon as the warehouse records
   `accepted_with_issues` or `rejected`, the order's **total blocked units** are
   computed as the largest shortfall across the invoice item's components,
   expressed in bundle units (`ceil((missing + damaged) / per_unit)`). Those
   units are released from the original (auto) batches **LIFO: last filled,
   first released**. The released minutes are returned to their slots. No
   delayed batch is created yet.
2. **At the decision.** The operation decision **reserves** the delayed
   production on the chosen shift and the following eligible shifts: the
   previous delayed batches (if any) are discarded when they have not started,
   and new delayed batches are created for the total blocked units, filling each
   shift to 100% of its `operation_available_capacity` before moving to the next
   one. It does not reduce the original batches again.

This keeps the order's total production time constant. A second decision for a
different product **tops up** the first one: only the delta between the new
total blocked units and the units already released is released from the
original batches.

**Second decision rules:**

- Only the delayed batches of the **current invoice item** are discarded and
  re-created. Other invoice items' delayed batches are left untouched.
- Discarded batches are kept as `cancelled` (not deleted) so the previous
  decision keeps its `delayed_batch_id` / `delayed_batches` link.
- Slot capacity is computed **excluding** the batches that are about to be
  discarded, so a second decision can reuse their capacity.
- Started batches are never discarded.

Only batches that have not started production are touched. Started batches are
left untouched: their production is already committed.

## Schema

- `operation_decisions` — `id`, `invoice_id`, `source_type`, `source_id`,
  `delay_cause`, `delayed_quantity`, `supply_decision`, `supplier_id`,
  `production_slot_id`, `delayed_supply_order_id`, `delayed_batch_id`, `notes`,
  `decided_by`, `decided_at`, timestamps.
- `operation_decision_supply_order` — pivot linking a decision to its delayed
  supply orders.
- `invoices` — `is_delayed`, `delayed_delivery_date`, `delay_cause`.
- `supply_orders` — `parent_supply_order_id`, `is_delayed`.
- `production_batches` — `is_delayed`.

## 1. List decisions

`GET /admin/operation-decisions`

Query params:

| Param | Notes |
|---|---|
| `invoice_id` | Filter by invoice |
| `delay_cause` | `supply` \| `warehouse` \| `production` |
| `status` | `pending` \| `completed` |
| `per_page` | Default `20` |

The list includes both pending decisions (auto-created at the control event) and
completed decisions. Use `status=pending` for the operations queue.

- `supply_decision` is `same` / `new` once decided; pending decisions carry
  `none` (no decision yet).

Response: paginated `OperationDecisionResource` collection.

```json
{
  "data": [
    {
      "id": 1,
      "status": "pending",
      "status_label": "...",
      "invoice_id": 12,
      "source_type": "App\\Models\\SupplyOrder",
      "source_id": 34,
      "delay_cause": "supply",
      "delay_cause_label": "...",
      "delayed_quantity": 20,
      "supply_decision": "same",
      "supplier_id": 5,
      "supplier": { "id": 5, "name": "..." },
      "production_slot_id": 7,
      "production_slot": {
        "id": 7,
        "date": "1405/03/12",
        "shift": "morning",
        "shift_label": "..."
      },
      "delayed_supply_order_id": 88,
      "delayed_supply_orders": [
        {
          "id": 88,
          "supplier_id": 5,
          "status": "ordered",
          "status_label": "...",
          "expected_date": "1405/03/20",
          "is_delayed": true
        }
      ],
      "delayed_batch_id": null,
      "delayed_batch": null,
      "notes": null,
      "decided_by": 3,
      "decided_at": "1405/03/12 10:30",
      "created_at": "1405/03/12 10:30"
    }
  ],
  "meta": { "...": "..." }
}
```

### 1a. Status stats

`GET /admin/operation-decisions/stats`

Permission: `operation-decisions.view`.

```json
{
  "data": {
    "total": 12,
    "pending": 4,
    "completed": 8
  }
}
```

- `pending` = decisions with `decided_at = null`; `completed` = the rest.

## 1b. Systematic suppliers for the picker

`GET /admin/products/{product}/systematic-suppliers`

Returns the latest systematic quote per supplier for the product. Use this to
populate the supplier picker in the operation-decision form; do not show all
suppliers.

```json
{
  "data": [
    {
      "supplier_id": 5,
      "supplier": { "id": 5, "name": "...", "legal_name": "..." },
      "offered_price": 120000,
      "offered_price_dollar": 2.4,
      "price_ttl": "1405/04/01 10:00",
      "normal_days": 7,
      "max_capacity": 1000,
      "used_capacity": 250,
      "available_capacity": 750,
      "lead_times": [
        { "max_quantity": 1000, "normal_days": 7, "vip_days": 3 }
      ]
    }
  ]
}
```

- Only suppliers with a price, a future `price_ttl`, and a `normal_days` tier
  are returned.
- Manual 24h price inquiries are excluded.
- `available_capacity` is `max_capacity - used_capacity`; `null` means unlimited.
  Disable suppliers whose `available_capacity` is smaller than the delayed
  quantity.
- The backend still validates the chosen supplier and returns `422` if it is not
  systematic or does not have enough available capacity.
- Pass `?exclude_supplier_id={id}` to exclude the current supplier from the
  picker. The operation decision uses this endpoint to choose **another**
  supplier, so the current supplier is meaningless there.

## 1c. Supply order labels

Every supply order carries a `label` used for filtering:

| Label | Meaning |
|---|---|
| `normal` | Regular order created by the normal flow. |
| `delayed` | The original order the admin marked as delayed. |
| `complementary` | Created by an operation decision to complete a delayed order. |

- `label` and `label_label` are exposed in `SupplyOrderResource`.
- Filter the list with `GET /admin/supply-orders?label=normal|delayed|complementary`.
- A complementary order always has `parent_supply_order_id` set and
  `is_delayed = true`.

## 2. Control-1 decision (supply order)

`POST /admin/supply-orders/{supplyOrder}/operation-decision`

```json
{
  "supply_decision": "same",
  "supplier_id": null,
  "production_slot_id": 7,
  "notes": "..."
}
```

- `supply_decision`:
  - `same` - use the supply order's supplier. It must be systematic.
  - `new` - use `supplier_id`. It must be systematic.
- `delayed_quantity` is **systematic** and not sent by the frontend. The backend
  computes it as `missing_quantity + damaged_quantity` (or the delivered quantity
  for a rejected order).
- The chosen supplier must have enough available capacity
  (`max_capacity - used_capacity`) for the delayed quantity. Otherwise `422`.
- `production_slot_id` is **required** and is the **starting shift**. The slot
  date must be on/after the material ready date + buffer
  (`config('production.buffer_days')`). **Exception:** a slot that held one of
  the order's original (auto) batches is allowed even when it is before the new
  material ready date; the delayed batch waits for warehouse receipt before it
  can start. Otherwise `422`.
- Stock coverage runs first: unreserved stock is reserved, and only the
  uncovered quantity creates a delayed supply order.
- The expected date is computed from the supplier's lead time.
- The source supply order is flagged `is_delayed = true`.
- The decision **reserves** the delayed production starting at the chosen shift
  (see "Order production release & re-split" above): the previous delayed
  batches are discarded if not started, and new delayed batches are created for
  the total blocked units. Each shift is filled to 100% of its
  `operation_available_capacity` (including the critical reserve) before the next
  eligible shift is used. If the total capacity is insufficient, `422`. The
  original batches were already reduced **LIFO** at the warehouse shortfall. A
  second decision for another product tops up the first one instead of adding
  duplicate batches.
- The invoice badge is recomputed.
- The chosen shift also updates the order's delivery date: the source supply
  order and the complementary order get
  `expected_date = delayed_delivery_date`
  (`max(supply_lead_time, production_shift_date) + buffer_days`), so the
  supplier's delivery-date selector (`promised_delivery_date` bounded by
  `expected_date`) reflects the new date.
- When the invoice's `delayed_delivery_date` changes, the order's negotiator
  (the invoice lead's admin, falling back to the invoice creator) and every
  active super-negotiator (`sales.leads.super-negotiator`) receive
  `SupplyOrderDeliveryDateChangedNotification` (see `docs/notifications.md`).

Response:

```json
{ "data": { "operation_decision": { "...": "..." } } }
```

### Finance handling for delayed orders

When the decision is `new` (another supplier), the finance side depends on the
parent order's settlement method:

| Mode | Behavior |
|---|---|
| `credit` | **Systematic.** The missing part of the delayed order reduces the payment request amount proportionally by quantity. No extra route. |
| `cash` | **Manual.** Use the dedicated delayed-receipt route below to upload a new receipt and replace the total amount. |

The new complementary order behaves like a normal order when the supplier is
**new** (amounts are not free). When the supplier is **same**, the complementary
order is free (zero amounts) and **skips the finance stages entirely**:
`invoice_upload` and `final_settlement` are auto-marked `done`, and
`requires_finance_approval = false` so the buying stage completes without a
payment request. The supplier still fulfils the order (buying → warehouse
delivery → warehouse approval).

For a **same-supplier** complementary order the `buying` stage is **auto-approved**
(`done`) on creation: there is nothing to buy, so the order starts at
`warehouse_delivery`. The frontend should not show a buying action for it.

### Rejected same-supplier complementary order

If the supplier later rejects the same-supplier complementary order
("couldn't supply"):

- The parent order's `requested_amount` / `document_amount` are reduced by the
  **system value** of the undelivered quantity:
  `system_amount / ordered_quantity × undelivered_quantity`.
- A supplier credit is created for the **paid value** of the undelivered
  quantity: `paid_amount / ordered_quantity × undelivered_quantity`.
- The credit is idempotent per complementary order
  (`source_supply_order_id = complementary order id`).
- If nothing was paid, only the parent payable is reduced (no credit).

## 2b. Cash-mode delayed receipt

`POST /admin/supply-orders/{supplyOrder}/delayed-receipt`

Guarded to **delayed** orders only (not complementary, not normal) and only for
`settlement_method = cash`.

```json
{
  "receipt_media_id": 12,
  "document_amount": 850000,
  "requested_amount": 850000
}
```

- `receipt_media_id`: required, exists in `media`.
- `document_amount`: required, numeric, min 0.
- `requested_amount`: nullable, numeric, min 0.
- Replaces the previous total amount on the delayed order.
- Returns `422` when the order is not `delayed` or not `cash`.

## 2c. Operation shifts

`GET /admin/supply-orders/{supplyOrder}/operation-shifts?supply_decision=same|new&supplier_id={id}`

`GET /admin/production-batches/{productionBatch}/operation-shifts?supply_decision=same|new&supplier_id={id}`

Returns the shifts that fit the material ready date plus the configured buffer,
**plus the order's original slots that now hold released capacity**, and the
total minutes the complementary order needs. The original slots are returned
even when their date is before the new material ready date because the delayed
batch stays `waiting_for_warehouse_receipt` until the missing material arrives.

```json
{
  "data": {
    "material_ready_date": "1405/03/10",
    "earliest_shift_date": "1405/03/11",
    "total_minutes": 200,
    "dates": [
      {
        "date": "1405/03/11",
        "shifts": [
          {
            "id": 7,
            "date": "1405/03/11",
            "shift": "morning",
            "shift_label": "...",
            "is_original_slot": false,
            "total_capacity": 480,
            "critical_capacity": 144,
            "auto_ceiling": 336,
            "manual_ceiling": 480,
            "auto_consumed_capacity": 336,
            "manual_consumed_capacity": 0,
            "auto_remaining_capacity": 0,
            "remaining_capacity": 144,
            "operation_available_capacity": 144,
            "available_capacity": 144,
            "required_minutes": 80
          }
        ]
      }
    ],
    "shifts": [
      {
        "id": 7,
        "date": "1405/03/11",
        "shift": "morning",
        "shift_label": "...",
        "is_original_slot": false,
        "total_capacity": 480,
        "critical_capacity": 144,
        "auto_ceiling": 336,
        "manual_ceiling": 480,
        "auto_consumed_capacity": 336,
        "manual_consumed_capacity": 0,
        "auto_remaining_capacity": 0,
        "remaining_capacity": 144,
        "operation_available_capacity": 144,
        "available_capacity": 144,
        "required_minutes": 80
      }
    ]
  }
}
```

- All dates are **Jalali** (`Y/m/d`), matching the rest of the admin API.
- `material_ready_date` = today + the chosen supplier's systematic lead time.
  The same calculation applies to the current and another supplier.
- `earliest_shift_date` = `material_ready_date + buffer_days`.
- `total_minutes` = the order's total blocked bundle units x `assemble_time`.
  Example: 20 units x 10 min = 200 minutes. The blocked units are the same
  number that was released from the original batches at the shortfall.
- All shifts with `operationAvailableCapacity() > 0` are returned. The chosen
  shift is the **starting shift**; the server auto-splits the delayed quantity
  across it and the following eligible shifts. `operationAvailableCapacity()`
  includes the **whole critical (30%) reserve**, so a shift whose auto (sale)
  portion is full still appears. All shifts on a date with free capacity are
  returned; a full first shift does not hide the second shift of the same date.
- For a supply-order source the endpoint first runs the idempotent release of
  any outstanding shortfall (LIFO), so the selector sees the freed capacity even
  for shortfalls recorded before the release step existed.
- Each shift carries `is_original_slot` (it held the order's original auto
  batch). Original slots are selectable even when their date is before
  `earliest_shift_date`.
- Each shift carries the capacity breakdown so the frontend does not need to
  guess: `total_capacity`, `critical_capacity`, `auto_ceiling`,
  `manual_ceiling`, `auto_consumed_capacity`, `manual_consumed_capacity`,
  `auto_remaining_capacity`, `remaining_capacity`,
  `operation_available_capacity` (alias `available_capacity`), and
  `required_minutes`.
- `dates` groups the shifts by date for the modal's **date dropdown first,
  shift dropdown second** flow. `shifts` is the flat list kept for backward
  compatibility.
- **Modal behavior:** render a date dropdown from `dates[].date`. When a date is
  selected, render the shift dropdown from that date's `shifts`. When no date is
  selected, the shift dropdown is **empty and disabled**. The backend still
  validates the chosen slot on submit.

## 3. Control-2/3 decision (production batch)

`POST /admin/production-batches/{productionBatch}/operation-decision`

```json
{
  "supply_decision": "new",
  "production_slot_id": 7,
  "suppliers": [
    { "component_id": 101, "supplier_id": 5 },
    { "component_id": 102, "supplier_id": 6 }
  ],
  "notes": "..."
}
```

- `supply_decision`:
  - `same` - use each product's parent supply order supplier. It must be
    systematic.
  - `new` - use `suppliers[]` per product. Each supplier must be systematic.
- **Product-scoped, not bundle-scoped.** Missing/scrap quantities are grouped by
  `product_id`, so a bundle with several components sharing the same product
  produces **one supply order per product**, not one per component. The
  `suppliers[]` rows still use `component_id` to identify the product, but the
  backend groups by product.
- `suppliers[]` is required for `new` when the batch has multiple missing
  products. Each row needs `component_id` and `supplier_id`.
- `delayed_quantity` is **systematic** and not sent by the frontend. The backend
  computes it as the delayed batch quantity or the scrap sum.
- Each chosen supplier must have enough available capacity for its product's
  delayed quantity. Otherwise `422`.
- The delayed batch is scheduled on `production_slot_id` when provided. The slot
  capacity is checked **and** the slot date must be on/after the latest product
  material ready date + buffer. Otherwise `422`.
- Stock coverage depends on the supplier decision:
  - **same supplier**: unreserved warehouse stock is **ignored**; the whole
    delayed quantity becomes a complementary supply order.
  - **new supplier**: unreserved warehouse stock is consumed first; only the
    uncovered quantity becomes a complementary supply order.
- The expected date is computed per product from the supplier's lead time.
- The source batch and the delayed batch are flagged `is_delayed = true`.
- The invoice badge is recomputed.

Response:

```json
{ "data": { "operation_decision": { "...": "..." } } }
```

## 4. Validation

`StoreOperationDecisionRequest`:

| Field | Rules |
|---|---|
| `supply_decision` | required, `same` \| `new` |
| `supplier_id` | nullable, exists in `suppliers` |
| `suppliers` | nullable array |
| `suppliers.*.component_id` | required with `suppliers`, exists in `invoice_item_components` |
| `suppliers.*.supplier_id` | required with `suppliers`, exists in `suppliers` |
| `production_slot_id` | nullable, exists in `production_slots` |
| `notes` | nullable string |

`delay_cause`, `delayed_quantity`, and `expected_date` are **not** request
fields: the cause is derived from the source, the delayed quantity is computed
from the source, and the expected date is computed from the supplier's lead
time.

Action-level checks:

- Source must be delayed (see Rules).
- The computed `delayed_quantity` must be > 0.
- Supplier must be systematic for the product.
- Supplier must have enough available capacity (`max_capacity - used_capacity`)
  for the delayed quantity.
- Slot capacity must be sufficient when a slot is provided.
- Slot date must be on/after the material ready date + buffer when a slot is
  provided. A supply-order decision may also use one of the order's original
  slots (released capacity) even if it is before the material ready date.

## 5. Capacity for the production shift

`ProductionSlot::operationAvailableCapacity()`:

```
autoConsumed       = Σ capacity_minutes of auto batches on the slot
manualConsumed     = Σ capacity_minutes of manual (delayed) batches on the slot
operationAvailable = max(0, total_capacity - autoConsumed - manualConsumed)
```

- `critical_capacity` is the **30% safety reserve** (`total_capacity × 0.30`).
  The operation decision may use the **whole critical reserve**, not only 30% of
  it. When the auto (sale) portion is full, the available minutes equal
  `critical_capacity`.
- `manual_ceiling` is the whole slot (`total_capacity`).
- Manual (delayed) batches already placed on the slot consume from the pool, so
  repeated decisions cannot overfill the same shift.
- **Auto-split:** the server fills the starting shift to 100% of
  `operationAvailableCapacity()`, then continues with the following eligible
  shifts until the whole delayed quantity is covered. It rejects the decision
  with `422` when the total capacity of the starting shift and the following
  eligible shifts is insufficient.
- `consumed_capacity` is kept in sync with the batches on every create / split /
  release / discard path, so `remainingCapacity()` and
  `operationAvailableCapacity()` agree.

## 6. Invoice badge & delivery gating

### Invoice fields

`PreInvoiceResource` exposes:

| Field | Notes |
|---|---|
| `is_delayed` | boolean |
| `delayed_delivery_date` | Jalali date |
| `delay_cause` | `supply` \| `warehouse` \| `production` |
| `delay_cause_label` | localized label |

### Badge recomputation

`SyncInvoiceDelayAction` runs after every decision and after every delayed supply
order / batch completes:

- Open delayed supply orders: `is_delayed = true` and `status != delivered`.
- Open delayed batches: `is_delayed = true` and status not `completed` /
  `cancelled`.
- If none are open, the badge is cleared.
- Otherwise the invoice is delayed with the earliest cause and the latest
  calculated delivery date.

### Delayed delivery date

`DelayedDeliveryDateCalculator`:

```
max(supply_lead_time, production_shift_date) + buffer_days
```

- `supply_lead_time` comes from the chosen supplier's systematic quote
  (`normal_days` for the quantity tier).
- `buffer_days` comes from `config('production.buffer_days')`.
- The same date is stored as `expected_date` on the source supply order and the
  complementary order, so the supplier's delivery-date selector is bounded by
  the new date.

### Delivery gate

`DelayedOrderGate` blocks delivery while any delayed supply order or delayed
batch is still open. It is used by:

- `DeliverOrderToCustomerAction`
- `SyncInvoiceStageAction`

So an invoice cannot move to `ready_for_delivery` or be delivered while a
delayed supply order or delayed batch is incomplete. The API returns `422` with
a message when blocked.

### Badge placement

| Entity | Badge |
|---|---|
| Invoice / order | `is_delayed` + `delayed_delivery_date` + `delay_cause` |
| Supply order | `is_delayed` only |
| Production batch | `is_delayed` only |

### Warehouse approval discrepancy badge

When the warehouse records a receipt with `accepted_with_issues` or `rejected`,
the `warehouse_approval` stage is **marked `done`** (not stuck `in_progress`).
The discrepancy is surfaced as a badge on the supply order:

- `has_discrepancy = true` on the order.
- The `warehouse_approval` stage state includes `badge = "مغایرت"`.
- The frontend should show the "مغایرت" badge on the supply order and its
  `warehouse_approval` stage, and still allow the operation decision to resolve
  the delayed quantity.

## 7. Frontend guidance

### Where to show the badge

- Invoice list and detail: full badge with date and cause.
- Supply order list and detail: `is_delayed` badge only.
- Production batch list and detail: `is_delayed` badge only.
- Delivery screen: show the invoice badge and block the deliver button while
  `is_delayed` is true.

### Decision form

- The control event creates a **pending** decision. Open it from the list
  (`status=pending`) and prefill the source and delayed quantity from the
  pending row.
- `supply_decision` radio: **same supplier** / **new supplier**. There is no
  "no supply" option; stock coverage is automatic.
- Supplier picker: call
  `GET /admin/products/{product}/systematic-suppliers` and show only those
  suppliers. Do not show all suppliers. The backend returns `422` if the chosen
  supplier is not systematic or does not have enough available capacity for the
  delayed quantity. Use the supplier's `available_capacity` to disable suppliers
  whose cap is too small.
- Do not render an expected-date field; the backend computes it from the
  supplier's lead time.
- Production slot picker: split it into a **date dropdown first, then a shift
  dropdown**. Populate the date dropdown from `dates[].date`. When a date is
  selected, populate the shift dropdown from that date's `shifts`. When no date
  is selected, the shift dropdown is **empty and disabled**. Show slots with
  `operation_available_capacity > 0` and either a date on/after the material
  ready date + buffer **or** `is_original_slot = true` (released capacity). The
  chosen shift is the **starting shift**; the backend auto-splits the delayed
  quantity across it and the following eligible shifts. The backend returns
  `422` if the total capacity is insufficient, or if the date is too early and
  the slot is not an original slot.
- The decision response exposes `delayed_batches[]` (one per shift). Show the
  split result after submit so the operator sees where the delayed production
  landed.
- For batch decisions with multiple missing products, render one supplier row
  per product and send `suppliers[]`. The backend groups by product, so a bundle
  with several components sharing the same product produces one supply order.
- Use `GET /admin/supply-orders/{order}/operation-shifts` or
  `GET /admin/production-batches/{batch}/operation-shifts` to populate the day
  and shift selectors. Show `total_minutes` so the operator knows the time the
  complementary order needs.
- For cash-mode delayed orders, use
  `POST /admin/supply-orders/{order}/delayed-receipt` to upload the new receipt
  and replace the total amount. For credit mode, the backend adjusts the payment
  request automatically. For cash mode re-sourced to a **new supplier**, any
  paid money above the parent's effective invoice amount becomes an open
  supplier credit (the supplier owes us the overpayment).

### After submit

- The pending row becomes `completed` (`status`, `decided_at`).
- Refresh the invoice badge (`is_delayed`, `delayed_delivery_date`,
  `delay_cause`).
- Refresh the source supply order / batch `is_delayed`.
- Refresh the operation decisions list.

## 8. Errors

| HTTP | When |
|---|---|
| 401 | Missing/invalid admin token |
| 403 | Missing permission |
| 404 | Source not found |
| 422 | Source not delayed, invalid supplier, supplier not systematic, supplier capacity insufficient, slot capacity exceeded, slot date before material ready + buffer (unless the slot is one of the order's original slots), delayed quantity <= 0 |

## 9. Current code gaps

- The list endpoint only filters by `invoice_id` and `delay_cause`; there is no
  `source_type` / `source_id` filter.
- `decided_by` is exposed as an ID only (no admin relation).
- Operation decisions are not embedded in the invoice / supply order / batch
  resources; use the standalone list endpoint.

## 10. Confirmed decisions

1. A supplier is systematic when it has a `SupplierQuote` with a price, a future
   `price_ttl`, and a lead time with `normal_days`. `PriceInquiryQuote` does not
   count.
2. Control-1 "count completes" means the warehouse count is saved. The operation
   decision is a separate step after the count.
3. Control-2/3 split immediately at the control. The good quantity continues;
   the missing/scrap quantity becomes a delayed part.
4. `rejected` at control-1 records the full delivered quantity as missing.
5. Production shift capacity: "reserved" is the auto-filled 70% portion;
   "not reserved" is the critical 30% portion. The operation decision may use
   the **whole critical reserve** (not only 30% of it), minus manual batches
   already on the slot.
6. Delayed delivery date is `max(supply_lead_time, production_shift_date) +
   buffer_days`.
7. The invoice/order gets the badge and delayed delivery date; the supply order
   and production batch get an `is_delayed` badge only.
8. One decision per control event.
9. Control-2/3 decision is per batch, with **per-product** supply orders. A
   bundle with several components sharing the same product produces one supply
   order per product.
10. Delivery is blocked until all delayed supply orders and delayed batches are
    complete.
11. The delay cause and the source are the same thing; the cause is derived from
    the control/source, not selected separately.
12. There is no "no supply" option. Stock coverage depends on the supplier
    decision: same supplier ignores unreserved stock; new supplier consumes it
    first. The only decision is same/new supplier.
13. The expected delivery date is systematic (computed from the supplier lead
    time), not selectable.
14. The supplier picker uses
    `GET /admin/products/{product}/systematic-suppliers`; the backend still
    rejects non-systematic suppliers with `422`.
15. The current supplier is excluded from the systematic-suppliers picker via
    `?exclude_supplier_id={id}` because the picker is used to choose **another**
    supplier.
16. Supply orders carry a `label`: `normal`, `delayed`, or `complementary`.
    Filter with `GET /admin/supply-orders?label=...`.
17. A complementary order is free (zero amounts) when the supplier is **same**;
    when the supplier is **new**, it behaves like a normal order (amounts are not
    free). Free orders skip the finance stages: `invoice_upload` and
    `final_settlement` are auto-`done`, and `requires_finance_approval = false`.
18. Finance handling for delayed orders: **credit** mode adjusts the payment
    request amount systematically; **cash** mode uses the dedicated
    `POST /admin/supply-orders/{order}/delayed-receipt` route to upload a new
    receipt and replace the total amount.
19. Operation shifts are computed from the material ready date (today + the
    chosen supplier's lead time) plus the buffer day. The same calculation
    applies to the current and another supplier. The endpoint also returns
    `total_minutes` for the complementary order (units × `assemble_time`).
    The order's original slots are always returned too: their released capacity
    may be reused even before the new material ready date because the delayed
    batch waits for warehouse receipt.
20. Control-1 production is released **at the shortfall** from the original
    batches **LIFO (last filled first)**, and the decision only reserves the
    delayed batch on the chosen shift. A second decision for another product
    tops up the first one instead of releasing the original batches twice. The
    order's total production time stays constant. Only unstarted batches are
    touched.
21. The production shift's `operationAvailableCapacity()` is
    `total_capacity - auto_consumed - manual_consumed`: the operation team may
    use the **whole critical (30%) reserve**, not only 30% of it.
    `consumed_capacity` is kept in sync on every create / split / release /
    discard path.
22. A **same-supplier** complementary order auto-approves its `buying` stage
    (`done`) on creation: there is nothing to buy. The order starts at
    `warehouse_delivery`.
23. When the warehouse records a receipt with `accepted_with_issues` or
    `rejected`, the `warehouse_approval` stage is **marked `done`** (not stuck
    `in_progress`). The discrepancy is surfaced as `has_discrepancy = true` and
    a `badge = "مغایرت"` on the `warehouse_approval` stage. The operation
    decision is still required to resolve the delayed quantity.
24. The chosen `production_slot_id` is the **starting shift**. The server
    auto-splits the delayed quantity across it and the following eligible
    shifts, filling each shift to 100% of `operation_available_capacity`
    (including the critical reserve). One delayed batch is created per shift and
    exposed as `delayed_batches[]`; `delayed_batch_id` remains the first batch.
    If the total capacity is insufficient, the decision returns `422`.
25. The chosen shift updates the source and complementary supply orders'
    `expected_date` to the delayed delivery date
    (`max(supply_lead_time, production_shift_date) + buffer_days`). When the
    invoice's `delayed_delivery_date` changes, the negotiator and active
    super-negotiators receive `SupplyOrderDeliveryDateChangedNotification`.

## Frontend brief (operation shifts / shortfall)

1. **Capacity labels:** use the backend fields, not a client-side recomputation:
   `auto_consumed_capacity` (reserved/sale), `auto_remaining_capacity`
   (remaining), `critical_capacity` (30% safety reserve), `manual_ceiling`
   (100% manual ceiling), and `operation_available_capacity` (selectable
   minutes). `available_capacity` is an alias of
   `operation_available_capacity`. Do not apply an extra 30% to the safety
   reserve.
2. **Date dropdown:** render every date returned in `dates[]`, including original
   slots whose date is before `earliest_shift_date` (`is_original_slot = true`).
   A full first shift does not remove the date when a second shift on the same
   date has free capacity. Do not disable a shift just because its
   `operation_available_capacity` is less than `required_minutes`: the backend
   auto-splits across the following shifts.
3. **Shift dropdown:** filter by the selected date only; keep the order
   `shift` (1, 2, 3). The selected shift is the **starting shift** for the
   auto-split. Do not auto-select the next free date when the selected date still
   has a valid shift.
4. **Release timing:** after warehouse approval with `accepted_with_issues` or
   `rejected`, production capacity is already released LIFO. The operation
   decision only reserves the delayed batches starting at the chosen shift. Do
   not show a separate "release" action.
5. **After submit:** refresh the invoice badge, the source supply order/batch
   `is_delayed`, and the operation decisions list. The delayed batches are
   created for the order's **total blocked units**, not only the current
   product's shortfall. Show `delayed_batches[]` so the operator sees the split.
