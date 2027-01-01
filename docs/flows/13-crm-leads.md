# 13 — CRM: Leads

- Flow ID: `crm.leads`
- Status: canonical
- Audience: Admin frontend
- Base path: `/admin/leads`
- Auth: `auth:admin-api`
- Permissions: `marketing.leads.view/manage`, `marketing.leads.pools.view/manage`, `marketing.leads.death-pool.view/manage`, `marketing.leads.prospector`, `marketing.leads.prospector-head`, `marketing.leads.prospector-manager`, `marketing.settings.view/manage`, `marketing.input-requests.view/manage`, `crm.customers.view/manage`, `crm.leads.cartable.view/manage/manage.own`, `crm.leads.pools.view/manage`, `crm.happy-calls.view/manage/evaluate`, `sales.leads.negotiate`, `sales.leads.super-negotiator`

## v2 — Marketing funnel redesign (implemented)

> This supersedes the stage list below. Full spec:
> `docs/plans/marketing-funnel-redesign.md`.

### Stages
`lead` → `funnel_1_1` → `funnel_2_1` → `funnel_2_2` → `funnel_3` →
`funnel_4` → `funnel_5` → `invoiced` (+ `cold_pool`,
`death_pool`, `cancelled`).

- `funnel_3` = sale work until the pre-invoice code is consumed (issuing the code keeps the lead here and editable).
- `funnel_4` (label «پیش‌فاکتور») = pre-invoice created, not yet converted by finance (`pre_invoice`); the lead stays here even if paid share reaches 70% until the invoice is actually converted.
- `funnel_5` (label «پیش‌فاکتور رسمی») = invoice converted (`finance_approved` or later) and paid share >= 70% until settlement (100%).
- `invoiced` (label «فاکتور رسمی») = invoice converted and fully paid / settled.
- At 70% the finance conversion (`finance_approved`) and production start stay unchanged; the lead moves to `funnel_5` only after that conversion, and to `invoiced` only after full payment.

Ownership: `lead`, `funnel_1_1`, `funnel_2_1`, `funnel_2_2` = Marketing;
`funnel_3`, `funnel_4`, `funnel_5`, `invoiced` = Sale.

### Actions
- `POST /admin/leads/{lead}/advance` — advance one funnel step (data completion).
  In `funnel_4` / `funnel_5` it returns `422`: pre-invoice stages change only via payment and finance conversion.
- `POST /admin/input-requests/{lead}/approve` — evaluation action (`action`
  required: `assign_specialist`, `team_lead`, `random_pool`, `crm_cartable`);
  accepts `existing_customer_id` and `negotiator_id`.
- `POST /admin/input-requests/{lead}/reject` — reject to `cold_pool` or
  `death_pool` (`destination`, default `death_pool`).
- `POST /admin/leads/{lead}/reject` - manual reject to the cold pool is allowed
  from marketing funnel stages (`funnel_1_1`, `funnel_2_1`, `funnel_2_2`), sale
  stages (`funnel_3` or later) or `cancelled`; other stages (`lead`, pools)
  return `422 manual_cold_not_allowed`. Requires `can_manage` for the lead
  (`marketing.leads.manage` or owning prospector/head/manager for marketing
  stages; super-negotiator/own negotiator for sale stages; super-admin must be
  the assignee). Payload: `rejection_reason_id` (required, `context = lead`
  reasons from `GET /admin/lead-rejection-reasons?context=lead`) and optional
  `rejection_notes`; response `204 No Content`. CRM-origin leads go to
  `cold_pool` with `cold_pool_source = crm`; non-CRM leads with a confirmed
  discrepancy go to `death_pool` with `death_pool_permanent = false`; otherwise
  `cold_pool` with `cold_pool_source = sales` (sale stages/`cancelled`) or
  `marketing` (marketing funnel stages).
- `POST /admin/leads/{lead}/revive` — not allowed from `death_pool`
  (`422 lead_death_pool_not_revivable`); locked death-pool leads return
  `422 lead_death_pool_permanent`; sale stages/`invoiced` return
  `422 lead_sale_stage_not_revivable`; CRM cold-pool leads return
  `422 lead_crm_cold_not_revivable`. Optional `new_sla` (hours) is stored on
  `leads.revive_sla_hours` and applied to the next assignment created for the
  revived lead, then cleared; `sla_expired_at` is cleared.
- `POST /admin/leads/{lead}/return-to-cold-pool` — only for non-permanent,
  non-CRM death-pool leads (`422 lead_death_pool_permanent` /
  `422 lead_death_pool_crm`); moves to `cold_pool` and preserves
  `cold_pool_source = sales` for sales-origin death-pool leads, otherwise
  `cold_pool_source = marketing`.
- `POST /admin/leads/{lead}/send-to-death-pool` — moves to `death_pool`; CRM-origin
  leads are always locked (`death_pool_permanent = true`). Sales cold-pool leads
  (`cold_pool_source = sales`, managed by `sales.leads.super-negotiator`) are
  always returnable (`death_pool_permanent = false`) and a sales-side decision
  note is recorded (`side = sale`, `stage = cold_pool`).
- `POST /admin/pre-invoices` — consume the pre-invoice code (lead must be in `funnel_3`); the lead moves to `funnel_4` (or `funnel_5`/`invoiced` if the invoice is already converted and paid share qualifies).
- At 70% paid: the pre-invoice converts to `finance_approved` (financial behavior unchanged) and the lead moves to `funnel_5`.
- Full payment/settlement (on a converted invoice) → `invoiced`.

### Assignment & binding
- Prospecting roles are `marketing.leads.prospector` (prospector),
  `marketing.leads.prospector-head` (prospector head), and
  `marketing.leads.prospector-manager` (prospecting manager).
  `sales.leads.negotiate` is the negotiator permission and
  `sales.leads.super-negotiator` is the supernegotiator permission.
- Supernegotiator has built-in `marketing.leads.view` (derived in effective
  permissions, not seeded) and can view and manage any sale-stage lead
  (`funnel_3` or later). It also manages cold-pool leads with
  `cold_pool_source = sales` (see **Cold pool source** below).
- Negotiator pickers and assignment targets (`SaleAccess::isAssignableNegotiator`)
  accept active admins with a direct `sales.leads.negotiate` /
  `sales.leads.super-negotiator` permission or a non-wildcard global role that
  carries one of them; the wildcard roles `super-admin` and `system-manager` are
  excluded.
- Reassigning a negotiator at lead level (lead `assignee`,
  `POST /admin/sales/request`, `assign-sales-specialist`) updates `expert_id`
  only on `scheduled` sales meetings.
