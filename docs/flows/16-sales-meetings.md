# 16 — CRM: Sales Meetings

- Flow ID: `crm.sales-meetings`
- Status: canonical
- Audience: Admin frontend
- Base path: `/admin/sales-meetings`
- Auth: `auth:admin-api`
- Permissions: `sales.meetings.view`, `sales.meetings.manage`

## Purpose

A sales meeting represents the interaction between a delivered lead and a sales expert (showroom visit, customer-site visit, or fast-track).

## Rules

- Statuses: `pending_decision → pre_invoice → completed`.
- Terminal/off-track: `customer_no_show`, `expert_no_show`.
- A meeting is created/updated by `SyncLeadMeetingAction` when the lead is delivered to sales.
- `AdvanceSalesMeetingStatusAction` moves the meeting one step forward.
- Reaching `pre_invoice` generates the lead's one-time pre-invoice code. The
  code is freed again if the pre-invoice is cancelled before conversion.
- Reaching `completed` books the showroom slot.
- No-show endpoints mark the meeting as `customer_no_show` or `expert_no_show`.

## 1. List meetings

`GET /admin/sales-meetings`

Query: `status`, `search`, `page`, `per_page`.

Response `200`:

```json
{
  "data": [
    {
      "id": 1,
      "lead_id": 1,
      "expert_id": 2,
      "route": "showroom",
      "date": "1405/08/20",
      "time": "09:00",
      "status": "pending_decision",
      "completion_percent": 0
    }
  ],
  "meta": { "current_page": 1, "last_page": 1, "per_page": 15, "total": 1, "from": 1, "to": 1 }
}
```

## 2. Stats

`GET /admin/sales-meetings/stats`

## 3. My meetings

`GET /admin/sales-meetings/my`

## 4. No-show

`POST /admin/sales-meetings/{salesMeeting}/no-show`

```json
{
  "who": "customer",
  "reason": "پاسخ نداد",
  "notes": "دو بار تماس گرفته شد"
}
```

- `who`: `customer` | `expert` (optional, defaults to `customer`).
- `reason` / `notes`: optional.
- Response: `204 No Content`.

## Seed data

`LeadDeliverySeeder` creates one meeting per delivered lead (6 meetings in the demo seed).

## Current code gaps

None.
