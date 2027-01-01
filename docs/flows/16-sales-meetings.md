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
The pre-invoice code is generated in `funnel_3` (the lead stays in `funnel_3`; not by the meeting).
The meeting is created at the marketing handoff (`funnel_2_2 → funnel_3`).

- At the handoff (`POST /admin/leads/{lead}/advance`) the active prospector
  assignment is released (`released_reason = 'handoff'`) and `lead.admin_id` is
  cleared; the meeting is created with `expert_id = null`.
- `POST /admin/sales/request` claims the lead (negotiator) and sets the meeting
  `expert_id` to the claiming admin. `GET /admin/sales/request/brief` returns a
  short brief (type/date/time/address/text) for the next random lead before
  accepting; `POST /admin/sales/request` accepts optional `lead_id` to claim the
  previewed lead (see flow 13 §8). Both endpoints are closed (`403`) for role
  `sales-manager`; super-admin keeps access.
- Meeting completion (`no-show`, `finalize`) requires the acting admin to be the
  meeting expert / lead assignee (`expert_id = admin` / `lead.admin_id = admin`),
  including super-admin. Super-admin must take/assign the meeting first.
- `GET /admin/sales-meetings/my` is always person-specific (own meetings only)
  and closed (`403`) for role `sales-manager` (same for
  `GET /admin/sales-meetings/stats`); super-admin keeps access.
- When the pre-invoice code is issued in `funnel_3`, any `scheduled` meeting is marked `completed` (`completion_percent = 100`) and the showroom slot is booked, so the card is no longer actionable.

## Purpose

A sales meeting represents the interaction between a delivered lead and a sales expert (showroom visit, customer-site visit, or fast-track).

## Rules

- Statuses: `scheduled → completed` (+ `customer_no_show`, `expert_no_show`,
  `cancelled`).
- A meeting is created at the marketing handoff (`funnel_2_2 → funnel_3`) with
  `expert_id = null`; `POST /admin/sales/request` sets `expert_id`.
- `AdvanceSalesMeetingStatusAction` moves the meeting one step forward.
- Issuing the pre-invoice code in `funnel_3` marks any `scheduled` meeting `completed` (`completion_percent = 100`) and books the showroom slot.
- **Unresolved discrepancy lock:** when the lead has `has_unresolved_discrepancy`
  (see flow 13), `take`, `assignee`, `attend` and `no-show` return
  `422 lead_discrepancy_unresolved`; the sales cartable shows the yellow
  «بررسی» button instead of the meeting actions. `SalesMeetingResource.lead`
  exposes `information_discrepancy`, `information_discrepancy_status` and
  `has_unresolved_discrepancy`.
- No-show endpoints mark the meeting as `customer_no_show` or `expert_no_show`.
  No-show meetings are excluded from sales lists (`/sales-meetings`,
  `/sales-meetings/my`) and sales stats, and cannot be acted on (`attend`,
  `no-show`, `take`, `assign` return `403`); they remain in the database, lead
  assignment history and lead notes.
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
- Role `sales-manager` keeps meeting management/list access but its cartable
  (`GET /admin/sales-meetings/my`, `/stats`), meeting take, and sales lead
  request (`/admin/sales/request`, `/brief`) are closed (`403`); super-admin
  keeps access. `SalesMeetingResource.can_take` is `false` for `sales-manager`.
- Supernegotiator can take meetings:
  - `POST /admin/sales-meetings/{salesMeeting}/take` - sets `expert_id` to the
    acting supernegotiator. Closed (`403`) for role `sales-manager`.
- Changing the negotiator is done inside the lead
  (`PUT /admin/leads/{lead}/assignee`), not from the cartable.
  `PUT /admin/sales-meetings/{salesMeeting}/assignee` is not available to
  supernegotiators (`403`); super-admins keep access.
- `SalesMeetingResource` returns `can_take`, `can_assign`, and `can_manage`
  so the frontend can hide unavailable buttons. `can_assign` is `false` for
  supernegotiators.
- Negotiator pickers list both `sales.leads.negotiate` and
  `sales.leads.super-negotiator`; `GET /admin/admins?negotiator_permission=negotiator`
  returns both, excluding `sales-manager` (not assignable as a negotiator).

## 1. List meetings

`GET /admin/sales-meetings`