- One active admin per `(customer, organization_unit)`; reservation window
  `config('crm.lead_unit_reservation_days')` (default 7) from the last release
  recorded on `lead_assignments.organization_unit` (the assignment snapshot,
  not the contact's current mutable unit); leads with no assignment history
  still reserve through their contact's current unit.
- `POST /admin/leads/request` (prospector/evaluate) / `POST /admin/sales/request`
  (negotiator) claim an unassigned lead. Closed (`403`) for
  `marketing-team-lead` / `sales-manager` respectively; super-admin keeps
  access.
- **Handoff (2-2 → 3):** the active prospector assignment is released with
  `released_reason = 'handoff'` and `admin_id` is cleared, so the lead becomes
  claimable by a negotiator. See **Funnel 2-2 → 3** below.
- History: `GET /admin/customers/{customer}/assignments?role=&organization_unit=&released_reason=`.

### Lead creation, cartable & assignment permissions

- **Form create (`POST /admin/leads`)** is allowed for `marketing.leads.manage`
  or any of the three prospecting permissions.
  - `marketing.leads.prospector` (without head/manager) is assigned to the lead
    on creation (`admin_id = actor`).
  - `marketing.leads.prospector-head` and `marketing.leads.prospector-manager`
    create the lead unassigned (`admin_id = null`).
- **Upload (`GET /admin/leads/import/template`, `POST /admin/leads/import`)** is
  allowed for `marketing.leads.prospector-head`,
  `marketing.leads.prospector-manager`, and non-prospector admins with
  `marketing.leads.manage`. A prospector cannot upload, even with
  `marketing.leads.manage`.
- **Cartable (`GET /admin/leads/my`)**: always person-specific — every admin
  (prospector, head, manager, super-admin) sees only leads assigned to self
  (`admin_id = current admin`). Closed (`403`) for roles `marketing-team-lead`
  and `sales-manager`; super-admin keeps access. Use the lead listing
  (`GET /admin/leads`) to see all marketing-stage leads.
- **Specialist listing (`GET /admin/leads`)**: a prospector sees all leads
  whose latest `lead_assignments` row with role `prospector` belongs to them,
  in every stage (sale stages, `invoiced`, pools, `cancelled`), until a
  `customer_unit_crm_specialists` binding exists for the lead's customer +
  organizational unit. Sale-stage and pool rows are read-only
  (`can_manage = false`); after CRM binding, list/show return no access.
- **Super-admin**: must be the lead's assignee to manage/complete lead data
  (update, advance, complete, schedule, final-info, products, invoice). It can
  take/assign the lead to itself first (`POST /admin/leads/{lead}/take` or
  `PUT /admin/leads/{lead}/assignee`). Pool actions on pool-stage leads remain
  available.
- **Card actions** (`LeadResource`): `can_take`, `can_assign`, `can_manage`,
  `is_pending_assignment`.
  - Head: `can_take` true for marketing-stage leads not assigned to self;
    `can_assign` true; `can_manage` true only for own leads.
  - Manager: `can_take` false; `can_assign` true; `can_manage` true only for own
    leads.
  - Prospector: `can_take` false; `can_assign` false; `can_manage` true only for
    own leads.
  - `marketing-team-lead` role: `can_take` false (no take/request); `can_assign`
    and lead management unchanged.
  - Pending assignment (`is_pending_assignment = true`): `can_take` false and
    `can_manage` false for everyone (including super-admin); view and
    `can_assign` remain available until a specialist is assigned. The same
    condition is exposed as the `pending_assignment` counter in
    `GET /admin/leads/stats` and the `?pending_assignment=1` list filter.
- **Take** — `POST /admin/leads/{lead}/take` (`marketing.leads.prospector-head`):
  reassigns the lead to the acting head. Closed (`403`) for role
  `marketing-team-lead` and for pending-assignment leads. The previous active
  assignment is released with `released_reason = 'reassigned'`.
- **Assign to other** — `PUT /admin/leads/{lead}/assignee`
  (`marketing.leads.prospector-head` or `marketing.leads.prospector-manager`
  for marketing-stage leads; `sales.leads.super-negotiator` for sale-stage
  leads):
  ```json
  { "assigned_admin_id": 5 }
  ```
  - Marketing stage: target must be active and have
    `marketing.leads.prospector` or `marketing.leads.prospector-head`, and must
    not have `marketing.leads.prospector-manager` or `marketing-team-lead`;
    otherwise `422` on `assigned_admin_id`.
  - Sale stage: target must be active and have `sales.leads.negotiate` or
    `sales.leads.super-negotiator`, and must not have `sales-manager`;
    otherwise `422` on `assigned_admin_id`.
    Reassigns the lead negotiator, upserts the customer-unit negotiator binding,
    and updates `expert_id` on the lead's `scheduled` sales meetings.
  - On a pending-assignment lead, assigning a marketing specialist releases the
    `team_lead` assignment row, clears `is_pending_assignment`, and starts the
    specialist's `funnel_1_1` assignment + SLA.
- **Assignee picker** — `GET /admin/admins?lead_permission=prospector` returns
  active admins with `marketing.leads.prospector` or
  `marketing.leads.prospector-head`, excluding managers and
  `marketing-team-lead`.

### Pools & marketing settings

- `marketing.leads.pools.view` — list the lead and marketing cold pools via
  `GET /admin/leads` (scoped to those stages) and `GET /admin/leads/pool-stats`
  (counts are scoped by `LeadAccess::scopeLeadsForView`).
- `marketing.leads.pools.manage` — pool actions on lead/marketing cold-pool
  leads: `POST /admin/leads/{lead}/return-to-pool` (returns `422
  lead_sale_stage_not_poolable` for sale stages/`invoiced` and `422
  lead_crm_cold_not_poolable` for CRM cold-pool leads) and
  `POST /admin/leads/{lead}/assign-marketing-specialist`. Manual reject is
  governed by `can_manage` (see above), not by `pools.manage` alone.
- `marketing.leads.death-pool.view` / `marketing.leads.death-pool.manage` -
  the death pool (`استخر خاموش`). Non-CRM death-pool leads are visible only to
  admins with `marketing.leads.death-pool.view`/`manage` (seeded to
  `marketing-team-lead`; super-admin and `system-manager` have them via wildcard
  permissions); other admins do not see non-CRM `death_pool` rows in
  `GET /admin/leads` or pool stats. CRM-origin death-pool leads
  (`cold_pool_source = crm`) are additionally viewable read-only by admins with
  `marketing.leads.view` / `marketing.leads.manage` / `marketing.leads.pools.view`,
  by `crm.leads.pools.view`/`manage`, and by the owning CRM specialist
  (`crm.leads.cartable.manage.own`). `manage` covers
  `POST /admin/leads/{lead}/return-to-cold-pool` (non-permanent, non-CRM leads
  only); managing a CRM-origin death-pool lead requires
  `marketing.leads.death-pool.manage`. `revive` and manual `reject` are not
  allowed from the death pool (`422 manual_cold_not_allowed` for reject).
- `crm.leads.pools.view` / `crm.leads.pools.manage` - the CRM cold pool
  (`cold_pool_source = crm`, stage `cold_pool`) and CRM-origin death-pool leads
  (read-only). `view` lists both; CRM cold-pool leads are excluded from
  marketing lead lists (`marketing.leads.view`/`manage`, `marketing.leads.pools.view`).
  `manage` covers `POST /admin/leads/{lead}/assign-crm-specialist` (seeded to
  `crm-manager`).
  A CRM specialist who owns the lead (`crm.leads.cartable.manage.own`) can view
  it read-only.
- `marketing.settings.view` / `marketing.settings.manage` — input sources and
  lead categories (`/admin/input-sources`, `/admin/lead-categories`).
- `marketing.showroom.view` / `marketing.showroom.manage` — weekly hours and
  showroom rules (`/admin/showroom/weekly-hours`, `/admin/showroom/rules`).
- `marketing.showroom-slots.view` / `marketing.showroom-slots.manage` —
  showroom slots and availability (`/admin/showroom-slots`).

### Cold pool source

`leads.cold_pool_source` (`sales` | `marketing` | `crm` | null) records where a
cold-pool lead came from:

- Rejecting a lead from a sale stage (`funnel_3` or later, `cancelled`) sets
  `cold_pool_source = sales` and notifies `sales.leads.super-negotiator`
  (`lead_sent_to_cold_pool`).
- Rejecting a marketing-stage lead sets `cold_pool_source = marketing`.
- Rejecting a CRM-origin lead sets `cold_pool_source = crm` and notifies
  `crm.leads.pools.manage` (`lead_sent_to_cold_pool`). A lead is CRM-origin when
  `cold_pool_source = crm`, `crm_referred_at` is set, or `crm_specialist_id` is
  set (`Lead::isCrmOrigin()`, exposed as `LeadResource.is_crm_origin`).
- `LeadResource` exposes `cold_pool_source` and `is_crm_origin`.
- `GET /admin/leads?cold_pool_source=marketing|sales|crm` filters by source
  (`marketing` also matches `null`).
- A `sales`-sourced cold-pool lead is managed by `sales.leads.super-negotiator`
  (not marketing). A `crm`-sourced cold-pool lead is managed by
  `crm.leads.pools.manage` (not marketing). Neither can be sent to evaluation
  (`POST /admin/leads/{lead}/send-to-evaluation` returns `422` on `lead`).
- `POST /admin/leads/{lead}/assign-sales-specialist` (permission
  `sales.leads.super-negotiator`) assigns a `sales`-sourced cold-pool lead to an
  active assignable negotiator (`assigned_admin_id`): moves it to `funnel_3`,
  clears `cold_pool_source` and `sla_expired_at`, assigns the negotiator (the
  Funnel 3 timer is restarted when a completed sales meeting exists or the lead
  is fast-track), records a note («... به قیف ۳ بازگشت.»), notifies the
  negotiator (`lead_assigned`), and returns `LeadResource`. Non-sales cold leads
  or non-negotiator targets return `422`.
- `POST /admin/leads/{lead}/assign-marketing-specialist` (marketing cold pool;
  `marketing.leads.pools.manage` or `marketing.leads.manage`) body
  `{ "assigned_admin_id": id }`: target must be an active assignable prospector;
  moves the lead back to its previous marketing stage (latest
  `prospector`/`team_lead` assignment stage, default `funnel_1_1`), clears
  `cold_pool_source`, assigns the prospector, records a note, notifies the
  specialist (`lead_assigned`), and returns `LeadResource`.
- `POST /admin/leads/{lead}/assign-crm-specialist` (CRM cold pool;
  `crm.leads.pools.manage`) body `{ "assigned_admin_id": id }`: target must be
  an active `crm-specialist`; moves the lead back to its previous CRM stage
  (latest `crm_specialist` assignment stage, default `funnel_2_2`), clears
  `cold_pool_source`, sets `crm_specialist_id` and `crm_referred_at` (if null),
  assigns the specialist, records a note, notifies the specialist
  (`lead_assigned`), and returns `LeadResource`.
- `GET /admin/leads/{lead}/previous-lead` returns the `LeadResource` of
  `previous_lead_id` (`404 no_previous_lead` when none/missing).
- `GET /admin/leads/{lead}/previous-leads` returns the chain of previous leads
  (up to 20, newest first) as
  `[{ lead: LeadResource, notes: LeadNoteResource[], meetings: [{ id, route,
  route_label, date, time, status, status_label, expert, no_show_reason,
  result }] }]`.
- `LeadResource` exposes `previous_lead_id`, `previous_lead` (when loaded:
  `{ id, full_name, lead_code, stage, stage_label }`) and `can_return_to_cold`
  (true only for a non-permanent, non-CRM death-pool lead when the actor has
  `marketing.leads.death-pool.manage`).

### Unified evaluation — Lead & Customer (`input-requests`)

All leads at `stage = lead` enter the single evaluation queue
`GET /admin/input-requests`.

**Lead creation**
- Marketing create (`POST /admin/leads`) always creates a normal lead at
  `lead` stage. Existing customers are linked during evaluation
  (`existing_customer_id` / similar customers).
- CRM add-lead (`POST /admin/customers/{customer}/leads`) creates a lead for an
  existing customer + organization unit that has a negotiator binding. The lead
  enters the same evaluation queue at `lead` stage with `customer_locked = true`.
  A lead created by a CRM specialist stores `crm_specialist_id`; for these
  CRM-originated leads only `crm_cartable` and reject are allowed (the other
  evaluation actions are disabled/blocked) and CRM referral does not require a
  prior delivered+evaluated order.
- Only valid negotiators (`sales.leads.negotiate` or
  `sales.leads.super-negotiator`) are accepted/returned for
  `customer_unit_negotiators` bindings; invalid bindings are ignored.
- `GET /admin/customers/{customer}/units-with-negotiator` returns the eligible
  units (`organization_unit`, `admin`). Permission: `crm.customers.manage` or
  `crm.customers.request-lead`; a caller without `crm.customers.manage` only
  sees units bound to them. The endpoint returns `403` for other permissions
  (including `crm.leads.view`).
- CRM add-lead requires `crm.customers.manage` or `crm.customers.request-lead`
  (the latter only for a unit bound to the acting CRM specialist); the selected
  unit must have a negotiator binding. Leads created by a CRM specialist store
  `crm_specialist_id` and appear in their CRM cartable under «در انتظار
  ارزیابی» (`stage = lead`).

**Evaluation actions** (`POST /admin/input-requests/{lead}/approve`)
`action` is required; `pool` is required except for `crm_cartable`.
- `assign_specialist` — only when the lead has an attached marketing specialist
  (active prospector assignment or eligible `admin_id`). Keeps that specialist,
  moves to `funnel_1_1` and records the evaluation note/notification.
- `team_lead` — only when no marketing specialist is attached; requires
  `team_lead_id` (active admin with role `marketing-team-lead`). Records the
  team lead as assignment-responsible only (`lead_assignments.role = team_lead`,
  no SLA deadline/timer), moves the lead to `funnel_1_1` **without owner**
  (`admin_id = null`), records the note «لید توسط {evaluator} در {date} در
  انتظار تخصیص کارشناس است (مسئول تخصیص: {teamLeadName}).» and notifies the
  team lead («لید «{customer}» در انتظار تخصیص کارشناس است»). Such leads are in
  pending assignment (`is_pending_assignment = true`): excluded from random
  `POST /admin/leads/request`, cannot be taken (`can_take = false`, `403`), and
  `can_manage = false` until a supervisor assigns a marketing specialist via
  `PUT /admin/leads/{lead}/assignee` (which releases the `team_lead` row and
  transfers ownership + SLA).
- `random_pool` — only when no marketing specialist is attached; moves to
  `funnel_1_1` with `admin_id = null`, releases active assignments, records a
  note and notifies team leads (`prospector-head`). These leads are picked via
  `POST /admin/leads/request`, which only selects `funnel_1_1` leads with
  `admin_id = null` and no active `team_lead` assignment.
- `crm_cartable` — requires a delivered order with a completed qualification
  for the same customer + organizational unit (the invoice's stored
  `organization_unit` snapshot; legacy invoices with a null snapshot fall back
  to the lead's contact unit) and a bound CRM specialist
  (`customer_unit_crm_specialists`). Sets `stage = funnel_2_1`,
  `crm_referred_at`, `crm_specialist_id`, assigns the CRM specialist
  (`role = crm_specialist`) and places the lead in their CRM cartable.
- `negotiator_id` (optional, any approve action) validates the admin with
  `sales.leads.negotiate` / `sales.leads.super-negotiator` and upserts
  `customer_unit_negotiators` for the resolved customer + unit.

**Reject** (`POST /admin/input-requests/{lead}/reject`)
- `destination`: `cold_pool` or `death_pool` (default `death_pool`).
- Requires `rejection_reason_id`; optional `rejection_notes`; releases the
  active assignment, records a note and notifies the prospector.

**CRM lead cartable**
- `GET /admin/crm/leads/my` — referred leads (`crm_referred_at` not null) in
  `funnel_2_1` / `funnel_2_2` plus pending-evaluation leads (`stage = lead`,
  `crm_specialist_id` not null). Permission: `crm.leads.cartable.view`,
  `crm.leads.cartable.manage` (all) or `crm.leads.cartable.manage.own` (own
  only). Query: `stage=lead|funnel_2_1|funnel_2_2`; `mine=1` filters to
  `admin_id = current admin` or `crm_specialist_id = current admin`.
- `GET /admin/crm/leads/stats` returns `{ total, pending_evaluation, funnel_2_1,
  funnel_2_2 }` with the same scoping.
- Both cartable endpoints return `403` for role `crm-manager`; super-admin
  keeps access.
- Cold-pool leads are not listed in the CRM cartable. A CRM specialist sees
  their own leads (including their assigned customer units' cold-pool leads) in
  the leads control center `GET /admin/leads` / `GET /admin/leads/stats`
  (scoped by `LeadAccess::scopeLeadsForView`); cold-pool rows there are
  view-only.
- Role `crm-specialist` has `crm.leads.cartable.manage.own` (personal cartable,
  own leads only); `crm-manager` also has the permission seeded but its cartable
  endpoints are closed (`403`). View/manage-all is reserved for
  super-admin/system-manager.
- Lead read/write endpoints accept cartable permissions for referred leads and
  own pending-evaluation leads (`manage.own` only for own leads).

**Handoff (2-2→3)**
- If a negotiator binding exists for the customer + org unit, the lead is
  assigned to that negotiator (`admin_id`) and the meeting is created with
  `expert_id = negotiator`. Otherwise the lead stays unassigned (claimable via
  `POST /admin/sales/request`).

**Customer lock**
- `customer_locked = true` when the lead is linked to an existing customer
  (CRM add-lead or evaluation assigning an existing customer via
  `existing_customer_id`).
- When locked, the 1-1→2-1 advance does not update customer/address fields;
  only the contact person fields (phone, position, email) are editable.

**Negotiator binding**
- `customer_unit_negotiators` (`customer_id`, `organization_unit`, `admin_id`,
  `assigned_by`, `assigned_at`) is the single source of truth. It is upserted by
  `POST /admin/sales/request` and by evaluation approval with `negotiator_id`.

### Cartable (`GET /admin/leads/my`)

The acting admin's marketing cartable: leads in the marketing stages (`lead`,
`funnel_1_1`, `funnel_2_1`, `funnel_2_2`).

- `marketing.leads.prospector` — only leads assigned to self.
- `marketing.leads.prospector-head` / `marketing.leads.prospector-manager` —
  only leads assigned to self (cartable is always person-specific).
- `marketing.leads.view` (without a prospecting role) — own leads.

Query: `stage`, `exclude_stage`, `pool`, `admin_id`, `search`, `page`, `per_page`.

- `exclude_stage` — optional stage value. When present, that stage is omitted.
  Pass `exclude_stage=lead` to hide not-yet-evaluated leads (they stay in the
  evaluation queue, `GET /admin/input-requests`).
- `admin_id` — ignored for the cartable; use `GET /admin/leads` for the full
  listing.

### New lead fields
`lead_type` (`pull`/`push`), `interaction_type` (`phone`/`in_person`/`direct`),
`connection_type` (`showroom`/`customer_site`/`fast_track`), `request_category`
(`lead_categories`), `request_title`, `lead_code`, `referrer_name`,
`referrer_phone`, `other_channel_name`, `created_by`.
Removed: `is_outbound`, `interaction_status`, `lead_goal`, `occasion`,
`time_lead_needs_to_order`, `deadline`, `sla_minutes`.
`pre_invoice_code` → `lead_code`.

### Funnel 3-1 — product/goods completion
- `GET /admin/leads/{lead}/items?type=` — tabbed listing + `summary`
  (adds `priced` = items with status `priced`).
- `GET /admin/leads/{lead}/items/{item}` — single row (bundle components).
- `POST /admin/leads/{lead}/items` — add a draft row
  (`type`: `product`|`bundle`|`custom_product`|`blueroom`). Bundles accept
  `selections.alternatives[]` (`bundle_bom_item_id`, `product_id`) to apply
  chosen alternatives to the exploded components.
- `PUT/DELETE /admin/leads/{lead}/items/{item}` — only while the item is
  `draft`; otherwise `422 item_locked`.
- `POST /admin/leads/{lead}/items/proceed` — batch-create price inquiries +
  data entry requests. An inquiry is created when a part has no valid supply
  price **or** its quantity exceeds the chosen supplier's max cap — see
  [`25-price-inquiries.md`](25-price-inquiries.md) §Proceed rules.
- `POST /admin/leads/{lead}/items/{item}/sync-price-inquiries` — retry. Sets
  the item to `pending_price` when an inquiry was created, else `priced`;
  `custom_product` creates a data-entry request and sets `awaiting_data_entry`.
- `LeadItemResource` adds `approved_unit_price`, `approved_total_price`,
  `approved_price_expires_at` (Jalali date) for `priced`, `pending_price`, and
  `awaiting_supply_price` items (bundle = sum of component prices; expiry =
  latest component expiry; `custom_product` resolves the product assigned by its
  data-entry request).
- `LeadItemResource` also adds `sale_unit_price` and `sale_total_price` for the
  same statuses (product `salePriceRial()`; bundle `sale_price`).
- Saving a supply quote for a lead-item-linked price inquiry syncs status:
  an `awaiting_supply_price` item becomes `pending_price`; a bundle component
  inquiry (`lead_item_component_id`) moves that component from `pending_price`
  to `priced`.
- `GET /admin/sales/bundles` — bundle select.
- `GET /admin/sales/price-inquiries?lead_id=&lead_item_id=&product_id=&status=` — results.
- Data entry: `GET /admin/data-entry-requests`, `POST .../{id}/assign`,
  `POST .../{id}/cancel`.
  - `GET` endpoints require `data-entry-requests.view`.
  - `assign` / `cancel` require `data-entry-requests.manage`.
  - `cancel` accepts optional `{ "cancellation_notes": "..." }`; when sent it
    must be a non-empty string (whitespace-only returns `422` on
    `cancellation_notes`). Stored on the request and returned in
    `DataEntryRequestResource`.
- `GET/POST/PUT/DELETE /admin/lead-categories` (`marketing.settings.view` /
  `marketing.settings.manage`).

### Funnel 3 not interested (informational)

When no items are added, the sales person can record a «customer not interested»
reason. This is **information only** — it does not reject the lead or change the
stage; the lead stays in `funnel_3` until the code is consumed.

Reason list: `GET /admin/lead-rejection-reasons?context=lead_not_interested`
→ `{ id, title }[]` (active reasons). The seeded reasons are **product-related**:
«محصولات تنوع ندارد», «قیمت محصولات مناسب نیست», «کیفیت محصولات مناسب نیست»,
«محصولات مورد نیاز موجود نیست», «محصولات با نیاز مشتری مطابقت ندارد»,
«حداقل سفارش محصولات بالاست», «زمان تحویل محصولات مناسب نیست».

Save / issue code in Funnel 3 (`POST /admin/leads/{lead}/advance`):

`POST /admin/leads/{lead}/advance`

```json
{
  "not_interested_reason_id": 12,
  "not_interested_notes": "تماس گرفته شد، علاقه‌ای نداشت",
  "information_discrepancy": true,
  "information_discrepancy_notes": "اطلاعات محصولات با سفارش مطابقت ندارد.",
  "purchase_volume": 100,
  "total_budget": 5000000
}
```

- `not_interested_reason_id` — nullable, must be an active `rejection_reasons`
  row with `context = lead_not_interested`.
- `not_interested_notes` — nullable string.
- `information_discrepancy` — optional boolean (default `false`). When `true`,
  `information_discrepancy_notes` is **required** (string, max 2000). When
  `false`, the notes are cleared to `null`.
- `purchase_volume` / `total_budget` - required on Funnel 3 saves.
- There is no separate issue-code endpoint: sending both `purchase_volume` and
  `total_budget` on this endpoint generates the unique 5-digit `lead_code` when
  the lead has none (`GenerateLeadCodeAction`), and the lead stays in
  `funnel_3`. No other endpoint (including `/sales/leads/{lead}/finalize`)
  generates `lead_code` from previously stored values.
- Stored on `leads.not_interested_reason_id` / `leads.not_interested_notes` and
  `leads.information_discrepancy` / `leads.information_discrepancy_notes`.
- The lead stays in `funnel_3` and gets its `lead_code` when both purchase
  fields are sent (if not already set); no rejection/cold-pool stage is set and
  the discrepancy does **not** block the save.
- `LeadResource` returns `not_interested_reason { id, title } | null`,
  `not_interested_notes`, `information_discrepancy` (bool) and
  `information_discrepancy_notes` (string|null).

### Information gate (Funnel 3)

`POST /admin/leads/{lead}/information-gate`

Saves the one-time «آیا اطلاعات درست است؟» gate without changing the stage:

```json
{
  "information_discrepancy": true,
  "information_discrepancy_notes": "اطلاعات محصولات با سفارش مطابقت ندارد."
}
```

- Only allowed when `stage = funnel_3`; otherwise `422 invalid_stage`.
- Sets `information_discrepancy`, `information_discrepancy_notes` (cleared when
  `false`) and `information_gate_completed_at = now()` (only the first time).
- `LeadResource` exposes `information_gate_completed` (bool).
- Saving in Funnel 3 (including issuing the code) also marks the gate completed
  if it was not saved.

### Discrepancy review (Marketing team lead)

Only the `marketing-team-lead` role (and super-admin) can review a discrepancy,
in **any stage** (including `cold_pool`, `death_pool`, `funnel_4`, `funnel_5`,
`invoiced`, etc.). The UI shows a yellow «بررسی» button wherever an unresolved
discrepancy exists (lead tables, cartables, lead detail and funnel wizard);
clicking it opens a two-step modal on the same page: «آیا مغایرت را تأیید
می‌کنی؟» (بله/خیر) and, on «بله», the correction form.

Badges: before review (`information_discrepancy_status = null`) a yellow
«مغایرت» badge is shown in lead tables, cartables and funnel views. After
review (confirmed or rejected) no badge is shown in tables, cartables or other
funnels; only the Funnel 3 lead detail and Funnel 3 wizard keep a simple yellow
«مغایرت» badge when `information_discrepancy_status` is `confirmed` or
`rejected`. The «مغایرت تأیید شد» / rejected labels are removed.

**Unresolved discrepancy:** `information_discrepancy = true` and either
`information_discrepancy_status = null` or
`information_discrepancy_status = confirmed` with
`information_discrepancy_corrected_at = null`. It is cleared by «خیر» (tag
removed) or by «بله» + saving the corrections. An unresolved discrepancy no
longer locks workflow actions (see below).

Endpoints:

- `POST /admin/leads/{lead}/discrepancy-review` — body `{ "confirmed": true|false }`
- `PUT /admin/leads/{lead}/discrepancy-customer` — correct customer/lead data
  (Funnel 1 to 2) after confirmation.

Rules:

- Allowed in any stage when `information_discrepancy = true`; other roles
  receive `403`. Review can be done only once: when
  `information_discrepancy_status` is `confirmed` or `rejected`,
  `POST discrepancy-review` returns `422 already_reviewed` and
  `can_review_discrepancy = false`.
- `confirmed = true`: sets `information_discrepancy_status = confirmed`,
  `information_discrepancy_reviewed_at/by`, keeps the discrepancy tag/notes,
  adds a lead note, and enables the edit form
  (`can_edit_discrepancy_customer = true`). In `cold_pool`:
  - a non-CRM lead is moved to `death_pool` with `death_pool_permanent = false`
    (returnable by `marketing.leads.death-pool.manage`), active assignment
    released, `admin_id = null`;
  - a CRM-origin lead stays in `cold_pool` with `cold_pool_source = crm` and
    is corrected in place by the team lead via
    `PUT /admin/leads/{lead}/discrepancy-customer` (no new lead is created).
- `confirmed = false`: removes the tag (`information_discrepancy = false`,
  `information_discrepancy_notes = null`), records status `rejected` with
  reviewer/time, and writes a lead note preserving the original discrepancy
  text. The lead is unlocked immediately and stays in its current stage
  (`cold_pool` stays `cold_pool`, never moved to death pool).
- **After saving corrections for a `cold_pool` / `death_pool` lead** (confirmed
  discrepancy): the lead stays in its current stage in place; it is NOT moved to
  `death_pool` permanently and an already returnable death-pool lead remains
  returnable (`return-to-cold-pool` / `revive` work as for any non-permanent,
  non-CRM lead). Leads in other stages (e.g. `funnel_3`) are also updated in
  place. Discrepancy leads are corrected only in place via
  `PUT /admin/leads/{lead}/discrepancy-customer`.
- `PUT discrepancy-customer` is allowed only once, when the discrepancy is
  `confirmed` and `information_discrepancy_corrected_at` is still `null`
  (`can_edit_discrepancy_customer = true`). After the first successful save,
  `can_edit_discrepancy_customer` becomes `false` and any further attempt
  returns `422 discrepancy_already_corrected`. It updates the contact (name, phone/phones, organizational
  position, email), customer (trade name, industry, other industry, number of
  employees, organization email), organizational unit (validated for unit
  availability and synced onto active assignment snapshots), default address,
  lead creation info, Funnel 2-1 fields,
  and Funnel 2-2 connection/scheduling (for sale stages: syncing
  `sales_meetings` and reserving/releasing the showroom slot),
  recalculates the lead score, and sets `information_discrepancy_corrected_at`
  (which clears the unresolved state). The correction note body is
  `اطلاعات مشتری در پی تأیید مغایرت توسط تیم لید مارکتینگ اصلاح شد.` followed
  by one line per scoring field whose value changed in this correction
  (`حوزه کاری این بود: {old}`, `سمت سازمانی این بود: {old}`,
  `اندازه سفارش این بود: {old}`, `قصد خرید این بود: {old}`, plus
  `نوع لید` / `نوع تعامل` / `نوع ارتباط` / `کانال ورودی` / `دسته لید` when
  that dropdown is marked scored in `marketing.dropdowns`), using Persian
  labels; lines with an empty old value or an unchanged value are omitted.
  The last line is always `امتیاز لید این بود: {previous score}` (score before
  recalculation).
- Locked fields: `legal_name` and `organization_name`; sending them returns
  `422` (`prohibited`). `trade_name` and `organizational_unit` are editable.
- Once the information gate is completed (`information_gate_completed_at` is
  set), a Funnel 3 save (`POST /admin/leads/{lead}/advance`) cannot overwrite
  `information_discrepancy` / `information_discrepancy_notes`.
- **No action lock:** an unresolved discrepancy does not block workflow
  mutations. All lead actions (`advance`, `reject`, `send-to-evaluation`,
  `send-to-death-pool`, `return-to-cold-pool`, `return-to-pool`, `complete`,
  `schedule`, `invoice`, `sales/leads/{lead}/*`, `sales-meetings/{meeting}/*`,
  `input-requests/{lead}/approve|reject`), random lead requests
  (`RequestLeadAction`, `RequestSalesLeadAction`), and pre-invoice creation
  remain allowed. The discrepancy badge/review/correction flow is unchanged.
- `LeadResource` and `SalesMeetingResource.lead` expose
  `has_unresolved_discrepancy`; `LeadResource` also exposes
  `information_discrepancy_status`, `information_discrepancy_reviewed_at`,
  `information_discrepancy_reviewed_by`,
  `information_discrepancy_corrected_at`, `can_review_discrepancy` and
  `can_edit_discrepancy_customer`.

- **Notifications:** registering a new unresolved discrepancy (`information-gate`
  or the first Funnel 3 save) sends `lead_discrepancy_registered` once to active
  `marketing-team-lead` admins (actor excluded). Accepting or rejecting in
  `POST /admin/leads/{lead}/discrepancy-review` sends
  `lead_discrepancy_reviewed` (`result = accepted|rejected`) to the lead's sales
  expert (active negotiator assignment, fallback `lead.admin`; captured before
  a cold-pool assignment is released) and active
  `sales.leads.super-negotiator` admins (reviewer excluded). Both follow
  `notification_settings` (`enabled` and `roles`).

### Request bodies (v2)

`POST /admin/leads` / `PUT /admin/leads/{lead}`:
```json
{
  "trade_name": "شرکت الف",
  "organizational_unit": "marketing",
  "full_name": "علی رضایی",
  "phone_type": "phone",
  "phone": "09120000000",
  "phone_extension": null,
  "phones": [
    { "type": "fixed", "number": "02112345678", "extension": "123" }
  ],
  "lead_type": "pull",
  "interaction_type": "phone",
  "input_source_id": 1,
  "referrer_name": null,
  "referrer_phone": null,
  "other_channel_name": null,
  "note": "یادداشت اختیاری"
}
```
- **Required:** `trade_name`, `organizational_unit`, `full_name`, `lead_type`,
  `interaction_type`, `input_source_id`.
- **Conditional:** `referrer_name` + `referrer_phone` when the channel has
  `requires_referrer`; `other_channel_name` when `requires_other_name`.
- **Optional:** `phone_type`, `phone`, `phone_extension`, `phones[]`, `note`
  (creates a `Note` row).
- **Server-set:** `created_at`, `id` (lead number), `created_by` (enterer).
- The customer is created with `trade_name` (`legal_name = trade_name` placeholder;
  the legal name is completed in the shop step).

### Contact phone (type + extension)

The lead's contact person (`customer_user`) can have one **primary** phone plus
any number of **additional** phones. Each phone is stored in
`customer_user_phones` with `type`, `number`, and an optional `extension`.

`POST /admin/leads` / `PUT /admin/leads/{lead}` accept:

| Field | Type | Rules |
|---|---|---|
| `phone_type` | string | optional, `phone` (همراه/mobile) or `fixed` (ثابت/landline). Defaults to `phone` when `phone` is sent without a type. |
| `phone` | string | optional on create / `sometimes` required on update. Digits only: mobile `09xxxxxxxxx` or landline `0` + 9–10 digits (no dashes/spaces). The primary phone number. |
| `phone_extension` | string | optional, 1–5 digits. **Only allowed when `phone_type = fixed`**; omit or send `null` for `phone`. |
| `phones` | array | optional. Additional phones for the same contact (the primary is the flat fields above). |
| `phones[].type` | string | required, `phone` or `fixed`. |
| `phones[].number` | string | required, digits only: mobile `09xxxxxxxxx` or landline `0` + 9–10 digits. |
| `phones[].extension` | string | optional, 1–5 digits. **Only allowed when `phones[].type = fixed`**. |

Rules:

- `phone_type` / `phone` / `phone_extension` describe the **primary/default**
  phone. It is upserted on the contact's `customer_user_phones` row
  (`is_default = true`) and mirrored to `users.phone_number` for search.
- `phones[]` is the **additional** phone set. When sent, it **replaces** the
  contact's non-default phones (the primary is untouched). Omit it to leave the
  additional phones unchanged.
- `phone_extension` is nullable even for `fixed`; send `null`/omit when there is
  no extension.
- `referrer_phone` is **not** part of this contract: it stays a single string
  with no type/extension, and must be a mobile number `09xxxxxxxxx`.
- Example (fixed primary + one additional mobile + one additional fixed):

  ```json
  {
    "full_name": "علی رضایی",
    "phone_type": "fixed",
    "phone": "02112345678",
    "phone_extension": "123",
    "phones": [
      { "type": "phone", "number": "09120000000" },
      { "type": "fixed", "number": "02187654321", "extension": "456" }
    ]
  }
  ```

- Validation errors:
  - `422 phone_extension` when `phone_extension` is sent and `phone_type` is not
    `fixed`.
  - `422 phones.{index}.extension` when an additional phone's extension is sent
    and its `type` is not `fixed`.
  - `422 phone` / `phones.{index}.number` when a number does not match the
    digits-only Iranian phone format; `422 phone_extension` /
    `phones.{index}.extension` when an extension is not 1–5 digits.
  - `422 referrer_phone` when it is not a mobile number `09xxxxxxxxx`.

See `docs/validation-formats.md` for the full format table.

`POST /admin/leads/{lead}/advance` (stage-specific fields):
- 1-1→2-1: contact + customer + address (see **Funnel 1-1 → 2-1** below).
- 2-1→2-2: `order_size` (**required**), `purchase_intent`, `request_category_id`,
  `request_title` (**required**). The 2-1 data is saved and the score recalculated;
  if the resulting level is `stone`, the lead stays in `funnel_2_1` and the
  endpoint returns `422` on `level` (see **Funnel 2-1 → 2-2 (Stone gate)**).
- 2-2→3-1: `connection_type`, `customer_site_suggested_date/time`,
  `customer_site_address`, `showroom_slot_id`. For `connection_type =
  customer_site`, `customer_site_suggested_date`, `customer_site_suggested_time`
  and `customer_site_address` are **required**; for `connection_type =
  showroom`, `showroom_slot_id` is **required**.
- 3-1→3-2: `not_interested_reason_id`, `not_interested_notes`,
  `information_discrepancy`, `information_discrepancy_notes` (informational;
  product/goods completion is via `/items`).
- Funnel 3 save (code issue): `purchase_volume` (**required**, numeric, ≥ 0),
  `total_budget` (**required**, numeric, ≥ 0) - missing keys return `422`
  unless a `not_interested_reason_id` is sent. Sending them generates
  `lead_code` when missing (the lead stays in `funnel_3`) and marks any
  `scheduled` sales meeting `completed` (see
  [`16-sales-meetings.md`](16-sales-meetings.md)).

### Funnel 1-1 → 2-1 (data completion)

Endpoint: `POST /admin/leads/{lead}/advance` (combined payload; the backend
writes the lead's contact, customer and default address in one transaction).
`PUT /admin/leads/{lead}` + `PUT /admin/customers/{customer}` are **not** used
for this step.

Payload:

| Field | Maps to | Rules |
|---|---|---|
| `phone` | contact `users.phone_number` + default `customer_user_phones` | required, digits only mobile `09xxxxxxxxx` or landline `0` + 9–10 digits, unique per user (ignores the current contact). |
| `phone_type` | default `customer_user_phones.type` | optional, `phone` (همراه) or `fixed` (ثابت); defaults to `phone`. |
| `phone_extension` | default `customer_user_phones.extension` | optional, 1–5 digits; **only when `phone_type = fixed`**. |
| `phones[]` | additional `customer_user_phones` rows | optional; each `{type, number, extension}`; replaces non-default phones. |
| `organizational_position` | contact `customer_user.organizational_position` | required, `OrganizationalPosition` enum. |
| `contact_email` | contact `users.email` | optional, email, max 255, unique per user (ignores the current contact). |
| `industry` | `customers.industry` | required, `Industry` enum. |
| `other_industry` | `customers.other_industry` | **required when `industry = other`**; nullable otherwise (cleared when not `other`). |
| `number_of_employees` | `customers.number_of_employees` | optional, integer, min 0. |
| `organization_email` | `customers.email` | optional, email, max 255. |
| `city_id` | default address `city_id` | required, exists `cities.id`. |
| `address_detail` | default address `address_detail` | required, string. |
| `address_name` | default address `address_name` | optional, max 255. |
| `postal_code` | default address `postal_code` | optional, digits only, exactly 10 digits. |

Rules:

- **Locked customer:** when `customer_locked = true`, the customer/address fields
  (`industry`, `other_industry`, `number_of_employees`,
  `organization_email`, `city_id`, `address_detail`, `address_name`,
  `postal_code`) are **not required** and are ignored; only `phone`,
  `organizational_position` (and optional `contact_email` / `phones[]`) are
  written.
- **Address mapping:** the backend derives `state_id` from `city_id` and updates
  the customer's **default** address (`is_default = true`). If the customer has
  no default address, a new one is created with `is_default = true` and any
  previous default is cleared. `address_name` / `postal_code` fall back to the
  existing default address when omitted.
- **Contact phone:** the primary phone is upserted on the contact's
  `customer_user_phones` row (`is_default = true`) and mirrored to
  `users.phone_number`. `phones[]` is the additional set and replaces non-default
  rows when sent.
- **Receipt date / receiver:** these are **system-captured** (lead `created_at`,
  `created_by`, assignment history) and are **not** payload fields.
- **Moved fields:** `order_size` is captured at **2-1→2-2** (not 1-1);
  `purchase_intent` at **2-1→2-2**; `connection_type`,
  `customer_site_suggested_date/time`, `customer_site_address` and
  `showroom_slot_id` at **2-2→3-1**.
- **422 keys:** `phone`, `organizational_position`, `industry`,
  `other_industry` (when `industry = other`), `city_id`,
  `address_detail`, `postal_code` (when present and not 10 digits); plus
  `phone_extension` / `phones.{index}.extension` when an extension is sent with
  a non-`fixed` type or is not 1–5 digits.
- **SLA reset:** on success the active assignment moves to `funnel_2_1` and its
  `deadline` / `sla_minutes` are recalculated from
  `crm_sla_stages.funnel_2_1.deadline_hours`; the response includes the updated
  `sla_deadline`, `sla_minutes` and `assignments`.

### Funnel 2-1 → 2-2 (Stone gate)

Endpoint: `POST /admin/leads/{lead}/advance`.

- The 2-1 fields (`order_size`, `purchase_intent`, `request_category_id`,
  `request_title`, `other_values`) are applied and the lead score is
  recalculated before deciding whether to advance.
- If the recalculated level is `stone` (`score` below the `silver` threshold),
  the saved fields and new score are kept, the lead stays in `funnel_2_1`, no
  stage-advance side effects run, and the API responds `422` with a validation
  error on `level`:
  «امتیاز لید در سطح Stone است و امکان ادامه به مرحله بعد وجود ندارد.»
- If the active assignment deadline has passed (expired SLA for
  `prospector`/`team_lead`/`crm_specialist`/`negotiator`), the advance is blocked
  with `422` on `lead` and the lead is moved to the cold pool (same as
  `leads:sla`); the frontend refetches the lead.
- Otherwise the lead advances to `funnel_2_2` as usual.
- The score/level badge is displayed on the funnel wizard for stages
  `funnel_2_1` … `funnel_5`; when a Stone attempt is blocked, the frontend
  refetches the lead so the badge shows the saved score/level.

### Funnel 2-2 → 3 (marketing handoff)

Endpoint: `POST /admin/leads/{lead}/advance`.

Payload: `connection_type`, `customer_site_suggested_date`,
`customer_site_suggested_time`, `customer_site_address`, `showroom_slot_id`.
`connection_type` is required for this step (`422` on `connection_type` when
missing). For `customer_site`, the suggested date/time and address are required;
for `showroom`, `showroom_slot_id` is required.

Side effects (all in the same transaction):

- The active marketing assignment (`lead_assignments`, role `prospector`) is
  released: `released_at = now()`, `released_reason = 'handoff'`.
- `leads.admin_id = null`; the lead stays in `funnel_3` and is **claimable**.
- `leads.final_info_submitted_at = now()`.
- A `sales_meetings` row is created (`route = connection_type`, `date`, `time`,
  `status = scheduled`, `expert_id = null`). See
  [`16-sales-meetings.md`](16-sales-meetings.md).
- If a unit negotiator binding exists, the new meeting's `expert_id` is set to
  that negotiator and they are notified (`SalesMeetingCreatedNotification`).
  Exception: a marketing lead that previously returned from sales after a
  no-show (no CRM specialist on the lead) enters the sales pool with no
  negotiator (`expert_id = null`, no unit-negotiator assignment) so any
  negotiator can claim it. Leads with a CRM specialist keep the unit negotiator.
- A no-show on the meeting reopens the lead to `funnel_2_2`, reassigns the
  last active marketing/CRM owner (latest active `prospector`/`team_lead`
  assignment for marketing leads; latest active `crm_specialist` assignment,
  `leads.crm_specialist_id` or the customer-unit CRM binding for CRM leads),
  records the reason in the lead notes, and removes the old meeting and sales
  access to the lead from the sales cartable (flow 16 §4).

After the handoff, marketing has no further action. The lead leaves the
marketing cartable and appears in the sales queue.

### Sales claim (negotiator)

`POST /admin/sales/request` claims a random unassigned lead in a sale stage
(`funnel_3` … `invoiced`) with `admin_id = null`:

- creates a `lead_assignments` row with role `negotiator` and sets
  `leads.admin_id` to the claiming admin;
- sets `expert_id` on the lead's `scheduled` sales meeting(s) to the claiming
  admin (completed/no-show meetings are left untouched).

The «درخواست لید» button on `/dashboard/sales/meetings` calls this endpoint.
See [`16-sales-meetings.md`](16-sales-meetings.md).

`POST /admin/input-requests/{lead}/approve`:
```json
{ "pool": "second_pool", "existing_customer_id": null }
```

`POST /admin/leads/{lead}/items`:
```json
{ "type": "product", "product_id": 55, "quantity": 100 }
{ "type": "bundle", "bundle_id": 7, "quantity": 100 }
{ "type": "custom_product", "custom_name": "ماگ لوگو", "custom_photo_media_id": 91, "quantity": 100 }
{ "type": "blueroom", "quantity": 1 }
```
`POST /admin/leads/{lead}/items/proceed` → `{ "data": { "price_inquiries": 9, "data_entry_requests": 1 } }`.

`POST /admin/lead-categories`:
```json
{ "name": "کمپین تبلیغاتی", "is_active": true }
```

### Response envelopes (v2)

All success responses use `{ "data": ... }`. Item / data-entry / category
endpoints wrap the resource under a **keyed** object.

| Endpoint | Status | Response |
|---|---|---|
| `POST /admin/leads` | 200 | `{ "data": LeadResource }` |
| `PUT /admin/leads/{lead}` | 200 | `{ "data": LeadResource }` |
| `POST /admin/leads/{lead}/advance` | 200 | `{ "data": LeadResource }` |
| `POST /admin/leads/{lead}/take` | 200 | `{ "data": LeadResource }` |
| `PUT /admin/leads/{lead}/assignee` | 200 | `{ "data": LeadResource }` |
| `POST /admin/input-requests/{lead}/approve` | 200 | `{ "data": LeadResource }` |
| `POST /admin/leads/{lead}/items` | 201 | `{ "data": { "item": LeadItemResource } }` |
| `GET /admin/leads/{lead}/items?type=` | 200 | `{ "data": { "items": [LeadItemResource], "summary": { "products", "bundles", "custom_products", "pending_price", "priced", "awaiting_data_entry" } } }` |
| `GET /admin/leads/{lead}/items/{item}` | 200 | `{ "data": { "item": LeadItemResource } }` |
| `PUT /admin/leads/{lead}/items/{item}` | 200 | `{ "data": { "item": LeadItemResource } }` |
| `DELETE /admin/leads/{lead}/items/{item}` | 200 | `{ "data": { "message": "حذف شد" } }` |
| `POST /admin/leads/{lead}/items/proceed` | 200 | `{ "data": { "price_inquiries": int, "data_entry_requests": int } }` |
| `POST /admin/leads/{lead}/items/{item}/sync-price-inquiries` | 200 | `{ "data": { "item": LeadItemResource } }` |
| `GET /admin/data-entry-requests` | 200 | `{ "data": [DataEntryRequestResource], "meta": {...} }` |
| `GET /admin/data-entry-requests/{request}` | 200 | `{ "data": { "data_entry_request": DataEntryRequestResource } }` |
| `POST /admin/data-entry-requests/{request}/assign` | 200 | `{ "data": { "data_entry_request": DataEntryRequestResource } }` |
| `POST /admin/data-entry-requests/{request}/cancel` | 200 | `{ "data": { "data_entry_request": DataEntryRequestResource } }` |
| `GET /admin/lead-categories` | 200 | `{ "data": [LeadCategoryResource] }` |
| `POST /admin/lead-categories` | 201 | `{ "data": { "lead_category": LeadCategoryResource } }` |
| `PUT /admin/lead-categories/{leadCategory}` | 200 | `{ "data": { "lead_category": LeadCategoryResource } }` |
| `DELETE /admin/lead-categories/{leadCategory}` | 200 | `{ "data": { "message": "حذف شد" } }` |

### `LeadResource` — contact phone fields

The lead list/show and every lead mutation return the saved phone type and
extension so the edit view can restore the toggle:

| Field | Meaning |
|---|---|
| `phone` | primary phone number (`users.phone_number`, mirrored from the default phone). |
| `phone_type` | `phone` (همراه) or `fixed` (ثابت); `null` when no phone is saved. |
| `phone_type_label` | localized label (`همراه` / `ثابت`). |
| `phone_extension` | primary phone extension, or `null`. |
| `phones[]` | all saved phones for the contact: `{ id, type, type_label, number, extension, is_default }`. The default (primary) phone is included; `is_default = true` marks it. |

`phones[]` is returned when the contact's phones are loaded (lead list/show and
all lead mutations). `phone` / `phone_type` / `phone_extension` are the primary
phone convenience fields.

`LeadResource` also returns `not_interested_reason { id, title } | null`,
`not_interested_notes`, `information_discrepancy` (bool) and
`information_discrepancy_notes` (string|null) (the 3-1 informational reason and
discrepancy).

Lead correction / chain fields:

| Field | Meaning |
|---|---|
| `is_crm_origin` | bool — lead came from the CRM channel (`cold_pool_source = crm`, `crm_referred_at` set, or `crm_specialist_id` set). |
| `previous_lead_id` | id of the lead this lead was corrected from, or `null`. |
| `previous_lead` | when loaded (lead show): `{ id, full_name, lead_code, stage, stage_label }` or `null`. |
| `can_return_to_cold` | bool — true only for a non-permanent, non-CRM `death_pool` lead when the actor has `marketing.leads.death-pool.manage`. |

Cartable/lead cards also include `can_take`, `can_assign`, `can_manage`, and
`is_pending_assignment` (booleans) for the acting admin; see **Lead creation,
cartable & assignment permissions** above. `is_pending_assignment` is the same
condition counted by `GET /admin/leads/stats` (`pending_assignment`) and
filtered by `GET /admin/leads?pending_assignment=1`.

`LeadItemResource`: `id, type, product{id,name,featured_image}|null,
bundle{id,name,featured_image}|null, custom_name, custom_photo_media_id,
custom_photo_url, quantity, status, price_status, approved_unit_price,
approved_total_price, approved_price_expires_at, sale_unit_price,
sale_total_price, components[], data_entry_request|null`.
`LeadItemComponentResource`: `id, product{id,name,featured_image}|null, quantity, status, price_status`.
`DataEntryRequestResource`: `id, name, photo_media_id, photo_url, quantity, status,
cancellation_notes, product{id,name}|null, assigned_to`.
`LeadCategoryResource`: `id, name, slug, is_active`.

- `approved_*` is populated only when `status` is `priced`, `pending_price`, or
  `awaiting_supply_price` (`null` otherwise or when no valid price exists).
  `custom_product` resolves the product assigned by its data-entry request.
- `sale_unit_price` / `sale_total_price` are the sale price (product
  `salePriceRial()`, bundle `sale_price`) for those same statuses.
- Saving a supply quote updates linked statuses: an `awaiting_supply_price` item
  becomes `pending_price`, and a linked bundle component moves `pending_price`
  to `priced`.
- `product.featured_image` / `bundle.featured_image` are the row image URLs
  (`null` / `""` when none).
- `custom_photo_url` is the uploaded custom-product photo URL (`null` when none).
- `photo_url` is the uploaded data-entry request photo URL (`null` when none).

### Evaluation brief (v2)

`GET /admin/input-requests` (list) and `GET /admin/input-requests/{lead}` (show)
return the evaluation brief. Permission: `marketing.input-requests.view` (or
`marketing.input-requests.manage`). Approve/reject require
`marketing.input-requests.manage`.

The show response includes `lead_detail` (`LeadResource`) and `notes`
(`LeadNoteResource[]`), plus:
- `marketing_specialist`: attached prospector `{ id, full_name } | null`
- `negotiator`: current `customer_unit_negotiators` binding for the customer +
  unit `{ id, full_name } | null`
- `team_leads`: active admins with role `marketing-team-lead`
- `crm_referral`: `{ eligible, crm_specialist, has_successful_purchase, messages }`
  where eligibility requires a delivered + evaluated order in the same unit and
  a bound CRM specialist
- `available_actions`: `{ assign_specialist, team_lead, random_pool, crm_cartable }`
- `new_customer`, `similar_customers` (units include `assigned_admin` and
  `negotiator`), and `messages`.

Lead detail and notes are authorized by domain access:
`marketing.input-requests.*` for `stage = lead` leads, cartable permissions for
referred CRM leads, and `sales.leads.negotiate` for own sale-stage leads
(`sales.leads.super-negotiator` can view and manage any sale-stage lead and can
change the negotiator via `PUT /admin/leads/{lead}/assignee`).

```json
{
  "marketing_specialist": { "id": 5, "full_name": "..." },
  "negotiator": { "id": 7, "full_name": "..." },
  "team_leads": [{ "id": 12, "full_name": "..." }],
  "crm_referral": {
    "eligible": true,
    "crm_specialist": { "id": 3, "full_name": "..." },
    "has_successful_purchase": true,
    "messages": []
  },
  "available_actions": {
    "assign_specialist": true,
    "team_lead": false,
    "random_pool": false,
    "crm_cartable": true
  },
  "lead": { "id": 1, "trade_name": "...", "contact_name": "...", "phone": "...",
            "organizational_unit": "marketing", "organizational_unit_label": "مارکتینگ",
            "input_source": { "id": 1, "name": "..." } },
  "new_customer": { "id": 10, "legal_name": "...", "trade_name": "...", "is_active": true },
  "similar_customers": [
    {
      "customer": { "id": 4, "legal_name": "...", "trade_name": "...", "industry": "...",
                    "is_active": true },
      "match": ["trade_name", "national_id"],
      "units": [
        { "organization_unit": "marketing", "organization_unit_label": "مارکتینگ",
          "available": false, "reason": "active_admin",
          "assigned_admin": { "id": 5, "full_name": "..." },
          "negotiator": { "id": 7, "full_name": "..." } }
      ],
      "leads_count": 3,
      "last_lead_at": "2026-..."
    }
  ],
  "messages": [
    { "code": "similar_found", "message": "..." },
    { "code": "unit_unavailable", "message": "...", "customer_id": 4,
      "organization_unit": "marketing", "reason": "active_admin" }
  ]
}
```

- `similar_customers` matched by token/partial `trade_name`/`legal_name`, exact
  `national_id`, contact `phone`, `email`.
- `units[].available` / `reason` (`active_admin` | `reserved` | null) come from
  the assignment binding rule; `units[].negotiator` is the unit negotiator.
- `messages` are advisory rows; the evaluator manually selects a customer.
- Manual selection is always allowed via `GET /admin/customers?search=` and
  `existing_customer_id`; approve with it assigns the existing customer
  (backend re-checks unit availability), or omit it to keep the new customer.
  If the existing customer already has a `customer_user` relation for the same
  user, the lead is re-linked to that relation (phones merged, duplicate
  relation removed) instead of violating the unique constraint.

> **Legacy sections below are superseded by v2.** Do not use the old stage table
> or the old create/complete payloads (`is_outbound`, `lead_goal`, `occasion`,
> `time_lead_needs_to_order`, `deadline`, `sla_minutes`, `base_pool`,
> `reached_to_sale`, `pre_invoice`).

## Purpose

A lead is a potential sale. It is linked to a **customer** and a **contact person**, moves through marketing → sales, and ends in a pre-invoice.

## Stages

| Stage | Owner | Meaning |
|---|---|---|
| `lead` | marketing | New lead, waiting for evaluation. |
| `base_pool` | marketing | Approved, waiting to be requested. |
| `assigned_to_admin` | marketing | Assigned to a marketing admin. |
| `reached_to_sale` | sales | Delivered to the sales queue. |
| `sale_assigned` | sales | Assigned to a sales expert. |
| `sale_manager` | sales | Escalated by SLA. |
| `pre_invoice` | sales | Pre-invoice created. |
| `invoiced` | sales | Invoice confirmed. |
| `cold_pool` | — | Rejected by sales. |
| `death_pool` | — | Rejected at evaluation. |

## Rules

- A lead is linked to `customer_id` + `customer_user_id` (contact).
- The contact person is derived from `customer_user` → `user`.
- Evaluation only lists leads whose customer is `is_verified = true`.
- `order_size`, `purchase_intent`, `preferred_interaction_type` are optional (partial payloads). Missing interaction type falls back to the lead's existing type, then `customer_site`.
- Showroom delivery requires a `showroom_slot_id`.
- Finalize requires `total_budget`, `purchase_volume`, and at least one requested bundle.
- SLA deadlines come from `crm_sla_stages` and are recalculated on every stage change.
- Updating an SLA stage setting (`PUT /admin/crm/settings/sla-stages/{slaStage}`,
  permission `crm.settings.manage`) only stores the new `deadline_hours`; it
  never modifies an existing assignment's `deadline` or `sla_minutes` (any role,
  active or released). The new hours apply only to assignments created or reset
  afterwards (assign, reassign, stage advance, qualification, attendance), so
  in-flight leads keep the deadline they were given and cannot be pushed to
  `cold_pool` by a settings change. `deadline_hours` accepts fractional hours
  (numeric, > 0, up to 4 decimal places) for testing — e.g. `0.1` = 6 minutes,
  `0.01` = 36 seconds; whole numbers are still returned as integers. The same
  applies to `new_sla` on `POST /admin/leads/{lead}/revive`. Assignment
  `sla_minutes` can therefore be fractional (e.g. `0.6` for `0.01` h), while
  `deadline` remains the authoritative expiry timestamp.
- `lead` stage has no SLA timer (`lead` is in `CrmSlaStage::EXCLUDED_KEYS`);
  `funnel_3` has no
  deadline until the negotiator marks the meeting attended (`POST
  /admin/sales-meetings/{meeting}/attend`), then the timer starts from
  `crm_sla_stages.funnel_3`. Exception: **fast-track** leads
  (`connection_type = fast_track` / meeting `route = fast_track`) have no
  attendance step; their Funnel 3 SLA timer starts as soon as the lead is
  assigned to/received by a sales negotiator (handoff assignment,
  `POST /admin/sales/request`, or owner reassignment).
- Entering `funnel_4` (pre-invoice created / code consumed) ends the Funnel 3
  timer and starts a separate Funnel 4 timer from `crm_sla_stages.funnel_4`
  (`deadline = now + hours`, `sla_minutes` updated).
- Advancing the funnel (`POST /admin/leads/{lead}/advance`, e.g. `funnel_1_1` →
  `funnel_2_1`) resets the active assignment (`released_at = null`) to the new
  stage: `stage = new stage`, `assigned_at = now`,
  `deadline = now + crm_sla_stages.<new stage>.deadline_hours`,
  `sla_minutes = hours * 60`. The response `LeadResource` includes
  `assignments` (latest first) and the reset `sla_deadline` / `sla_minutes`, so
  the frontend can update the timer from the advance response without a refetch.
- SLA expiry is applied by the scheduled command `leads:sla` (every minute — run
  `php artisan schedule:work` locally / cron every minute in production) and is
  also enforced defensively on funnel advance: when the active assignment of a
  `prospector`, `team_lead`, `crm_specialist`, or `negotiator` is past its
  `deadline`, `POST /admin/leads/{lead}/advance` applies the expiry immediately
  (same `leads:sla` rules: release with `released_reason = sla`, move to cold
  pool / CRM cold pool / returnable death pool, auto note, notification, score
  recalculated) and responds `422` on `lead` («مهلت SLA این مرحله تمام شده و
  لید به استخر سرد منتقل شد.»). The lead can no longer advance and the
  frontend should refetch it.
  `lead_assignments.deadline` is stored in UTC (Jalali datetime columns store
  UTC) and expiry compares `deadline` against UTC now, so fractional/short SLAs
  (e.g. `0.05` h = 3 min) expire exactly at `deadline`, not early.
- Reassigning the owner (marketing specialist via `assignee`/`take`, or sales
  negotiator via lead `assignee` or sales-meeting `assignee`/`take`) releases
  the previous assignment (`released_reason = reassigned`), creates a new one
  with `assigned_at = now` and `deadline = now + deadline_hours` for the
  current stage, and clears `leads.sla_expired_at`. In `funnel_3` the timer is
  restarted when attendance was already recorded (completed meeting or a
  previously active assignment with a deadline) or the lead is fast-track;
  before attendance a normal lead keeps `deadline = null`.
- Reopening a no-show meeting returns the lead from `funnel_3` to
  `funnel_2_2`, assigns it to the latest marketing specialist, clears
  `sla_expired_at`, and restarts the 24h marketing SLA timer for `funnel_2_2`.
- Entering `funnel_5` (70% paid) ends the Funnel 4 timer and clears the timer:
  `deadline = null`, `sla_minutes = null` — `funnel_5` has no SLA timer.
- `lead`, `invoiced`, `funnel_5`, `cold_pool`, `death_pool`, `cancelled` have no SLA.
- Reviving a lead (`POST /admin/leads/{lead}/revive`, optional `new_sla` hours —
  fractional allowed, e.g. `0.01`)
  stores the requested hours in `leads.revive_sla_hours`; the next assignment
  created for that lead uses those hours as its deadline, then clears the
  field. Revive and `return-to-pool` clear `sla_expired_at`.
- Cancelling a pre-invoice (`POST /admin/pre-invoices/{invoice}/cancel`) resets
  the active assignment SLA for the target stage: a pre-invoice cancelled
  before conversion returns the lead to `funnel_3` and resets the timer there
  (normal leads keep no deadline until attendance; fast-track gets the
  `funnel_3` deadline); a converted invoice cancelled to `cancelled` clears
  `deadline`/`sla_minutes`. Both clear `sla_expired_at`.
- Sales SLA expiry (`negotiator` assignment in `funnel_3`/`funnel_4`): the
  active assignment is released (`released_reason = sla`), the lead is moved to
  `cold_pool` with `cold_pool_source = sales`, `admin_id = null`,
  `entered_stage_at = now`, `sla_expired_at = null`, an auto note is recorded
  (`side = sale`, «... به استخر سرد فروش منتقل شد.»), and
  `sales.leads.super-negotiator` + the previous negotiator are notified
  (`lead_sla_breached`). In `funnel_4` the active pre-invoice is auto-cancelled
  first (`AutoCancelPreInvoiceAction`, zero penalty, rejection reason context
  `pre_invoice` title «انقضای مهلت SLA», existing refund/coupon/capacity
  effects); if the pre-invoice has a pending payment, a payment decision
  required, or a pending cancellation request, the lead is NOT moved: the first
  blocked attempt sets `leads.sla_expired_at`, records one note and notifies
  once, and later `leads:sla` runs retry silently until the blocker clears.
  CRM-origin leads still go to `cold_pool` with `cold_pool_source = crm`;
  non-CRM leads with a confirmed discrepancy go to returnable `death_pool`.
- While `leads.sla_expired_at` is set or the lead is in `cold_pool`/`death_pool`,
  sales write endpoints are blocked with `422` on `lead` (lead final info /
  products / finalize / reject, lead items, pre-invoice create/status/payments/
  SLA/cancel, credits, sales meetings take/assign/attend/no-show). Notes remain
  allowed, and the sales-manager decision endpoints (`assign-sales-specialist`,
  `send-to-death-pool`, `return-to-cold-pool`) remain available.
- `POST /admin/sales/leads/{lead}/reject` (send to cold pool) is blocked with
  `422` in `funnel_4`, `funnel_5`, and `invoiced` — pre-invoice stages must use
  the pre-invoice cancellation flow instead. In `funnel_3` the cancel button in
  the sales detail/funnel wizard is shown only after the meeting is completed
  (`has_completed_meeting = true`); when a pre-invoice is cancelled and the lead
  returns to `funnel_3`, the button becomes available again.
- Cancelled leads (`stage = cancelled`) stay viewable by the assigned salesperson
  (and supernegotiator) with «لغو شده» + «کولد» badges until they are sent to
  `cold_pool` the same way.
- `LeadResource` exposes `has_completed_meeting` (when `salesMeetings` is
  loaded, e.g. `GET /admin/leads/{lead}`) for the Funnel 3 cancel/edit buttons.
- SLA fields in `LeadResource`/`SalesMeetingResource` come only from the active
  assignment (`released_at = null`); the only fallback is for `cold_pool` or
  `death_pool` when the latest assignment was released with
  `released_reason = 'sla'` (expired badge). `sla_expired` is true when
  `leads.sla_expired_at` is set (blocked expiry) or the fallback assignment was
  released with `released_reason = 'sla'`. `funnel_5` and `invoiced` always
  return `null` SLA fields.
- `LeadResource` exposes `sla_deadline` (ISO), `sla_released_reason`,
  `sla_minutes`; `LeadAssignmentResource` exposes `deadline` (ISO),
  `deadline_jalali`, `sla_minutes`.
- Super-admin must be the lead's assignee to manage/complete lead data (it can
  take/assign itself first).

