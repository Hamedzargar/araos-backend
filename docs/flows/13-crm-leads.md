# 13 — CRM: Leads

- Flow ID: `crm.leads`
- Status: canonical
- Audience: Admin frontend
- Base path: `/admin/leads`
- Auth: `auth:admin-api`
- Permissions: `marketing.leads.view/manage`, `marketing.leads.pools.view/manage`, `marketing.leads.prospector`, `marketing.leads.prospector-head`, `marketing.leads.prospector-manager`, `marketing.settings.view/manage`, `marketing.input-requests.view/manage`, `crm.leads.view/manage`, `crm.leads.cartable.view/manage/manage.own`, `sales.leads.negotiate`, `sales.leads.super-negotiator`

## v2 — Marketing funnel redesign (implemented)

> This supersedes the stage list below. Full spec:
> `docs/plans/marketing-funnel-redesign.md`.

### Stages
`lead` → `funnel_1_1` → `funnel_2_1` → `funnel_2_2` → `funnel_3` →
`funnel_4` → `funnel_5` → `invoiced` (+ `cold_pool`,
`death_pool`, `cancelled`).

Ownership: `lead`, `funnel_1_1`, `funnel_2_1`, `funnel_2_2` = Marketing;
`funnel_3`, `funnel_4`, `funnel_5`, `invoiced` = Sale.

### Actions
- `POST /admin/leads/{lead}/advance` — advance one funnel step (data completion).
- `POST /admin/input-requests/{lead}/approve` — evaluation → `funnel_1_1`
  (accepts `existing_customer_id` to assign an existing customer).
- `POST /admin/pre-invoices` — create pre-invoice (`funnel_4` → `funnel_5`).
- Finance approval → `invoiced`.

### Assignment & binding
- Prospecting roles are `marketing.leads.prospector` (prospector),
  `marketing.leads.prospector-head` (prospector head), and
  `marketing.leads.prospector-manager` (prospecting manager).
  `sales.leads.negotiate` is the negotiator permission and
  `sales.leads.super-negotiator` is the supernegotiator permission.
- Supernegotiator has built-in `marketing.leads.view` (derived in effective
  permissions, not seeded) with read-only lead listing access to sale stages
  (`funnel_3` or later) only.
- One active admin per `(customer, organization_unit)`; reservation window
  `config('crm.lead_unit_reservation_days')` (default 7) from last release.
- `POST /admin/leads/request` (prospector/evaluate) / `POST /admin/sales/request`
  (negotiator) claim an unassigned lead.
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
  (`admin_id = current admin`). Use the lead listing (`GET /admin/leads`) to
  see all marketing-stage leads.
- **Super-admin**: must be the lead's assignee to manage/complete lead data
  (update, advance, complete, schedule, final-info, products, invoice). It can
  take/assign the lead to itself first (`POST /admin/leads/{lead}/take` or
  `PUT /admin/leads/{lead}/assignee`). Pool actions on pool-stage leads remain
  available.
- **Card actions** (`LeadResource`): `can_take`, `can_assign`, `can_manage`.
  - Head: `can_take` true for marketing-stage leads not assigned to self;
    `can_assign` true; `can_manage` true only for own leads.
  - Manager: `can_take` false; `can_assign` true; `can_manage` true only for own
    leads.
  - Prospector: `can_take` false; `can_assign` false; `can_manage` true only for
    own leads.
- **Take** — `POST /admin/leads/{lead}/take` (`marketing.leads.prospector-head`):
  reassigns the lead to the acting head. The previous active assignment is
  released with `released_reason = 'reassigned'`.
- **Assign to other** — `PUT /admin/leads/{lead}/assignee`
  (`marketing.leads.prospector-head` or `marketing.leads.prospector-manager`
  for marketing-stage leads; `sales.leads.super-negotiator` for sale-stage
  leads):
  ```json
  { "assigned_admin_id": 5 }
  ```
  - Marketing stage: target must be active and have
    `marketing.leads.prospector` or `marketing.leads.prospector-head`, and must
    not have `marketing.leads.prospector-manager`; otherwise `422` on
    `assigned_admin_id`.
  - Sale stage: target must be active and have `sales.leads.negotiate` or
    `sales.leads.super-negotiator`; otherwise `422` on `assigned_admin_id`.
    Reassigns the lead negotiator, upserts the customer-unit negotiator binding,
    and updates the lead's sales meetings `expert_id`. Second-lead leads are not
    assignable this way.