Query: `status`, `stage`, `expired`, `search`, `page`, `per_page`.

- `stage` filters meetings by the lead's funnel stage (`leads.stage`).
- Meetings whose lead is in `cold_pool` or `death_pool` are excluded from the
  sales lists (`/sales-meetings`, `/sales-meetings/my`) and sales stats, except
  sales cold-pool leads created by SLA expiry (`cold_pool_source = sales` and
  latest assignment `released_reason = sla`) which are included when
  `expired=1` and in the stats `expired` count.
- `expired=1` returns meetings whose lead has `sla_expired_at` (blocked sales
  SLA expiry, lead still in its sale stage) or is a sales-sla-cold lead (see
  above). When `status=completed` (and not `expired`), expired meetings are
  excluded from the completed list.
- Expired sales leads are auto-moved to the sales cold pool (`cold_pool_source
  = sales`) and removed from the active sales cartable; they appear in the
  expired/cold list with «منقضی شد» + «کولد» badges (`LeadResource.sla_expired`
  = true). A blocked expiry (active pre-invoice cannot be auto-cancelled) keeps
  the lead in its sale stage with `sla_expired_at` set and shows the «منقضی شد»
  badge. Cancelled leads show «کولد» beside «لغو شده». The card button «لغو و
  ارسال به استخر سرد» is shown for expired/cancelled states, while the sales
  lead detail page always has it at the bottom. The modal uses a reason select
  (`context=lead`) + notes and records the text in the lead notes timeline.
  For sales cold-pool leads the modal exposes «ارسال به استخر خاموش»
  (`send-to-death-pool`, super-negotiator) and «ارجاع به کارشناس فروش»
  (`assign-sales-specialist`, returns the lead to `funnel_3`).
- Meetings with status `customer_no_show` or `expert_no_show` are always
  excluded from sales lists and stats (including when filtering by those
  statuses).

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
  card actions: once the meeting is completed/no-show or the lead is past `funnel_3`, hide «عدم ملاقات / حضور یافت»
  and show only «جزئیات».
- `schedule_label` is a display fallback for the date/time:
  - `فست‌ترک` when `route = fast_track` (no schedule);
  - `بدون زمان‌بندی` when `date` and `time` are both `null`;
  - `null` when a schedule exists — render `date` / `time` instead.
- `status_label` for a `fast_track` meeting with `status = scheduled` is
  «در انتظار انجام» (not «زمان‌بندی شده»); a completed fast-track meeting shows
  «انجام شده».
- `lead.id` is the lead row id (`leads.id`, شناسه لید); `lead.lead_code` is the
  lead's pre-invoice code (`leads.lead_code`, کد پیش‌فاکتور).
- `notes[]` is the meeting's shared notes: `side` (`sale` / `marketing` / `crm`),
  `stage` (`lead_create` / `evaluation` / funnel stage, `null` for CRM),
  `lead_id` (the lead row id, شناسه لید), and `lead_code` (the pre-invoice code,
  کد پیش‌فاکتور) for display.
- For a combined lead + all-meetings timeline (excluding `side = "crm"`), use
  `GET /admin/leads/{lead}/notes-feed` (flow 13 §12; same permission as
  `GET /admin/leads/{lead}`). `GET /admin/leads/{lead}` does not embed
  `sales_meetings[].notes`.
- SLA timers: `funnel_3` starts on attend; for `fast_track` meetings (no
  attend step) it starts as soon as the lead is assigned to/received by the
  sales negotiator; entering `funnel_4` resets a separate Funnel 4 timer;
  entering `funnel_5` clears the timer (no expiry).
- Taking or reassigning a meeting (`take` / `assignee`) reassigns its lead too:
  the previous assignment is released with `reassigned`, a new assignment
  starts the current stage SLA from now (`funnel_3` only if attendance was
  already recorded; `funnel_4` gets 24h), and `leads.sla_expired_at` is cleared.
- Sales meeting write endpoints (`take`, `assignee`, `attend`, `no-show`) are
  blocked with `422` on `lead` when the lead is in `cold_pool`/`death_pool` or
  has `leads.sla_expired_at` set.