## 1. Create a lead

`POST /admin/leads`

Payload:

```json
{
  "organization_name": "آرمان تجارت پارس",
  "industry": "banking_insurance_financial",
  "full_name": "علی رضایی",
  "phone": "09120001001",
  "email": "ali@arman-demo.ir",
  "organizational_unit": "marketing_pr",
  "organizational_position": "manager",
  "input_source_id": 1,
  "is_outbound": false,
  "order_size": "large",
  "purchase_intent": "approved_budget_defined_time",
  "total_budget": 500000000,
  "purchase_volume": 1000,
  "lead_goal": "راه‌اندازی کمپین تبلیغاتی سالانه",
  "occasion": "افتتاح شعبه جدید",
  "time_lead_needs_to_order": "یک ماه آینده",
  "preferred_interaction_type": "showroom",
  "requested_products": [
    { "bundle_id": 1, "quantity": 20 }
  ]
}
```

`full_name` and `phone` are optional; when `phone` is present the contact user is resolved/created.

Side effects:
- resolves/creates the customer by `organization_name`
- resolves/creates the contact user by `phone`
- links `customer_id` + `customer_user_id`
- creates `lead_bundles` from `requested_products`
- sets `stage = lead`, `entered_stage_at = now()`
- recalculates score + SLA deadline