- **Assignee picker** — `GET /admin/admins?lead_permission=prospector` returns
  active admins with `marketing.leads.prospector` or
  `marketing.leads.prospector-head`, excluding managers. The CRM second-lead
  brief `prospectors[]` uses the same list.

### Pools & marketing settings

- `marketing.leads.pools.view` — list the three pools (`lead`, `cold_pool`,
  `death_pool`) via `GET /admin/leads` (scoped to those stages) and
  `GET /admin/leads/pool-stats`.
- `marketing.leads.pools.manage` — pool actions:
  `POST /admin/leads/{lead}/return-to-pool`, `POST /admin/leads/{lead}/revive`,
  and `POST /admin/leads/{lead}/reject` for pool-stage leads.
- `marketing.settings.view` / `marketing.settings.manage` — input sources and
  lead categories (`/admin/input-sources`, `/admin/lead-categories`).
- `marketing.showroom.view` / `marketing.showroom.manage` — weekly hours and
  showroom rules (`/admin/showroom/weekly-hours`, `/admin/showroom/rules`).
- `marketing.showroom-slots.view` / `marketing.showroom-slots.manage` —
  showroom slots and availability (`/admin/showroom-slots`).

### Second lead (existing customer + org unit)

A **second lead** is a new lead for an existing customer whose organization unit
already has a negotiator. It bypasses marketing evaluation and starts at
`funnel_2_1`.

**Detection**
- Marketing create (`POST /admin/leads`): if a customer with the same
  `trade_name` exists and its org unit has a negotiator binding, the lead is
  created as a second lead (`is_second_lead = true`, `customer_locked = true`).
- If the customer exists but the org unit has **no** negotiator, the lead is
  **not** a second lead (`is_second_lead = false`) and still goes through
  evaluation. A new customer record is created for the lead; the evaluation
  brief lists the existing customer under `similar_customers` so the evaluator
  can assign it (`existing_customer_id`).
- CRM add-lead: `POST /admin/customers/{customer}/leads` (see below).

**CRM add-lead**
- `GET /admin/customers/{customer}/units-with-negotiator` → org units that have a
  negotiator binding (`organization_unit`, `admin { id, full_name }`).
  Permission: `crm.leads.view` (or `crm.leads.manage` or `crm.customers.manage`).
- `POST /admin/customers/{customer}/leads` — same fields as create-lead, with
  `organizational_unit` required (must be a unit with a negotiator). Creates the
  lead at `lead` stage with `is_second_lead = true`, `customer_locked = true`.
  Permission: `crm.customers.manage`.

**Second-lead evaluation (CRM)**
- `GET /admin/crm/second-leads` — queue of second leads not yet evaluated.
  Permission: `crm.leads.view` (or `crm.leads.manage`).
- `GET /admin/crm/second-leads/{lead}/brief` — returns the lead + `brief` + `notes`:
  Permission: `crm.leads.view` (or `crm.leads.manage`).
  - `prospectors[]` — admins with `marketing.leads.prospector` or
    `marketing.leads.prospector-head` (managers are excluded).
  - `negotiators[]` - admins with `sales.leads.negotiate` or
    `sales.leads.super-negotiator`.
  - Prospector row: `{ id, full_name, completed_leads, customer_history }`.
    - `completed_leads` — **global** total of leads the admin completed as a
      prospector (a prospector assignment released with
      `released_reason = "handoff"`).
    - `customer_history` — scoped to the lead's customer:
      `{ leads, completed_leads, last_activity_at }`. `leads` = leads the admin
      handled as a prospector for this customer; `completed_leads` = the subset
      handed off; `last_activity_at` = latest assignment activity (Jalali
      datetime, nullable).
  - Negotiator row: `{ id, full_name, meetings, pre_invoices, sales, customer_history }`.
    - `meetings` / `pre_invoices` / `sales` — **global** totals (completed
      meetings as expert; pre-invoices created; non-pre-invoice, non-cancelled
      invoices created).
    - `customer_history` — scoped to the lead's customer with the same fields
      plus `last_activity_at` (latest meeting/invoice activity, Jalali datetime,
      nullable).
