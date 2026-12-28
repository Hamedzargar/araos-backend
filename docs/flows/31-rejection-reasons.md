# 31 — Rejection reasons

- Flow ID: `settings.rejection-reasons`
- Status: canonical
- Audience: Admin frontend (settings / approval reasons)
- Base path: `/admin/rejection-reasons`
- Auth: `auth:admin-api`
- Permissions: reads are open to any authenticated admin; writes require
  `approvals.reasons.manage`.

## Purpose

Admin-managed lookup list of rejection reason titles, scoped by `context`
(e.g. `supplier`, `lead`, `payment`, `production_stop`). Reasons are editable,
sortable, and soft-deleted. Historical records keep both the reason id and a
title snapshot taken at the moment of rejection, so editing or removing a
reason never rewrites history.

## Contexts

Seeded contexts (see `RejectionReasonSeeder`):

`supplier`, `inquiry`, `lead`, `lead_not_interested`, `customer`,
`payment`, `pre_invoice`, `production_stop`, `credit`, `supply_order_design`,
`supply_order`.

## Rules

- `context` is immutable after creation. Sending it on update is ignored.
- `sort_order` is an integer `>= 0` (default `0`). Lists are ordered by
  `sort_order`, then `id`.
- `is_active = false` hides a reason from pickers while keeping it in the admin
  list (filter with `?is_active=0`).
- `DELETE` is a **soft delete**: the row is kept with `deleted_at` set, so
  historical records keep their `rejection_reason_id` link. Soft-deleted reasons
  are excluded from all lists and rejected by validation on new rejections.
- `title` is editable. Existing records keep their stored title snapshot
  (`rejection_reason_title`, `reason_title`, `stop_reason_title`,
  `not_interested_reason_title`); only new rejections use the new title.

## 1. List reasons

`GET /admin/rejection-reasons?context=&is_active=&per_page=`

- `context` optional string.
- `is_active` optional boolean.
- `per_page` optional integer (default `50`).
- Ordered by `sort_order`, `id`.
- Soft-deleted reasons are never returned.

```json
{
  "data": [
    {
      "id": 1,
      "context": "supplier",
      "title": "اطلاعات ناقص است",
      "is_active": true,
      "sort_order": 1,
      "created_at": "1405/10/06 12:00",
      "updated_at": "1405/10/06 12:00"
    }
  ],
  "meta": {
    "current_page": 1,
    "last_page": 1,
    "per_page": 50,
    "total": 1,
    "from": 1,
    "to": 1
  }
}
```

## 2. Create a reason

`POST /admin/rejection-reasons`

```json
{
  "context": "supplier",
  "title": "اطلاعات ناقص است",
  "is_active": true,
  "sort_order": 1
}
```

- `context` required, string, max 100.
- `title` required, string, max 255.
- `is_active` optional boolean, default `true`.
- `sort_order` optional integer `>= 0`, default `0`.
- Response `201`: `{ "data": { "rejection_reason": { ... } } }`.

## 3. Update a reason

`PUT /admin/rejection-reasons/{rejectionReason}`

```json
{ "title": "مدارک ناقص است", "is_active": false, "sort_order": 2 }
```

- All fields optional. `context` is immutable and ignored if sent.
- Response `200`: `{ "data": { "rejection_reason": { ... } } }`.

## 4. Delete a reason

`DELETE /admin/rejection-reasons/{rejectionReason}`

- Success: `204 No Content`.
- Soft-deletes the row; historical records keep their id and title snapshot.

## 5. Context-specific read endpoints

These return active, non-deleted reasons ordered by `sort_order`, `id`:

| Endpoint | Context |
|---|---|
| `GET /admin/lead-rejection-reasons?context=lead` | `lead` (default) or any context passed |
| `GET /admin/customer-rejection-reasons` | `customer` |
| `GET /admin/finance/credits/rejection-reasons` | `credit` |
| `GET /admin/production/stop-reasons` | `production_stop` |

## Snapshot behavior

Every rejection write stores the reason id **and** the title at that moment:

| Table | Id column | Snapshot title column |
|---|---|---|
| `suppliers` | `rejection_reason_id` | `rejection_reason_title` |
| `leads` | `rejection_reason_id` | `rejection_reason_title` |
| `leads` (not interested) | `not_interested_reason_id` | `not_interested_reason_title` |
| `inquiries` | `rejection_reason_id` | `rejection_reason_title` |
| `credits` | `rejection_reason_id` | `rejection_reason_title` |
| `invoices` | `rejection_reason_id` | `rejection_reason_title` |
| `invoice_payments` | `rejection_reason_id` | `rejection_reason_title` |
| `invoice_cancellation_requests` | `rejection_reason_id` | `rejection_reason_title` |
| `invoice_item_components` | `rejection_reason_id` | `rejection_reason_title` |
| `supply_order_requests` | `rejection_reason_id` | `rejection_reason_title` |
| `supply_order_payment_orders` | `rejection_reason_id` | `rejection_reason_title` |
| `supply_order_rejections` | `rejection_reason_id` | `rejection_reason_title` |
| `production_stops` | `reason_id` | `reason_title` |
| `production_batches` | `stop_reason_id` | `stop_reason_title` |
| `supply_order_delays` | `reason_id` | `reason_title` |

- Editing a reason's `title` changes only the catalog row.
- Soft-deleting a reason keeps the id link and the snapshot title.
- Resources return the snapshot title; the id is kept for grouping/reporting.

## Schema / migration

`2026_12_27_000002_add_sorting_soft_deletes_and_snapshots_to_rejection_reasons`:

- `rejection_reasons.sort_order` (integer, default `0`, backfilled from `id`).
- `rejection_reasons.deleted_at` (soft deletes).
- `invoice_item_components.rejection_reason_title` (backfilled).
- `leads.not_interested_reason_title` (backfilled).

`2026_12_27_000003_remove_contract_rejection_reasons`:

- Soft-deletes existing `context = 'contract'` rows (the context was never used
  by any approval flow and is removed from the seeder).

## Errors

| HTTP | When |
|---|---|
| 401 | Missing/invalid admin token |
| 403 | Missing `approvals.reasons.manage` on writes |
| 404 | Reason not found |
| 422 | Invalid context/title/sort_order, or a soft-deleted reason used in a rejection |

## Frontend notes

- Use `GET /admin/rejection-reasons?context=...&is_active=1` for pickers; order
  is already `sort_order`, `id`.
- Send `sort_order` on create/update to reorder items (per-item, no bulk reorder
  endpoint).
- `context` cannot be changed after creation.
- Delete is soft: the item disappears from lists but existing records still show
  their saved title.
- Responses now use the standard `{ data, meta }` envelope; create returns `201`
  with `data.rejection_reason`, delete returns `204`.
