# 16 — CRM: Sales Meetings

- Flow ID: `crm.sales-meetings`
- Status: canonical
- Audience: Admin frontend
- Base path: `/admin/sales-meetings`
- Auth: `auth:admin-api`
- Permissions: `sales.leads.negotiate`, `sales.leads.super-negotiator`

## v2 — Meeting statuses (implemented)

`SalesMeetingStatus` is now `scheduled` → `completed` (+ `customer_no_show`,
`expert_no_show`, `cancelled`). `pending_decision` and `pre_invoice` are removed.
The lead code is generated at `funnel_3 → funnel_4` (not by the meeting).
The meeting is created at the marketing handoff (`funnel_2_2 → funnel_3`).

- At the handoff (`POST /admin/leads/{lead}/advance`) the active prospector
  assignment is released (`released_reason = 'handoff'`) and `lead.admin_id` is
  cleared; the meeting is created with `expert_id = null`.
- `POST /admin/sales/request` claims the lead (negotiator) and sets the meeting
  `expert_id` to the claiming admin. `GET /admin/sales/request/brief` returns a
  short brief (type/date/time/address/text) for the next random lead before
  accepting; `POST /admin/sales/request` accepts optional `lead_id` to claim the
  previewed lead (see flow 13 §8).
- Meeting completion (`no-show`, `finalize`) requires the acting admin to be the
  meeting expert / lead assignee (`expert_id = admin` / `lead.admin_id = admin`),
  including super-admin. Super-admin must take/assign the meeting first.
- `GET /admin/sales-meetings/my` is always person-specific (own meetings only).
- When the lead advances to `funnel_4` (3-2→4), any `scheduled` meeting is marked
  `completed` (`completion_percent = 100`) and the showroom slot is booked, so
  the card is no longer actionable.

## Purpose

A sales meeting represents the interaction between a delivered lead and a sales expert (showroom visit, customer-site visit, or fast-track).

## Rules

- Statuses: `scheduled → completed` (+ `customer_no_show`, `expert_no_show`,
  `cancelled`).
- A meeting is created at the marketing handoff (`funnel_2_2 → funnel_3`) with
  `expert_id = null`; `POST /admin/sales/request` sets `expert_id`.
- `AdvanceSalesMeetingStatusAction` moves the meeting one step forward.
- Reaching `funnel_4` (3-2→4) marks any `scheduled` meeting `completed`
  (`completion_percent = 100`) and books the showroom slot.
- No-show endpoints mark the meeting as `customer_no_show` or `expert_no_show`.
- A no-show reopens the lead: the active negotiator assignment is released
  (`released_reason = 'no_show'`), the latest prospector assignment is
  reactivated, the lead moves back to `funnel_2_2`, and the prospector is
  notified (`LeadReopenedNotification`). The showroom slot is released and the
  meeting schedule fields are cleared.
- When a new meeting is created with an expert/negotiator (unit negotiator
  binding), the negotiator is notified (`SalesMeetingCreatedNotification`).
  This applies to any new meeting, not only after a no-show.
- `sales.leads.negotiate` (negotiator) sees only own meetings on
  `GET /admin/sales-meetings/my`.
- `sales.leads.super-negotiator` (supernegotiator) sees all meetings on
  `GET /admin/sales-meetings`, but `GET /admin/sales-meetings/my` (cartable)
  returns only own meetings, just like a negotiator. It can manage only own
  meetings (`no-show` on another negotiator's meeting returns `403`).
- Supernegotiator can take meetings:
  - `POST /admin/sales-meetings/{salesMeeting}/take` - sets `expert_id` to the
    acting supernegotiator.
  - Rejected (`403`) for second-lead meetings (`lead.is_second_lead = true`).
- Changing the negotiator is done inside the lead
  (`PUT /admin/leads/{lead}/assignee`), not from the cartable.
  `PUT /admin/sales-meetings/{salesMeeting}/assignee` is not available to
  supernegotiators (`403`); super-admins keep access.
- `SalesMeetingResource` returns `can_take`, `can_assign`, `can_manage`, and
  `lead.is_second_lead` so the frontend can hide the buttons on second leads.
  `can_assign` is `false` for supernegotiators.
- Negotiator pickers list both `sales.leads.negotiate` and
  `sales.leads.super-negotiator`; `GET /admin/admins?negotiator_permission=negotiator`
  returns both.

## 1. List meetings

`GET /admin/sales-meetings`

Query: `status`, `stage`, `expired`, `search`, `page`, `per_page`.

- `stage` filters meetings by the lead's funnel stage (`leads.stage`).
- `expired=1` returns meetings whose lead is in `cold_pool` with an assignment
  released by `sla`. When `status=completed` (and not `expired`), expired
  meetings are excluded from the completed list.

Response `200`:

```json
{
  "data": [
    {
      "id": 1,
      "lead_id": 1,
      "lead": {
        "id": 1,
        "full_name": "علی رضایی",
        "organization_name": "شرکت نمونه",
        "lead_code": "12345",
        "stage": "funnel_3",
        "stage_label": "قیف ۳-۱"
      },
      "expert": { "id": 2, "full_name": "کارشناس فروش" },
      "route": "showroom",
      "date": "1405/08/20",
      "time": "09:00",
      "schedule_label": null,
      "status": "scheduled",
      "status_label": "زمان‌بندی شده",
      "completion_percent": 45,
      "result": null,
      "no_show_reason": null,
      "notes": [
        {
          "id": 1,
          "title": null,
          "body": "یادداشت جلسه",
          "side": "sale",
          "stage": "funnel_3",
          "lead_id": 1,
          "lead_code": "12345",
          "author": "کارشناس فروش",
          "created_at": "1405/08/20 10:00"
        }
      ]
    }
  ],
  "meta": { "current_page": 1, "last_page": 1, "per_page": 15, "total": 1, "from": 1, "to": 1 }
}
```

- Each row's `lead` block includes `stage` / `stage_label`. Use it to gate the
  card actions: once the lead is `funnel_4` or later, hide «عدم ملاقات / حضور یافت»
  and show only «جزئیات».
- `schedule_label` is a display fallback for the date/time:
  - `فست‌ترک` when `route = fast_track` (no schedule);
  - `بدون زمان‌بندی` when `date` and `time` are both `null`;
  - `null` when a schedule exists — render `date` / `time` instead.
- `status_label` for a `fast_track` meeting with `status = scheduled` is
  «در انتظار انجام» (not «زمان‌بندی شده»); a completed fast-track meeting shows
  «انجام شده».
- `lead.id` is the lead row id (`leads.id`, شناسه لید); `lead.lead_code` is the
  lead's pre-invoice code (`leads.lead_code`, کد لید).
- `notes[]` is the meeting's shared notes: `side` (`sale` / `marketing` / `crm`),
  `stage` (`lead_create` / `evaluation` / funnel stage, `null` for CRM),
  `lead_id` (the lead row id, شناسه لید), and `lead_code` (the pre-invoice code,
  کد لید) for display.
- For a combined lead + all-meetings timeline (excluding `side = "crm"`), use
  `GET /admin/leads/{lead}/notes-feed` (flow 13 §12; same permission as
  `GET /admin/leads/{lead}`). `GET /admin/leads/{lead}` does not embed
  `sales_meetings[].notes`.
- `completion_percent` is **synced with the lead's stage completion** (the same
  value as `LeadResource.completion_percent`): `funnel_3` = 50,
  `funnel_4` = 75, `funnel_5` = 90, `invoiced` = 100. It
  reaches 100% only when the pre-invoice is converted to an invoice (`invoiced`).