- `POST /admin/crm/second-leads/{lead}/evaluate` (permission `crm.leads.manage`):
  ```json
  { "prospector_id": 5, "negotiator_id": 7 }
  ```
  - upserts the persistent negotiator binding (`customer_unit_negotiators`) for
    the customer + org unit;
  - assigns the prospector;
  - moves the lead to `funnel_2_1` and stamps `second_lead_evaluated_at`;
  - records a read-only lead note (`side = marketing`, `stage = evaluation`)
    and notifies the selected prospector (`LeadEvaluatedNotification`, accepted
    message). The CRM evaluator is not notified if they are the prospector.

**CRM lead cartable**
- `GET /admin/crm/leads/my` — second leads in `funnel_2_1` / `funnel_2_2`.
  Permission: `crm.leads.cartable.view`, `crm.leads.cartable.manage`, or
  `crm.leads.cartable.manage.own`.
  - `view` / `manage` see all second leads.
  - `manage.own` sees only leads assigned to the acting admin (`admin_id`).
  - Lead read/write endpoints accept the cartable permissions for second leads
    (`manage.own` only for own leads).
  No «request lead».

**Handoff (2-2→3-1)**
- If a negotiator binding exists for the customer + org unit, the lead is
  assigned to that negotiator (`admin_id`) and the meeting is created with
  `expert_id = negotiator`. Otherwise the lead stays unassigned (claimable via
  `POST /admin/sales/request`).

**Customer lock (concept 2)**
- `customer_locked = true` when the lead is linked to an **existing** customer:
  a second lead, or a lead whose evaluation assigned an existing customer
  (`POST /admin/input-requests/{lead}/approve` with `existing_customer_id`). It
  is independent of `is_second_lead`.
- When locked, the 1-1→2-1 advance does **not** update customer/address fields;
  only the contact person fields (phone, position, email) are editable. The
  customer-level fields (`industry`, `other_industry`,
  `number_of_employees`, `organization_email`, `city_id`, `address_detail`,
  `address_name`, `postal_code`) are optional on the wire and ignored.

**Negotiator binding**
- `customer_unit_negotiators` (`customer_id`, `organization_unit`, `admin_id`,
  `assigned_by`, `assigned_at`) is the single source of truth. It is upserted by
  `POST /admin/sales/request` (when a negotiator claims a lead) and by the
  second-lead evaluation.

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
  `approved_price_expires_at` (Jalali date) for `priced` items (bundle = sum of
  component prices; expiry = latest component expiry).
- `GET /admin/sales/bundles` — bundle select.
- `GET /admin/sales/price-inquiries?lead_id=&lead_item_id=&product_id=&status=` — results.
- Data entry: `GET /admin/data-entry-requests`, `POST .../{id}/assign`,
  `POST .../{id}/cancel`.
  - `GET` endpoints require `data-entry-requests.view`.
  - `assign` / `cancel` require `data-entry-requests.manage`.
- `GET/POST/PUT/DELETE /admin/lead-categories` (`marketing.settings.view` /
  `marketing.settings.manage`).

### Funnel 3 not interested (informational)

When no items are added, the sales person can record a «customer not interested»
reason. This is **information only** — it does not reject the lead or change the
stage; the lead advances to `funnel_4` normally.

Reason list: `GET /admin/lead-rejection-reasons?context=lead_not_interested`
→ `{ id, title }[]` (active reasons). The seeded reasons are **product-related**:
«محصولات تنوع ندارد», «قیمت محصولات مناسب نیست», «کیفیت محصولات مناسب نیست»,
«محصولات مورد نیاز موجود نیست», «محصولات با نیاز مشتری مطابقت ندارد»,
«حداقل سفارش محصولات بالاست», «زمان تحویل محصولات مناسب نیست».

Save on the Funnel 3 → 4 advance:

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
- `purchase_volume` / `total_budget` — required on the Funnel 3 → 4 advance.
- Stored on `leads.not_interested_reason_id` / `leads.not_interested_notes` and
  `leads.information_discrepancy` / `leads.information_discrepancy_notes`.
- The lead still moves to `funnel_4`; no rejection/cold-pool stage is set and
  the discrepancy does **not** block the advance.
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
- Leaving Funnel 3 (`funnel_3 → funnel_4`) also marks the gate completed if it
  was not saved.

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
  `request_title` (**required**).
- 2-2→3-1: `connection_type`, `customer_site_suggested_date/time`,
  `customer_site_address`, `showroom_slot_id`.
- 3-1→3-2: `not_interested_reason_id`, `not_interested_notes`,
  `information_discrepancy`, `information_discrepancy_notes` (informational;
  product/goods completion is via `/items`).