- `completion_percent` is **synced with the lead's stage completion** (the same
  value as `LeadResource.completion_percent`): `funnel_3` = 50,
  `funnel_4` (پیش‌فاکتور) = 75, `funnel_5` (پیش‌فاکتور رسمی) = 90,
  `invoiced` (فاکتور رسمی) = 100.

## 2. Stats

`GET /admin/sales-meetings/stats`

Scoped to the acting admin's own meetings (same scope as `GET /admin/sales-meetings/my`).
Closed (`403`) for role `sales-manager`; super-admin keeps access.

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

- `expired` counts meetings whose lead has `sla_expired_at` or is in
  `cold_pool` with `cold_pool_source = sales` and an `sla`-released latest
  assignment; `completed` excludes them and `total` includes them.
- Fast-track meetings (`route = fast_track`) have no waiting-for-meeting step:
  even when stored as `scheduled`, they are excluded from the `scheduled`
  stats count and from `?status=scheduled` results; they still count in
  `total` and `funnel_3` and show the «تکمیل اطلاعات» action directly.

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
  The wildcard roles `super-admin` and `system-manager` are not assignable
  negotiators.
- Reassigns the meeting `expert_id` and the lead's active negotiator assignment
  (lead-level reassignment updates `expert_id` only on `scheduled` meetings).

## 4. No-show

`POST /admin/sales-meetings/{salesMeeting}/no-show`

Permission: `sales.leads.negotiate` / `sales.leads.super-negotiator` for own
meetings only.

```json
{
  "who": "customer",
  "reason": "پاسخ نداد؛ دو بار تماس گرفته شد"
}
```

- `who`: `customer` | `expert` (optional, defaults to `customer`).
- `reason`: optional free-text reason/description (single field).
- Response: `204 No Content`.

Side effects:
- Meeting status → `customer_no_show` or `expert_no_show`; `no_show_reason`
  saved (text column).
- A lead note is created with the status label and the written `reason`
  (`side = sale`, `stage` = the lead stage before reopening), so it appears in
  the lead notes timeline.
- Active assignments released with `released_reason = 'no_show'`; the lead is
  reassigned to its last active marketing/CRM owner and `leads.admin_id` is set
  to that admin:
  - marketing leads: latest active `prospector` / `team_lead` assignment (by id
    desc), role kept;
  - CRM leads (`leads.crm_specialist_id` set or a `crm_specialist` assignment
    exists): latest active `crm_specialist` assignment, falling back to
    `leads.crm_specialist_id`, then the customer-unit CRM specialist binding.
- Lead reopened to `funnel_2_2`; `final_info_submitted_at`, `showroom_slot_id`,
  `customer_site_suggested_date`, `customer_site_suggested_time`, and
  `customer_site_address` are cleared. The showroom slot is released back to
  `available` when it was `reserved`.
- The assignee is notified (`LeadReopenedNotification`).
- The old meeting keeps its no-show status but is removed from sales lists,
  stats and action endpoints; sales loses access to it and to the lead. The
  assignee re-submits the
  handoff (`POST /admin/leads/{lead}/advance` with `connection_type` =
  `showroom` / `customer_site` / `fast_track`) to create a new meeting. If a
  unit negotiator binding exists, the new meeting is assigned to that negotiator
  and they are notified (`SalesMeetingCreatedNotification`). Exception: a
  marketing lead returned from sales after a no-show (no CRM specialist on the
  lead) enters the sales pool with no negotiator (`expert_id = null`) so any
  negotiator can claim it.

## Seed data

`LeadDeliverySeeder` creates one meeting per delivered lead (6 meetings in the demo seed).
`LeadFinalizeSeeder` runs the Funnel 3 save (`purchase_volume` + `total_budget`) for the demo
leads, generating `lead_code` while keeping them in `funnel_3` and marking their meetings
`completed` (`completion_percent = 100`). The
`fast_track` meeting has no `date`/`time` and returns `schedule_label = فست‌ترک`.

## Current code gaps

Fixed: `sales-manager` cartable/take/request closed (`403`); sales-manager excluded
as negotiator assignment target; sales meeting dashboard widget excluded for
`sales-manager`. Sales SLA expiry now auto-moves the lead to the sales cold pool
(and auto-cancels an active pre-invoice in `funnel_4`); `expired=1` and stats
include sales-sla-cold leads; meeting write endpoints are blocked for
expired/cold/death leads (`422` on `lead`).