Response `201`:

```json
{ "data": { "id": 1, "stage": "lead", "customer_id": 1 } }
```

## 2. List leads

`GET /admin/leads`

Query: `stage`, `exclude_stage`, `pool`, `cold_pool_source`
(`marketing` | `sales` | `crm`; `marketing` also matches `null`), `admin_id`,
`pending_assignment` (boolean; `1`/`true` limits to leads awaiting specialist
assignment: `funnel_1_1`, `admin_id = null`, active `team_lead` assignment —
same condition as `LeadResource.is_pending_assignment`), `discrepancy`,
`search`, `sort_by`, `sort_dir`, `page`, `per_page`. All filters are
combinable.

Scope: marketing specialists (`marketing.leads.prospector`) see all leads whose
latest `prospector` assignment is theirs across every stage, excluding leads
whose customer + organizational unit has a `customer_unit_crm_specialists`
binding. `GET /admin/leads/stats` follows the same scope and returns per-stage
counts + `total` + `discrepancy` + `pending_assignment` (the same condition as
the `pending_assignment` filter).

Response `200`:

```json
{
  "data": [
    {
      "id": 1,
      "stage": "lead",
      "pool": null,
      "score": 72,
      "level": "silver",
      "customer": { "id": 1, "legal_name": "آرمان تجارت پارس", "is_verified": false },
      "contact_name": "علی رضایی",
      "deadline": "1405/08/20 12:30",
      "sla_minutes": 1440
    }
  ],
  "meta": { "current_page": 1, "last_page": 1, "per_page": 15, "total": 1, "from": 1, "to": 1 }
}
```