- 3-2→4: `purchase_volume` (**required**, numeric, ≥ 0), `total_budget`
  (**required**, numeric, ≥ 0) — missing keys return `422` (generates
  `lead_code`; marks any `scheduled` sales meeting `completed` — see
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

### Funnel 2-2 → 3 (marketing handoff)

Endpoint: `POST /admin/leads/{lead}/advance`.

Payload: `connection_type`, `customer_site_suggested_date`,
`customer_site_suggested_time`, `customer_site_address`, `showroom_slot_id`.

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
- A no-show on the meeting reopens the lead to `funnel_2_2` and reassigns the
  latest prospector (flow 16 §4).

After the handoff, marketing has no further action. The lead leaves the
marketing cartable and appears in the sales queue.

### Sales claim (negotiator)

`POST /admin/sales/request` claims a random unassigned lead in a sale stage
(`funnel_3` … `invoiced`) with `admin_id = null`:

- creates a `lead_assignments` row with role `negotiator` and sets
  `leads.admin_id` to the claiming admin;
- sets `expert_id` on the lead's sales meeting(s) to the claiming admin.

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
| `GET /admin/leads/{lead}/items?type=` | 200 | `{ "data": { "items": [LeadItemResource], "summary": { "products", "bundles", "custom_products", "pending_price", "awaiting_data_entry" } } }` |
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

Cartable/lead cards also include `can_take`, `can_assign`, and `can_manage`
(booleans) for the acting admin; see **Lead creation, cartable & assignment
permissions** above.

`LeadItemResource`: `id, type, product{id,name,featured_image}|null,
bundle{id,name,featured_image}|null, custom_name, custom_photo_media_id,
custom_photo_url, quantity, status, price_status, components[],
data_entry_request|null`.
`LeadItemComponentResource`: `id, product{id,name,featured_image}|null, quantity, status, price_status`.
`DataEntryRequestResource`: `id, name, photo_media_id, photo_url, quantity, status,
product{id,name}|null, assigned_to`.
`LeadCategoryResource`: `id, name, slug, is_active`.

- `product.featured_image` / `bundle.featured_image` are the row image URLs
  (`null` / `""` when none).
- `custom_photo_url` is the uploaded custom-product photo URL (`null` when none).
- `photo_url` is the uploaded data-entry request photo URL (`null` when none).

### Evaluation brief (v2)

`GET /admin/input-requests` (list) and `GET /admin/input-requests/{lead}` (show)
return the evaluation brief. Permission: `marketing.input-requests.view` (or
`marketing.input-requests.manage`). Approve/reject require
`marketing.input-requests.manage`. Each list row includes `new_customer`,
`similar_customers`, and `messages`; the show returns the full brief plus
`lead_detail` (`LeadResource`) and `notes` (`LeadNoteResource[]`).

Lead detail and notes are authorized by domain access: `marketing.input-requests.*`
can view/manage evaluation leads (`stage = lead`), `crm.leads.*` can view/manage
second leads, and `sales.leads.negotiate` can view/manage own sale-stage leads
(`sales.leads.super-negotiator` is read-only for sale-stage leads and can change
the negotiator via `PUT /admin/leads/{lead}/assignee`).

> **Second leads are excluded.** `GET /admin/input-requests` only lists
> `is_second_lead = false` leads at `stage = lead`. CRM-created second leads
> (`is_second_lead = true`) are evaluated via `GET /admin/crm/second-leads`;
> `GET /admin/input-requests/{lead}` and the approve/reject actions return `404`
> for a second lead.

```json
{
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
          "assigned_admin": { "id": 5, "full_name": "..." } }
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

- `similar_customers` matched by **token/partial** `trade_name`/`legal_name`
  (e.g. «بهار الماس» matches «بهار» and «مواد غذایی بهار»), plus exact
  `national_id`, contact `phone`, `email`.
- `units[].available` / `reason` (`active_admin` | `reserved` | null) come from the
  assignment binding rule.
- `messages` are advisory rows; the evaluator **manually selects** a customer.
- **Manual selection is always allowed**, even when `similar_customers` is empty:
  search any customer with `GET /admin/customers?search=` and send its id as
  `existing_customer_id`.
- Approve with `existing_customer_id` to assign an existing customer (backend
  re-checks unit availability), or omit it to keep the new customer.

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
- `lead` stage keeps its SLA (from `crm_sla_stages.lead`); `funnel_3` has no
  deadline until the negotiator marks the meeting attended (`POST
  /admin/sales-meetings/{meeting}/attend`), then the timer starts from
  `crm_sla_stages.funnel_3`. `funnel_5`, `invoiced`, `cold_pool`, `death_pool`,
  `cancelled` have no SLA.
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

Query: `stage`, `exclude_stage`, `pool`, `admin_id`, `search`, `page`, `per_page`.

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
  (`استخر مرگ` for rejection). `{reason}` is `rejection_reason_title`;
  `{description}` is `rejection_notes`.

## 6. Request a lead (marketing assignment)

`POST /admin/leads/request`

Picks a random `base_pool` lead and assigns it to the current admin → `assigned_to_admin`.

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
`negotiator`, sets `admin_id` and the meeting `expert_id`.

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

Alternative (lead detail): `POST /admin/leads/{lead}/invoice` — moves the lead to `pre_invoice` and generates the pre-invoice code.

Guards:
- lead must be in a sale stage
- `total_budget` + `purchase_volume` set
- at least one requested bundle

Side effects:
- advances the sales meeting one step
- advances the lead one step
- `sale_assigned` → `pre_invoice` (generates the pre-invoice code)

## 11. Reject / revive / return to pool

- `POST /admin/leads/{lead}/reject` → `cold_pool` (sale stages) or `death_pool`
- `POST /admin/leads/{lead}/revive` → `base_pool`
- `POST /admin/leads/{lead}/return-to-pool` → `base_pool`, clears `admin_id`

## 12. Notes

- `GET /admin/leads/{lead}/notes` — lead notes only (`LeadNoteResource[]`).
- `GET /admin/leads/{lead}/notes-feed` — combined read-only timeline of the
  lead's notes + notes of **all** sales meetings of that lead.
- `POST /admin/leads/{lead}/notes` → `{ "title": "...", "body": "...", "lead_stage": "funnel_1_1" }`

### Notes feed

`GET /admin/leads/{lead}/notes-feed`

- Permission: same as `GET /admin/leads/{lead}` (domain access via
  `LeadAccess::canViewLead`) — any role that can view the lead (including
  super-admin and read-only super-negotiator for sale-stage leads).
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
- `lead_code` is the lead's pre-invoice code (`leads.lead_code`, کد لید) for
  both sources.
- `GET /admin/leads/{lead}` does not embed `sales_meetings[].notes`; use this
  endpoint for the combined timeline.

Each note carries:

| Field | Meaning |
|---|---|
| `side` | `marketing` or `sale` (derived from the lead stage at creation). |
| `stage` | `lead_create` (note added at lead creation), `evaluation` (note added while the lead is at `lead`), or the funnel stage value (`funnel_1_1` … `funnel_5`). |
| `lead_id` | the lead row id (`leads.id`, شناسه لید). |
| `lead_code` | the lead's pre-invoice code (`leads.lead_code`, کد لید) for display. |

- `lead_stage` is optional; when omitted, the lead's current stage is used.
- Notes created at lead creation (`POST /admin/leads` with `note`) get
  `side = marketing`, `stage = lead_create`.

## Bulk import (Excel)

Bulk-create marketing leads from an Excel sheet. Leads follow the **normal
add-lead path**, so they are **not bypassing evaluation**. An existing customer
whose organization unit already has a negotiator becomes a **second lead**
(`is_second_lead = true`), exactly like `POST /admin/leads`.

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
      { "row": 2, "status": "created", "lead_id": 10, "trade_name": "شرکت آزمون الف", "is_second_lead": false },
      { "row": 3, "status": "created", "lead_id": 11, "trade_name": "استارتاپ آزمون", "is_second_lead": false },
      { "row": 4, "status": "skipped", "reason": "duplicate", "trade_name": "شرکت آزمون الف" },
      { "row": 5, "status": "failed", "trade_name": null, "errors": { "trade_name": ["The trade name field is required."] } }
    ]
  }
}
```

- `status` per row: `created` | `skipped` | `failed`.
- `skipped.reason` is `duplicate`.
- `failed.errors` is keyed by field (or `row` for unexpected errors).
- `is_second_lead` tells the frontend whether the row went to the CRM second-lead
  queue instead of evaluation.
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
- `LeadFinalizeSeeder` advances them to `funnel_4` (generates `lead_code`) and
  completes their sales meetings.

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
