# 26 - Operation decisions & delays

- Flow ID: `production.operation-decisions`
- Status: draft
- Audience: Admin frontend (operations team, warehouse, production)
- Base path: `/admin`
- Auth: `auth:admin-api`
- Permissions:
  - `production.supply-orders.view` (list decisions)
  - `production.supply-orders.manage` (control-1 decision)
  - `production.batches.manage` (control-2/3 decision)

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
- Stock coverage is **systematic**: unreserved warehouse stock is reserved first;
  only the uncovered quantity becomes a delayed supply order. There is no
  "no supply" option.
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
- The invoice badge is recomputed after every decision and after every delayed
  supply order / batch completes.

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
- `production_slot_id` is optional; when set, the slot capacity is checked **and**
  the slot date must be on/after the material ready date + buffer
  (`config('production.buffer_days')`). Otherwise `422`.
- Stock coverage runs first: unreserved stock is reserved, and only the
  uncovered quantity creates a delayed supply order.
- The expected date is computed from the supplier's lead time.
- The source supply order is flagged `is_delayed = true`.
- The invoice badge is recomputed.

Response:

```json
{ "data": { "operation_decision": { "...": "..." } } }
```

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
  - `same` - use each component's parent supply order supplier. It must be
    systematic.
  - `new` - use `suppliers[]` per component. Each supplier must be systematic.
- `suppliers[]` is required for `new` when the batch has multiple missing
  components. Each row needs `component_id` and `supplier_id`.
- `delayed_quantity` is **systematic** and not sent by the frontend. The backend
  computes it as the delayed batch quantity or the scrap sum.
- Each chosen supplier must have enough available capacity for its component's
  delayed quantity. Otherwise `422`.
- The delayed batch is scheduled on `production_slot_id` when provided. The slot
  capacity is checked **and** the slot date must be on/after the latest component
  material ready date + buffer. Otherwise `422`.
- Stock coverage runs per component: unreserved stock is reserved first, and only
  the uncovered quantity creates a delayed supply order.
- The expected date is computed per component from the supplier's lead time.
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
  provided.

## 5. Capacity for the production shift

`ProductionSlot::operationAvailableCapacity()`:

```
autoCeiling        = total_capacity - critical_capacity
remainingAuto      = autoCeiling - auto_consumed
operationAvailable = remainingAuto + floor(critical_capacity * 0.30)
```

- The auto-filled 70% portion is the "reserved" part.
- The critical 30% portion is the "not reserved" part.
- The operation decision may use all remaining auto capacity plus 30% of the
  critical reserve.
- The server rejects the decision when the required minutes exceed the slot's
  available capacity.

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
- Production slot picker: only show slots with
  `operationAvailableCapacity() > 0` **and** a date on/after the material ready
  date + buffer. The backend returns `422` if the required minutes exceed the
  slot capacity or the date is too early.
- For batch decisions with multiple missing components, render one supplier row
  per component and send `suppliers[]`.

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
| 422 | Source not delayed, invalid supplier, supplier not systematic, supplier capacity insufficient, slot capacity exceeded, slot date before material ready + buffer, delayed quantity <= 0 |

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
   all remaining auto capacity plus 30% of the critical reserve.
6. Delayed delivery date is `max(supply_lead_time, production_shift_date) +
   buffer_days`.
7. The invoice/order gets the badge and delayed delivery date; the supply order
   and production batch get an `is_delayed` badge only.
8. One decision per control event.
9. Control-2/3 decision is per batch, with per-component supply orders.
10. Delivery is blocked until all delayed supply orders and delayed batches are
    complete.
11. The delay cause and the source are the same thing; the cause is derived from
    the control/source, not selected separately.
12. There is no "no supply" option. Unreserved stock is consumed first and a
    supply order is created for the rest; the only decision is same/new supplier.
13. The expected delivery date is systematic (computed from the supplier lead
    time), not selectable.
14. The supplier picker uses
    `GET /admin/products/{product}/systematic-suppliers`; the backend still
    rejects non-systematic suppliers with `422`.