## 3. Show a lead

`GET /admin/leads/{lead}`

Response `200`: full lead (`LeadResource`). `LeadResource` does **not** embed
`sales_meetings` or `notes`; use `GET /admin/sales-meetings` (or `/my`) for
meetings and `GET /admin/leads/{lead}/notes` / `notes-feed` for notes.

## 4. Update a lead

`PUT /admin/leads/{lead}`

Payload: same as create, all optional. Pipeline fields are backend-owned.

## 5. Evaluate a lead

`POST /admin/input-requests/{lead}/approve`

```json
{ "pool": "first_pool", "existing_customer_id": null }
```

`POST /admin/input-requests/{lead}/reject`

```json
{ "rejection_reason_id": 1, "rejection_notes": "بودجه کافی ندارد" }
```

Transitions:
- approve → `funnel_1_1` + chosen pool
- reject → `death_pool` + rejection fields

Evaluation record & notification:
- Both outcomes append a read-only lead note (`side = marketing`,
  `stage = evaluation`, `context = lead`, `noted_by = evaluator`) with the
  outcome message and timestamp. It appears in `GET /admin/leads/{lead}/notes`,
  `GET /admin/leads/{lead}/notes-feed`, and the customer notes history
  (flow 14 §13).
- The lead's active prospector (`lead_assignments` role `prospector`, falling
  back to `leads.admin_id`) receives a database notification
  (`LeadEvaluatedNotification`):
  - accepted: «لید توسط {evaluator} در {date} پذیرفته شد و به شما تخصیص یافت.»
  - rejected: «لید توسط {evaluator} در {date} رد شد. دلیل: {reason}. توضیحات: {description}. منتقل شد به {pool}.»
  - The evaluator is not notified when they are the prospector.
