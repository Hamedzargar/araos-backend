# 23 — Customer delivery

- Flow ID: `production.customer-delivery`
- Status: draft
- Audience: Admin frontend (Production, Delivery)
- Base path: `/admin`
- Auth: `auth:admin-api`
- Permissions: `production.batches.view` (read), `production.batches.manage` (deliver)

## Purpose

Delivers a completed order to the customer. The delivery is per **invoice**
(total order), not per batch. It records who received the order and when, and
moves the invoice to `completed`.

## Rules

- One delivery per invoice.
- The invoice must be `ready_for_delivery`.
- Every production batch of the invoice must be `completed`.
- Every batch must be handed to the delivery unit
  (`delivered_to_delivery_at` set).
- The produced quantity must equal the ordered quantity.
- Delivery is blocked while any delayed supply order or delayed batch is still
  open (`is_delayed = true` and not complete). See `26-operation-decisions.md`.
- `receiver_name` is required; `delivered_at` is set automatically.
- On delivery, the invoice becomes `completed`.

## 1. Delivery list

`GET /admin/deliveries?status&search&per_page`

| Query | Notes |
|---|---|
| `status` | `pending` (ready for delivery) \| `delivered` (completed) |
| `search` | invoice code or customer legal name |
| `per_page` | default 15 |

Returns invoices with `status ∈ ready_for_delivery, completed` and:

- `id`, `pre_invoice_code`, `status`, `status_label`
- `customer { id, legal_name }`
- `order_quantity` — Σ invoice item quantities
- `production_quantity` — Σ completed batch quantities
- `batches_count`, `completed_batches_count`, `delivered_to_delivery_count`
- `can_deliver` — boolean
- `blocked_reason` — why delivery is blocked, else `null`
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

- Requires `ready_for_delivery`.
- Requires every batch `completed` and `delivered_to_delivery_at` set.
- Requires `order_quantity === production_quantity`.
- Creates a `customer_deliveries` row with `delivered_at = now()`.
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
| `index` / `show` | invoice in `ready_for_delivery` or `completed` |
| `store` | invoice `ready_for_delivery`; all batches `completed`; all batches handed to delivery; order quantity = production quantity; no open delayed supply order or delayed batch |

## Statuses

| Entity | Values |
|---|---|
| Invoice | `ready_for_delivery` → `completed` |
| Batch | `completed` + `delivered_to_delivery_at` set |
| Delivery | one row per invoice |

## Errors

| HTTP | When |
|---|---|
| 401 | Missing/invalid admin token |
| 403 | Missing `production.batches.*` |
| 404 | Invoice not found |
| 422 | Invoice not ready, batches incomplete, batches not handed to delivery, quantity mismatch, open delayed supply order or delayed batch |

## Current code gaps

- Delivery uses `production.batches.*` permissions; a dedicated
  `production.deliveries.*` permission can be added later.
- The delivery list only includes invoices already in `ready_for_delivery` or
  `completed`; earlier stages are not shown.

## Confirmed decisions

1. Delivery is per invoice (total order), not per batch.
2. All batches must be completed and handed to delivery.
3. Produced quantity must match ordered quantity.
4. Receiver name is required; delivered time is automatic.
5. Delivery moves the invoice to `completed`.
