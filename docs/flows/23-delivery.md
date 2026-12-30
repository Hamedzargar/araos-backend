# 23 — Customer delivery

- Flow ID: `production.customer-delivery`
- Status: draft
- Audience: Admin frontend (Production, Delivery)
- Base path: `/admin`
- Auth: `auth:admin-api`
- Permissions: `production.deliveries.view` (read), `production.deliveries.manage` (deliver),
  and `crm.happy-calls.view|evaluate` for the CRM specialist's own assigned delivered orders

## Purpose

Delivers the **whole order** to the customer. The order appears in the delivery
listing as soon as **some** batches are ready (completed and handed to the
delivery unit), with a progress indicator (1/3, 2/3, 3/3). The final delivery is
order-scoped and is allowed only when **all** batches are ready and the order is
**100% paid**.

## Rules

- Delivery is per **invoice** (one `customer_deliveries` row per order).
- A batch is **ready** when:
  - `status = completed`, and
  - `delivered_to_delivery_at` is set.
- The order is shown in the delivery listing as soon as at least one batch is
  ready (or a delivery already exists).
- The final delivery requires:
  1. every batch `completed`,
  2. every batch handed to the delivery unit (`delivered_to_delivery_at` set),
  3. produced quantity = ordered quantity,
  4. the order is **100% paid** (`remaining_amount = 0`).
- The 70% threshold only converts the pre-invoice to an invoice; delivery is the
  **only** step that requires the full amount.
- Delivery is blocked while any delayed supply order or delayed batch is still
  open (`is_delayed = true` and not complete). See `26-operation-decisions.md`.
- `receiver_name` is required; `delivered_at` is set automatically.
- On delivery, the invoice becomes `completed`.

## 1. Delivery list

`GET /admin/deliveries?status&search&per_page&only_assigned&qualification_status`

| Query | Notes |
|---|---|
| `status` | `pending` (not completed, has ready batches) \| `delivered` (completed) |
| `search` | invoice code or customer legal name |
| `per_page` | default 15 |
| `only_assigned` | boolean; only delivered orders with an assigned CRM specialist |
| `qualification_status` | `pending` \| `completed` (filter by qualification state) |

`GET /admin/deliveries/qualification-stats` returns
`{ pending, completed, total }` for delivered orders with an assigned CRM
specialist (scoped to the acting CRM specialist when the caller lacks delivery
permissions).

The list includes invoices that have at least one completed batch handed to
delivery, or a customer delivery. Delivery staff see all invoices; a CRM user
without delivery permissions sees only invoices whose happy call is assigned to
them (`happy_calls.crm_specialist_id = current admin`) and whose
`happy_calls.available_at` is null or `<= now()`. The `only_assigned` and
`qualification_status` filters and `qualification-stats` apply the same
availability filter.

Row fields:

- `id`, `pre_invoice_code`, `status`, `status_label`
- `customer { id, legal_name }`
- `order_quantity` — Σ invoice item quantities
- `production_quantity` — Σ completed batch quantities
- `delivered_quantity` — delivery quantity (`0` until delivered)
- `remaining_quantity` — `order_quantity` until delivered, then `0`
- `batches_count`, `completed_batches_count`, `delivered_to_delivery_count`
- `progress` — `delivered_to_delivery_count/batches_count` (e.g. `1/3`)
- `can_deliver` — boolean (all batches ready + 100% paid)
- `fully_paid` — boolean (`remaining_amount = 0`)
- `remaining_amount` — unpaid balance (`conversion_base_amount - conversion_paid_amount`)
- `blocked_reason` — why delivery is blocked, else `null`
- `ready_batches[]` — `{ id, quantity, completed_at, delivered_to_delivery_at }`
- `delivery` — `{ id, receiver_name, quantity, delivered_at, notes, created_by }` or `null`
- `created_at`

## 2. Delivery detail

`GET /admin/deliveries/{invoice}`

Returns `{ "data": { "delivery_order": { ... } } }` with the same shape as the
list row.

## 3. Deliver the order

`POST /admin/deliveries/{invoice}`

```json
{
  "receiver_name": "علی",
  "notes": "تحویل در محل"
}
```

- Requires every batch `completed` and `delivered_to_delivery_at` set.
- Requires `order_quantity === production_quantity`.
- Requires **100% payment** (`remaining_amount = 0`); otherwise `422`.
- Creates one `customer_deliveries` row with `delivered_at = now()`.
- Moves the invoice to `completed`.
- Idempotent: if a delivery already exists, it is returned.

Response:

```json
{
  "data": {
    "delivery": {
      "id": 1,
      "invoice_id": 12,
      "receiver_name": "علی",
      "quantity": 100,
      "delivered_at": "1405/08/23 14:30",
      "notes": "تحویل در محل",
      "created_by": { "id": 5, "name": "..." },
      "created_at": "1405/08/23 14:30"
    },
    "delivery_order": { "...": "..." }
  }
}
```

## Guards

| Action | Requires |
|---|---|
| `index` / `show` | invoice has a completed batch handed to delivery, or a delivery |
| `store` | all batches `completed`; all batches handed to delivery; order quantity = production quantity; **100% paid** (`remaining_amount = 0`); no open delayed supply order or delayed batch |

## Statuses

| Entity | Values |
|---|---|
| Invoice | `production` / `ready_for_delivery` → `completed` |
| Batch | `completed` + `delivered_to_delivery_at` set |
| Delivery | one row per invoice |

## Errors

| HTTP | When |
|---|---|
| 401 | Missing/invalid admin token |
| 403 | Missing `production.deliveries.*` / `crm.happy-calls.*` (for list/detail) |
| 404 | Invoice not found |
| 422 | Batches incomplete, batches not handed to delivery, quantity mismatch, invoice not 100% paid, open delayed supply order or delayed batch |

## Current code gaps

None.

## Confirmed decisions

1. Delivery is per invoice (whole order), not per batch.
2. The order is listed as soon as some batches are ready, with progress
   (1/3, 2/3, 3/3).
3. The final delivery requires all batches ready and 100% payment.
4. Receiver name is required; delivered time is automatic.
5. Delivery moves the invoice to `completed`.