- `{date}` is the Jalali datetime (`Y/m/d H:i`). `{pool}` is the stage label
  (`استخر خاموش` for rejection). `{reason}` is `rejection_reason_title`;
  `{description}` is `rejection_notes`.
- Evaluation `action = team_lead` (see **Evaluation actions** above) appends
  the note «لید توسط {evaluator} در {date} در انتظار تخصیص کارشناس است (مسئول
  تخصیص: {teamLeadName}).» and sends `lead_sent_to_team_lead` to the selected
  team lead (title «لید «{customer}» در انتظار تخصیص کارشناس است»).

## 6. Request a lead (marketing assignment)

`POST /admin/leads/request`

Picks a random `funnel_1_1` lead with `admin_id = null` (excluding leads in
pending assignment, i.e. with an active `team_lead` assignment) and assigns it
to the current admin. Permission: `marketing.leads.manage`,
`marketing.leads.prospector` or `marketing.leads.prospector-head`. Closed
(`403`) for role `marketing-team-lead`; super-admin keeps access. No candidate
→ `404`.

## 7. Complete a lead (deliver to sales)

`POST /admin/leads/{lead}/complete`

Payload:

```json
{
  "order_size": "large",
  "purchase_intent": "approved_budget_defined_time",
  "preferred_interaction_type": "showroom",
  "showroom_slot_id": 1,
  "total_budget": 500000000,
  "purchase_volume": 1000,
  "lead_goal": "راه‌اندازی کمپین",
  "occasion": "افتتاح شعبه",
  "time_lead_needs_to_order": "یک ماه آینده",
  "requested_products": [{ "bundle_id": 1, "quantity": 20 }]
}
```