## 2. Stats

`GET /admin/sales-meetings/stats`

Scoped to the acting admin's own meetings (same scope as `GET /admin/sales-meetings/my`).

```json
{
  "data": {
    "total": 6,
    "scheduled": 2,
    "completed": 3,
    "customer_no_show": 1,
    "expert_no_show": 0,
    "cancelled": 0,
    "expired": 1
  }
}
```

- `expired` counts meetings whose lead is in `cold_pool` with an `sla`-released
  assignment; `completed` excludes them.

## 2.1 Attend (حضور یافت)

`POST /admin/sales-meetings/{salesMeeting}/attend`

- Permission: `sales.leads.negotiate` or `sales.leads.super-negotiator`; the
  acting admin must be the meeting's `expert_id`.
- Marks a `scheduled` meeting as `completed` (same as advancing the status).
- Starts the Funnel 3 SLA timer: if the lead's active assignment has no
  `deadline`, sets `assigned_at = now()`, `deadline = now() + crm_sla_stages.funnel_3.deadline_hours`,
  `sla_minutes`.
- `SalesMeetingResource.lead` exposes `sla_deadline`, `sla_released_reason`,
  `sla_minutes`.

## 3. My meetings

`GET /admin/sales-meetings/my`

- `sales.leads.negotiate` - own meetings only.
- `sales.leads.super-negotiator` - own meetings only (cartable), same as
  negotiator. Use `GET /admin/sales-meetings` for the all-meetings list.

## 3.1 Take / assign meeting

`POST /admin/sales-meetings/{salesMeeting}/take` - `sales.leads.super-negotiator`.

`PUT /admin/sales-meetings/{salesMeeting}/assignee` - super-admin only;
supernegotiators get `403` (change the negotiator via
`PUT /admin/leads/{lead}/assignee` instead).

```json
{ "assigned_admin_id": 5 }
```

- Target must be active and have `sales.leads.negotiate` or
  `sales.leads.super-negotiator`; otherwise `422` on `assigned_admin_id`.
- Reassigns the meeting `expert_id` and the lead's active negotiator assignment.
- Second-lead meetings return `403` for both actions.

## 4. No-show

`POST /admin/sales-meetings/{salesMeeting}/no-show`

Permission: `sales.leads.negotiate` / `sales.leads.super-negotiator` for own
meetings only.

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

Side effects:
- Meeting status → `customer_no_show` or `expert_no_show`; `no_show_reason`
  saved.
- Active assignments released with `released_reason = 'no_show'`; the latest
  prospector assignment (`lead_assignments` role `prospector`, by id desc) is
  reassigned and `leads.admin_id` is set to that prospector.
- Lead reopened to `funnel_2_2`; `final_info_submitted_at`, `showroom_slot_id`,
  `customer_site_suggested_date`, `customer_site_suggested_time`, and
  `customer_site_address` are cleared. The showroom slot is released back to
  `available` when it was `reserved`.
- The prospector is notified (`LeadReopenedNotification`).
- The old meeting keeps its no-show status. The prospector re-submits the
  handoff (`POST /admin/leads/{lead}/advance` with `connection_type` =
  `showroom` / `customer_site` / `fast_track`) to create a new meeting. If a
  unit negotiator binding exists, the new meeting is assigned to that negotiator
  and they are notified (`SalesMeetingCreatedNotification`).

## Seed data

`LeadDeliverySeeder` creates one meeting per delivered lead (6 meetings in the demo seed).
`LeadFinalizeSeeder` advances the demo leads to `funnel_4` (generating `lead_code`)
and marks their meetings `completed` (`completion_percent = 100`). The
`fast_track` meeting has no `date`/`time` and returns `schedule_label = فست‌ترک`.

## Current code gaps

None.