Side effects:
- `stage = reached_to_sale`
- `final_info_submitted_at = now()`
- `admin_id = null`
- reserves the showroom slot (showroom) or releases it
- creates/updates the sales meeting

## 8. Request a sales lead (sales assignment)

`GET /admin/sales/request/brief`

Returns a short brief for the next random unassigned sale-stage lead, before
accepting. Permission: `sales.leads.negotiate` or `sales.leads.super-negotiator`.
Closed (`403`) for role `sales-manager`; super-admin keeps access.

```json
{
  "data": {
    "lead_id": 12,
    "brief": {
      "type": "showroom",
      "type_label": "شوروم",
      "date": "1405/08/01",
      "time": "10:00",
      "address": null,
      "text": "این یک جلسه شوروم در تاریخ 1405/08/01 ساعت 10:00 است."
    }
  }
}
```

- `type` is the lead's `connection_type` (`showroom` | `customer_site` |
  `fast_track`), falling back to the meeting route.
- `date`/`time` come from the lead's sales meeting (fallback: showroom slot or
  `customer_site_suggested_date/time`).
- `address` is only set for `customer_site` (`customer_site_address`, fallback
  to the customer's default address `address_detail`).
- `text`:
  - `showroom`: «این یک جلسه شوروم در تاریخ {date} ساعت {time} است.»
  - `customer_site`: «این یک بازدید از محل مشتری در تاریخ {date} ساعت {time} به آدرس {address} است.»
  - `fast_track`: «این یک مشتری فست‌ترک است.»
- No candidate → `404` `no_leads`.
- The preview does **not** reserve the lead.

`POST /admin/sales/request`

Picks a random unassigned sale-stage lead → assigns it to the requester as
`negotiator`, sets `admin_id` and the meeting `expert_id`. Closed (`403`) for
role `sales-manager`; super-admin keeps access.

Optional body:

```json
{ "lead_id": 12 }
```

- When `lead_id` is sent (the previewed lead), that specific lead is claimed
  (still must be unassigned and in a sale stage). If it is no longer claimable →
  `422` on `lead_id`.
- When omitted, a random lead is picked (previous behavior).
- No candidate → `404` `no_leads`.

## 9. Sales final info + products

`POST /admin/sales/leads/{lead}/final-info`

```json
{ "total_budget": 500000000, "purchase_volume": 1000 }
```

`POST /admin/sales/leads/{lead}/products`

```json
{ "requested_products": [{ "bundle_id": 1, "quantity": 20 }] }
```

## 10. Finalize

`POST /admin/sales/leads/{lead}/finalize`

Guards:
- lead must be in a sale stage
- the acting admin must be the lead's assignee (`admin_id`); otherwise `403`
- `total_budget` + `purchase_volume` set
- at least one requested bundle

Side effects:
- runs the Funnel 3 save with no payload; the lead stays in `funnel_3` and
  editable (it does **not** issue `lead_code`: the pre-invoice code is generated
  only by a Funnel 3 `POST /admin/leads/{lead}/advance` that sends both
  `purchase_volume` and `total_budget`)
- the latest `scheduled` sales meeting is completed (`completion_percent = 100`)
  and the showroom slot is booked
- notifies `sales.leads.super-negotiator` (`lead_finalized`)

Alternative (lead detail): `POST /admin/leads/{lead}/invoice` - moves the lead to
`funnel_4` (the «پیش‌فاکتور» stage) and notifies super-negotiators
(`lead_invoiced`); `lead_code` is not changed (it is issued in Funnel 3 by an
advance carrying `purchase_volume` + `total_budget`).

## 11. Reject / revive / return to pool

- `POST /admin/leads/{lead}/reject` → `cold_pool` (marketing funnel stages and
  sale stages) or `death_pool` (confirmed discrepancy); sets `cold_pool_source`
  (`sales` for sale stages/`cancelled`, `crm` for CRM-origin leads, `marketing`
  for marketing funnel stages). Manual reject is allowed from `funnel_1_1`,
  `funnel_2_1`, `funnel_2_2`, sale stages or `cancelled` (`422
  manual_cold_not_allowed` otherwise) and requires `can_manage` for the lead.
  Payload: `rejection_reason_id` (required, `context = lead` from
  `GET /admin/lead-rejection-reasons?context=lead`) + optional
  `rejection_notes`; response `204 No Content`.
- `POST /admin/leads/{lead}/revive` → `base_pool`; not allowed from `death_pool`
  (`422 lead_death_pool_not_revivable`), sale stages/`invoiced`
  (`422 lead_sale_stage_not_revivable`), or CRM cold-pool leads
  (`422 lead_crm_cold_not_revivable`). Accepts optional `new_sla` (hours),
  stored in `revive_sla_hours` and applied to the next assignment created for
  the revived lead; clears `sla_expired_at`.
- `POST /admin/leads/{lead}/return-to-pool` → `base_pool`, clears `admin_id`,
  `sla_expired_at`, and `revive_sla_hours`; sale stages/`invoiced` return
  `422 lead_sale_stage_not_poolable`, CRM cold-pool leads return
  `422 lead_crm_cold_not_poolable`.
- `POST /admin/leads/{lead}/return-to-cold-pool` → `cold_pool`; preserves
  `cold_pool_source = sales` for sales-origin death-pool leads, otherwise
  `cold_pool_source = marketing`; only for non-permanent, non-CRM death-pool
  leads (`422 lead_death_pool_permanent` / `422 lead_death_pool_crm`).

## 12. Notes

- `GET /admin/leads/{lead}/notes` — lead notes only (`LeadNoteResource[]`).
- `GET /admin/leads/{lead}/notes-feed` — combined read-only timeline of the
  lead's notes + notes of **all** sales meetings of that lead.
- `POST /admin/leads/{lead}/notes` → `{ "title": "...", "body": "...", "lead_stage": "funnel_1_1" }`

### Notes feed

`GET /admin/leads/{lead}/notes-feed`

- Permission: same as `GET /admin/leads/{lead}` (domain access via
  `LeadAccess::canViewLead`) — any role that can view the lead (including
  super-admin and super-negotiator for sale-stage leads).
- Includes: notes where `notable` is the lead, plus notes where `notable` is any
  `sales_meetings` row with `lead_id = lead`.
- Excludes: `side = "crm"` notes (and `side = null` is included).
- Order: newest first (`created_at` desc, then `id` desc). Deduplicated by note
  `id`.
- Response:

```json
{
  "data": {
    "notes": [
      {
        "id": 1,
        "body": "...",
        "title": null,
        "side": "marketing",
        "stage": "funnel_1_1",
        "lead_id": 12,
        "lead_code": "12345",
        "author": { "id": 7, "full_name": "..." },
        "created_at": "1405/08/20 10:00",
        "source": "lead",
        "meeting": null
      },
      {
        "id": 2,
        "body": "...",
        "title": null,
        "side": "sale",
        "stage": "funnel_3",
        "lead_id": 12,
        "lead_code": "12345",
        "author": { "id": 5, "full_name": "..." },
        "created_at": "1405/08/20 11:00",
        "source": "meeting",
        "meeting": {
          "id": 9,
          "route": "showroom",
          "route_label": "شوروم",
          "date": "1405/08/20",
          "time": "09:00"
        }
      }
    ]
  }
}
```

- `source`: `lead` | `meeting`.
- `meeting`: `null` for lead notes; for meeting notes `{ id, route, route_label,
  date, time }`.
- `lead_id` is the lead row id (`leads.id`, شناسه لید) for both sources.
- `lead_code` is the lead's pre-invoice code (`leads.lead_code`, کد پیش‌فاکتور) for
  both sources.
- `GET /admin/leads/{lead}` does not embed `sales_meetings[].notes`; use this
  endpoint for the combined timeline.

Each note carries:

| Field | Meaning |
|---|---|
| `side` | `marketing` or `sale` (derived from the lead stage at creation). |
| `stage` | `lead_create` (note added at lead creation), `evaluation` (note added while the lead is at `lead`), or the funnel stage value (`funnel_1_1` … `funnel_5`). |
| `lead_id` | the lead row id (`leads.id`, شناسه لید). |
| `lead_code` | the lead's pre-invoice code (`leads.lead_code`, کد پیش‌فاکتور) for display. |

- `lead_stage` is optional; when omitted, the lead's current stage is used.
- Notes created at lead creation (`POST /admin/leads` with `note`) get
  `side = marketing`, `stage = lead_create`.

## Bulk import (Excel)

Bulk-create marketing leads from an Excel sheet. All leads follow the normal
add-lead path and enter the unified evaluation queue (`stage = lead`).

- Permission: `marketing.leads.prospector-head`,
  `marketing.leads.prospector-manager`, or non-prospector
  `marketing.leads.manage`; `marketing.leads.prospector` cannot upload.
- File: `.xlsx` only, max `5 MB`
- Duplicates are **skipped** (same `trade_name` + `organizational_unit` + contact `full_name`).
- Rows are independent: one bad row does not abort the file (partial success).

### Download the template

`GET /admin/leads/import/template`

Returns `lead-import-template.xlsx` with three sheets:

| Sheet | Purpose |
|---|---|
| `لیدها` | Header row + sample rows (yellow) — replace them with real data |
| `راهنما` | Field guide + notes |
| `مقادیر مجاز` | Allowed enum values + input source names |

> Delete the sample rows before uploading; otherwise they are imported like any
> other row.

### Import a file

`POST /admin/leads/import`

`multipart/form-data`:

| Field | Type | Notes |
|---|---|---|
| `file` | file | required, `.xlsx`, max `5 MB` |

The first sheet is read. The header row is detected by matching either the
English keys or the Persian labels below; data starts on the next row.

Accepted columns:

| English key | Persian label | Required | Notes |
|---|---|---|---|
| `trade_name` | نام تجاری | yes | brand/organization name |
| `organizational_unit` | واحد سازمانی | yes | enum value or Persian label |
| `full_name` | نام و نام خانوادگی رابط | yes | contact full name |
| `phone` | شماره تماس رابط | no | contact phone |
| `lead_type` | نوع لید | yes | `pull`/`push` or `دریافت`/`ارسال` |
| `interaction_type` | نوع تعامل | yes | `phone`/`in_person`/`direct` or labels |
| `input_source` | کانال ورودی | yes | input source **name** (or id) |
| `note` | یادداشت | no | creates a `Note` (`stage = lead_create`) |
| `referrer_name` | معرف | conditional | required when the channel `requires_referrer` |
| `referrer_phone` | شماره تماس معرف | conditional | required when the channel `requires_referrer` |
| `other_channel_name` | نام کانال دیگر | conditional | required when the channel `requires_other_name` |

Response `200`:

```json
{
  "data": {
    "total_rows": 4,
    "created": 2,
    "skipped": 1,
    "failed": 1,
    "rows": [
      { "row": 2, "status": "created", "lead_id": 10, "trade_name": "شرکت آزمون الف" },
      { "row": 3, "status": "created", "lead_id": 11, "trade_name": "استارتاپ آزمون" },
      { "row": 4, "status": "skipped", "reason": "duplicate", "trade_name": "شرکت آزمون الف" },
      { "row": 5, "status": "failed", "trade_name": null, "errors": { "trade_name": ["The trade name field is required."] } }
    ]
  }
}
```

- `status` per row: `created` | `skipped` | `failed`.
- `skipped.reason` is `duplicate`.
- `failed.errors` is keyed by field (or `row` for unexpected errors).
- A missing header row returns `422` with `errors.file`.

## Dropdowns, scoring & other values

Lead/customer dropdowns are admin-managed through `lead_options` (flow
[`30-lead-options.md`](30-lead-options.md)) instead of hard-coded enums:

- `industry`, `organizational_unit`, `organizational_position`, `order_size`,
  `purchase_intent`, `lead_type`, `interaction_type`, `connection_type` —
  options in `lead_options`. (`phone_type` stays fixed: `phone` / `fixed`.)
- `input_source` (`input_sources`) and `lead_category` (`lead_categories`) —
  own tables, each with a `score` column.

Validation accepts any active option of the matching type. `*_label` fields in
`LeadResource`/`CustomerResource` resolve from the option table (enum labels
remain as fallback).

Scoring:

```text
lead.score = Σ (coefficient × option.score) over scored dropdown types
```

- Per-dropdown `scored`, `coefficient`, `allows_other`, `other_score` live in
  `PUT /admin/settings/marketing` (`settings.dropdowns`).
- "Other" scoring: when the selected key is `other` or `other_values.{type}` is
  non-empty, `other_score` is used if set, else 0. `other` is a synthetic choice
  when `allows_other = true` (no option row; key `other` is reserved).
  `other_score` is required when the type is scored and allows other.
- Lead level thresholds (`diamond`/`golden`/`silver`) live in
  `settings.lead_levels`; below `silver` is `stone`.
- Defaults preserve the previous weights (industry 2, organizational_unit 1,
  organizational_position 2, order_size 3, purchase_intent 2; max 100).

"Other" values:

- When `allows_other = true` for a type, lead/customer payloads may send
  `other_values: { "<type>": "<text>" }`; stored as jsonb on `leads` and
  `customers` and returned by the resources.
- `other_values` for a type with `allows_other = false` returns `422`.
- Existing `customers.other_industry` and `leads.other_channel_name` remain.

## Seed data

`LeadCategorySeeder` creates the 5 request categories (`lead_categories`):

| Name |
|---|
| جذب مشتری |
| تعامل برند |
| حفظ و وفادارسازی |
| روابط استراتژیک |
| فعال‌سازی رویداد |

Slugs are generated with `Str::slug(name)` (same as `POST /admin/lead-categories`).

`LeadSeeder` creates 6 leads (customers unverified), each linked to a bundle:

| # | Organization | Contact | Bundle | Interaction |
|---|---|---|---|---|
| 1 | آرمان تجارت پارس | علی رضایی | مهنا | showroom |
| 2 | استارتاپ نوآور | سارا محمدی | چله نشین | customer_site |
| 3 | پتروشیمی خلیج فارس | رضا کریمی | آراما | fast_track |
| 4 | صنایع فولاد آریا | مریم احمدی | شب آواز | showroom |
| 5 | فناوری اطلاعات پارس | حسین نوری | پکیج ساده | customer_site |
| 6 | مواد غذایی بهار | زهرا موسوی | مهنا | showroom |

Then:
- `CustomerVerificationSeeder` verifies all 6 customers.
- `LeadEvaluationSeeder` approves them into `base_pool`.
- `LeadAssignmentSeeder` assigns them to marketing admins.
- `LeadDeliverySeeder` delivers them to sales.
- `SalesAssignmentSeeder` assigns sales experts.
- `LeadFinalizeSeeder` runs the Funnel 3 save (`purchase_volume` +
  `total_budget`), issuing `lead_code` while keeping them in `funnel_3` and
  completing their sales meetings.

## Current code gaps

Fixed:
- Marketing permission split: `marketing.settings.*`, `marketing.leads.pools.*`,
  `marketing.showroom-slots.*`, and the three prospecting roles; lead
  take/assign endpoints and `LeadResource` card flags (`can_take`, `can_assign`,
  `can_manage`).
- Lead contact phone type/extension: `phone_type` + `phone_extension` (primary)
  and `phones[]` (additional) are persisted to `customer_user_phones` and
  returned by `LeadResource`. `referrer_phone` stays a single string.
- Funnel 1-1 → 2-1 is a combined `POST /admin/leads/{lead}/advance` payload that
  writes the contact (phone/position/email), customer (industry/other industry/
  employees/email) and the default address in one transaction.
  `order_size` moved to 2-1 → 2-2.
- Previous-lead chain: `previous-lead`, `previous-leads`,
  `assign-marketing-specialist`, `assign-crm-specialist`; `leads.previous_lead_id`
  and `LeadResource` fields `is_crm_origin`, `previous_lead_id`,
  `previous_lead`, `can_return_to_cold`. Cold-lead correction is removed;
  existing `previous_lead_id` chains stay readable.
- Death pool (`استخر خاموش`) locked to `marketing.leads.death-pool.view/manage` (seeded to
  `marketing-team-lead`); non-CRM death-pool leads are hidden from other admins
  and cannot be revived; `return-to-cold-pool` is blocked for CRM-origin leads.
  CRM-origin death-pool leads are additionally viewable (read-only) by marketing
  users with `marketing.leads.view` / `marketing.leads.manage` /
  `marketing.leads.pools.view` and by the CRM manager (`crm.leads.pools.*`).
- CRM cold pool (`cold_pool_source = crm`) managed by `crm.leads.pools.view/manage`
  (seeded to `crm-manager`); CRM-origin leads stay in the CRM cold pool on
  reject/discrepancy confirmation and cannot be sent to evaluation. Discrepancy
  correction is in place via
  `PUT /admin/leads/{lead}/discrepancy-customer` (including `trade_name` and
  `organizational_unit`). CRM cold-pool leads are excluded from marketing lists
  and the marketing cold-pool page (which filters `cold_pool_source=marketing`;
  sales managers see `sales`).
- Manual reject (`POST /admin/leads/{lead}/reject`) is allowed from marketing
  funnel stages (`funnel_1_1`, `funnel_2_1`, `funnel_2_2`), sale stages and
  `cancelled`; other stages return `422 manual_cold_not_allowed`. Marketing
  funnel rejects set `cold_pool_source = marketing` (non-CRM, no confirmed
  discrepancy).
- Funnel 2-2 → 3 requires `connection_type`; marketing leads returned from sales
  after a no-show re-enter the sales pool without a negotiator; no-show returns
  the lead to the last active marketing/CRM owner.
- Evaluation reject routes CRM-origin leads to `cold_pool` with
  `cold_pool_source = crm`, non-CRM leads with a confirmed discrepancy to
  returnable `death_pool` (`death_pool_permanent = false`), and other leads to
  the chosen destination with `cold_pool_source = marketing`.
- CRM-origin predicates are unified: `Lead::isCrmOriginated()`,
  `LeadAccess::isCrmLead()`, and `ReopenLeadAfterMeetingNoShowAction::isCrmLead()`
  delegate to `Lead::isCrmOrigin()` (`cold_pool_source = crm`,
  `crm_referred_at` set, or `crm_specialist_id` set).
- CRM admin picker filters only by role `crm-specialist`
  (`GET /admin/admins?crm_role=specialist`; the old `crm_permission=specialist`
  filter was removed).
- `LeadStage::Funnel11->label()` is localized as «قیف ۱-۱» (was `Funnel 1`).
- SLA expiry moves expired `prospector`/`team_lead` leads to the marketing cold
  pool, `crm_specialist` leads to the CRM cold pool, and non-CRM leads with a
  confirmed discrepancy to the returnable death pool; an automatic lead note is
  recorded for each SLA-expiry move (`context`/`stage` = previous stage,
  `noted_by = null`, `side` marketing or crm, destination in the body).
- Sales SLA expiry (`negotiator` in `funnel_3`/`funnel_4`): auto-cancels the
  active pre-invoice in `funnel_4` (zero penalty, rejection reason «انقضای مهلت
  SLA», context `pre_invoice`), releases the assignment (`released_reason = sla`),
  moves the lead to `cold_pool` with `cold_pool_source = sales`, records a
  sales-side auto note, and notifies `sales.leads.super-negotiator` + the previous
  negotiator (`lead_sla_breached`). Blocked cancellation (pending payment /
  payment decision / pending cancellation request) keeps the lead in place,
  sets `leads.sla_expired_at`, records one note and notifies once, and retries on
  later `leads:sla` runs. Sales write endpoints are blocked with `422` on `lead`
  for expired/cold/death leads. `assign-sales-specialist` returns the lead to
  `funnel_3`, restarts the Funnel 3 timer when a completed meeting exists, clears
  `sla_expired_at`, and notifies the new negotiator (`lead_assigned`).
  `send-to-death-pool` keeps sales cold leads returnable
  (`death_pool_permanent = false`) and records a manager decision note;
  `return-to-cold-pool` preserves `cold_pool_source = sales`. Sales meeting
  `expired=1` filter and stats include sales-sla-cold leads.
- Negotiator assignment updates `expert_id` only on `scheduled` meetings;
  `SaleAccess::isAssignableNegotiator` excludes the wildcard roles `super-admin`
  and `system-manager` and the role `sales-manager`.
- Cartable/take role gates: the marketing cartable (`GET /admin/leads/my`) is
  closed for `marketing-team-lead` and `sales-manager`; the CRM cartable
  (`GET /admin/crm/leads/my|stats`) is closed for `crm-manager`; the sales
  meeting cartable (`GET /admin/sales-meetings/my|stats`) is closed for
  `sales-manager`; `GET /admin/auth/permissions` is additive with `roles`.
  `marketing-team-lead`/`sales-manager` cannot take or request leads and cannot
  be assignment targets (`can_assign` preserved). Evaluation `team_lead` leaves
  the lead in pending assignment (`admin_id = null`, `is_pending_assignment =
  true`, `can_manage = false` until a specialist is assigned).
