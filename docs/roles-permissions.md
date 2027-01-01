# Roles, modules & permissions — API contract

Base path: `/admin` · auth: Sanctum `admin-api` Bearer token.

## Model

- **Module** = display gate (menu/section). Derived from `config/permissions.php`.
- **Permission** = action gate. Name is `{module}.{action}`; an `.own` suffix
  limits the action to the admin's own records (`created_by = user`).
- **Role** = a global bundle of `modules[]` + `permissions[]`. Created by
  super-admin. No department scoping.
- **Department** = fixed seeded grouping + filter only. No permission effect.
- **Admin** = roles + departments (grouping).

```
Role: { modules: [...], permissions: [...] }
Admin: { roles: [...], departments: [...] }
Frontend: menu = union(role.modules), actions = union(role.permissions)
```

## 1. Modules

`GET /admin/modules` (permission `admins.roles.view` or `admins.roles.assign`)

```json
{
  "modules": [
    {
      "key": "products",
      "label": "کالاها",
      "permissions": [
        { "name": "products.view", "label": "مشاهده کالاها", "scope": "all" },
        { "name": "products.manage", "label": "مدیریت کالاها", "scope": "all" },
        { "name": "products.manage.own", "label": "مدیریت کالاها (فقط کالاهای خودم)", "scope": "own" }
      ]
    }
  ]
}
```

- Derived from `config/permissions.php`; adding a module there includes it here.
- `scope` is `all` (no suffix) or `own` (`.own` suffix).
- The `settings` module covers global settings and audit logs:
  `settings.view`, `settings.manage`, `audit-logs.view`.
  `settings.view` / `settings.manage` gate `/admin/settings` (see
  `docs/flows/29-app-settings.md`).
- The `notifications` module covers notification settings:
  `notifications.view` / `notifications.manage` gate
  `/admin/notification-settings` (see `docs/notifications.md`). The admin's own
  notification list (`/admin/notifications`) stays open to any authenticated
  admin.
- The `sales` module includes the shop: `sales.shop.view`, `sales.shop.manage`.
- Audit logs are protected by `audit-logs.view` (super-admin bypasses).

## 2. Permission catalog

`GET /admin/permissions` (permission `admins.roles.view` or `admins.roles.assign`)

### Marketing permissions

- `marketing.settings.view` / `marketing.settings.manage` — input sources and
  lead categories.
- `marketing.input-requests.view` / `marketing.input-requests.manage` — the
  marketing evaluation queue (`/admin/input-requests`). `view` covers the list,
  show and rejection reasons; `manage` covers approve/reject.
- `marketing.leads.view` / `marketing.leads.manage` — general lead operations.
  `manage` covers create, update, delete, advance, reject/revive, schedule,
  invoice, notes and import. Manual reject is allowed from marketing funnel
  stages (`funnel_1_1`, `funnel_2_1`, `funnel_2_2`), sale stages and
  `cancelled` (see flow 13 §11).
- `marketing.leads.pools.view` / `marketing.leads.pools.manage` - the lead and
  marketing cold pools (`lead`, `cold_pool`); CRM cold-pool leads
  (`cold_pool_source = crm`) are excluded from these marketing views. `manage`
  covers pool actions on marketing cold-pool leads (`return-to-pool`,
  `assign-marketing-specialist`). Pool actions reject sale
  stages/`invoiced` and CRM cold-pool leads with `422`. Manual reject is
  governed by `can_manage`, not by `pools.manage` alone.
- `marketing.leads.death-pool.view` / `marketing.leads.death-pool.manage` - the
  death pool (`استخر خاموش`). Non-CRM death-pool leads are visible only to
  admins with these permissions (seeded to `marketing-team-lead`; super-admin
  and system-manager have them via wildcard permissions) and are hidden from
  other admins in lead lists and pool stats. CRM-origin death-pool leads are
  also viewable read-only by marketing viewers (`marketing.leads.view` /
  `marketing.leads.manage` / `marketing.leads.pools.view`), by
  `crm.leads.pools.view`/`manage`, and by the owning CRM specialist. `manage`
  covers `return-to-cold-pool` (non-permanent, non-CRM leads only; a
  sales-origin death-pool lead returns with `cold_pool_source = sales`);
  `revive` and manual `reject` are not allowed from the death pool.
  `sales.leads.super-negotiator` can send sales cold-pool leads to the
  returnable death pool via `POST /admin/leads/{lead}/send-to-death-pool`
  (`death_pool_permanent = false`, sales decision note recorded).
- `marketing.leads.prospector` — regular prospector.
- `marketing.leads.prospector-head` — prospector team head.
- `marketing.leads.prospector-manager` — prospecting manager; not assignable to
  a lead.
- `marketing.showroom.view` / `marketing.showroom.manage` — weekly hours and
  showroom rules.
- `marketing.showroom-slots.view` / `marketing.showroom-slots.manage` —
  showroom slots and availability.
- `sales.leads.negotiate` — negotiator.

Removed marketing permissions: `marketing.input-sources.view/manage`,
`marketing.lead-categories.view/create/edit/delete`,
`marketing.leads.create`, `marketing.leads.edit`, `marketing.leads.delete`,
`marketing.leads.evaluate`, `marketing.leads.prospect`, and
`crm.leads.prospect`. No automatic migration of existing role permissions.

Behavior:
- Form create (`POST /admin/leads`): prospector creates and is assigned to self;
  head/manager create unassigned.
- Upload (`GET /admin/leads/import/template`, `POST /admin/leads/import`):
  head/manager and non-prospector `marketing.leads.manage`; prospector cannot
  upload.
- Cartable (`GET /admin/leads/my`): always person-specific — every admin
  (prospector, head, manager, super-admin) sees only leads assigned to self.
  The cartable is closed (`403`) for roles `marketing-team-lead` and
  `sales-manager`; super-admin keeps access. Use `GET /admin/leads` for the
  full listing.
- Marketing specialist listing (`GET /admin/leads`, `/dashboard/marketing/leads`):
  a prospector sees every lead whose latest `lead_assignments` row with role
  `prospector` belongs to them, across all stages (including sale stages,
  `invoiced`, pools and `cancelled`). The lead disappears from their list and
  detail access (`403`) as soon as a `customer_unit_crm_specialists` binding
  exists for the lead's customer + organizational unit. Sale-stage and pool
  leads are read-only (`can_manage = false`). `GET /admin/leads/stats` uses the
  same scope, and the `pending_assignment` list filter / stats counter follow
  that scope as well.
- `POST /admin/leads/{lead}/take` — `marketing.leads.prospector-head`, except
  role `marketing-team-lead` (`can_take = false`, `403`). Leads in pending
  assignment (`is_pending_assignment`, see below) cannot be taken by anyone
  (`can_take = false`, `403`).
- `POST /admin/leads/request` — closed (`403`) for role `marketing-team-lead`;
  picks only `funnel_1_1` leads with `admin_id = null` that have no active
  `team_lead` assignment.
- **Pending assignment** (evaluation `action = team_lead`): the lead is in
  `funnel_1_1` with `admin_id = null` and an active `lead_assignments` row
  with role `team_lead` (assignment responsibility only, no deadline/SLA).
  Until a specialist is assigned via `PUT /admin/leads/{lead}/assignee`,
  `can_manage = false` for everyone (view + assign only; super-admin too);
  assigning releases the `team_lead` row and transfers ownership.
  `LeadResource` exposes `is_pending_assignment` (bool); the same condition is
  counted by `GET /admin/leads/stats` (`pending_assignment`) and filtered by
  `GET /admin/leads?pending_assignment=1`, both within the caller's
  `LeadAccess::scopeLeadsForView` scope.
- `PUT /admin/leads/{lead}/assignee` — `marketing.leads.prospector-head` or
  `marketing.leads.prospector-manager` for marketing-stage leads (target must be
  active with `marketing.leads.prospector` or `marketing.leads.prospector-head`
  and not `marketing.leads.prospector-manager` or `marketing-team-lead`);
  `sales.leads.super-negotiator` for sale-stage leads (target must be an active
  negotiator with `sales.leads.negotiate` or `sales.leads.super-negotiator`,
  not `sales-manager`).
- Picker: `GET /admin/admins?lead_permission=prospector` lists active
  prospectors and prospector heads; excludes managers and
  `marketing-team-lead`. `?negotiator_permission=negotiator` excludes
  `sales-manager`.

### Sales permissions

- `sales.invoices.view` / `sales.invoices.manage` / `sales.invoices.manage.own`
  - invoice listing and management. `manage.own` is limited to
  `created_by = current admin`.
- `sales.pre-invoices.view` / `sales.pre-invoices.manage` /
  `sales.pre-invoices.manage.own` - pre-invoice listing and management.
  `manage.own` is limited to `created_by = current admin`.
- `sales.shop.view` / `sales.shop.manage` - shop access; `view` can call the
  checkout preview; `manage` covers adding to cart, submitting the order, and
  using coupons.
- `sale-pricing.view` / `sale-pricing.manage` - sale pricing pages and saving
  sale prices.
- `sales.price-inquiries.view` / `sales.price-inquiries.manage` - sale-side
  price inquiry listing and requesting.
- `sales.coupons.view` / `sales.coupons.manage` - coupons.
- `sales.credits.view` / `sales.credits.manage` - credits.
- `sales.leads.negotiate` - negotiator.
- `sales.leads.super-negotiator` - supernegotiator.

Removed sales permissions: `sale-pricing.edit`, `price-inquiries.request`,
`sales.input-requests.view`, `sales.input-requests.manage`,
`sales.meetings.view`, `sales.meetings.manage`, and the old
`sales.pre-invoices.manage`-only behavior. The sales lead endpoints
(`/admin/sales/request`, `/admin/sales/leads/{lead}/final-info|products|finalize|reject`)
and sales meetings (`/admin/sales-meetings*`) now use `sales.leads.negotiate` /
`sales.leads.super-negotiator`. No automatic migration of existing role
permissions.

Behavior:
- `GET /admin/pre-invoices?type=pre_invoice` uses the pre-invoice permissions;
  `?type=invoice` uses the invoice permissions. `manage.own` scopes the list and
  record actions to `created_by = current admin`.
- `sales.shop.manage` can use the checkout endpoints (`lead`, `bank-accounts`,
  `preview`, `store`); `sales.shop.view` can use `preview` only.
- Every seeded role includes `sales.shop.view` (added by `RoleSeeder`).
- `GET /admin/sales/products` uses `sales.price-inquiries.view`,
  `data-entry-requests.view|manage`, `products.view`, `marketing.leads.*`, or
  `crm.leads.cartable.*`; `/admin/sales/price-inquiries` uses
  `sales.price-inquiries.view`; `POST /admin/sales/price-inquiries` uses
  `sales.price-inquiries.manage`. `GET /admin/sales/price-inquiries/{request}`
  uses `sales.price-inquiries.view`, `price-inquiries.view`, or a supply role,
  then enforces the record-level `PriceInquiryRequestPolicy::view` scope
  (printed manager printed-only; officers only when their assigned supplier is
  attached).
- `GET /admin/sales-meetings/my` and `GET /admin/sales-meetings/stats`:
  negotiator and supernegotiator both see only their own meetings (cartable).
  The cartable (list + stats) is closed (`403`) for role `sales-manager`;
  super-admin keeps access. Supernegotiator still sees all meetings on
  `GET /admin/sales-meetings` and cannot manage other negotiators' meetings.
- Super-admin must be the lead/meeting assignee to complete lead data or
  meetings (it can take/assign itself first). In inquiry stage 2, super-admin
  can submit/finalize pricing only when the supplier has no assigned specialist
  (or is assigned to super-admin).
- `POST /admin/sales-meetings/{meeting}/take` is a supernegotiator action,
  closed (`403`) for role `sales-manager` (`SalesMeetingResource.can_take` is
  `false`). Changing the negotiator is done
  inside the lead (`PUT /admin/leads/{lead}/assignee`), not from the cartable;
  `PUT /admin/sales-meetings/{meeting}/assignee` is not available to
  supernegotiators.
- Negotiator pickers list both `sales.leads.negotiate` and
  `sales.leads.super-negotiator`; `GET /admin/admins?negotiator_permission=negotiator`
  returns both, excluding `sales-manager`.
- `sales-manager` cannot request/claim sales leads: `GET /admin/sales/request/brief`
  and `POST /admin/sales/request` return `403`, and `can_take = false` on sale
  leads (`LeadResource`). Assigning a lead or meeting to a `sales-manager` as a
  negotiator is rejected (`422` on `assigned_admin_id`). Super-admin keeps
  access.
- Supernegotiator has built-in `marketing.leads.view` (derived in effective
  permissions, not seeded) and can view and manage any sale-stage lead
  (`funnel_3` or later). It can change the negotiator on sale-stage leads via
  `PUT /admin/leads/{lead}/assignee`, and manages cold-pool leads with
  `cold_pool_source = sales` (including
  `POST /admin/leads/{lead}/assign-sales-specialist` and
  `POST /admin/leads/{lead}/send-to-death-pool`). Sales SLA expiry moves expired
  `negotiator` leads (`funnel_3`/`funnel_4`) to the sales cold pool; sales write
  endpoints return `422` on `lead` while the lead is expired (`sla_expired_at`)
  or in `cold_pool`/`death_pool`.

### Supply role additions

- `supply.officer` — «کارشناس تامین»
- `supply.printed-officer` — «کارشناس چاپ»
- `supply.manager` — «مدیر تامین»
- `supply.printed-manager` — «مدیر چاپ»
- `supply.settings.view` — «مشاهده تنظیمات تامین» (supplier work areas and categories)
- `supply.settings.manage` — «مدیریت تنظیمات تامین» (supplier work areas and categories)
- `supply.settings.manage` does not imply `supply.settings.view`; grant both for read + write.

These permissions take precedence over the legacy module permissions for the
affected supply screens (suppliers, supplier approvals, supplier accounting).
Admins without any new supply permission keep the legacy behavior for those
screens. Supply orders and inquiries are **supply-role only** (the legacy
`production.supply-orders.*` and `inquiries.*` permissions are removed).
Existing `.own` permissions remain for other parts.

Removed inquiries permissions: `inquiries.view`, `inquiries.create`,
`inquiries.edit`, `inquiries.delete`, `inquiries.submit`, `inquiries.cancel`
and their `.own` variants. The `inquiries` module key remains as a menu/display
gate with no permissions; the inquiries flow is gated by the supply roles.
No automatic migration of existing role permissions.

- `approvals.view` gates supplier approval (`POST /admin/suppliers/{supplier}/approve|reject`)
  and the pending queue (`GET /admin/suppliers?status=pending_approval`); supply
  managers also have access.

- Printed roles (`supply.printed-officer`, `supply.printed-manager`) can only
  access printed items.
- Non-printed roles can access printed and non-printed items.
- Assigned-admin picker: `GET /admin/admins?supply_permission=officer|printed_officer`
  filters by permission, excludes super-admins, and uses no department filter.
- Supplier assignment validation: printed supplier → `supply.printed-officer`;
  non-printed supplier → `supply.officer` and not `supply.printed-officer`.

### Warehouse permissions

- `warehouses.view` — view all warehouses and stock.
- `warehouses.manage` — view and manage all warehouses (CRUD, users, stock view).
- `warehouses.manage.own` — view and manage only warehouses assigned to the admin (`warehouse_admin`).
- `warehouses.stock.adjust` — manual stock adjustment (`POST /admin/warehouse-stock/adjust`), separate from `warehouses.manage`.
- `warehouses.view` + `warehouses.manage.own` — view all warehouses/stock, manage only assigned warehouses.
- `warehouses.manage.own` alone — assigned warehouses/stock are listed and manageable.
- `warehouses.view` alone — view all warehouses/stock and the warehouse incoming
  queue scoped to assigned warehouses; can accept/reject incoming supply orders
  only for assigned warehouses (`warehouse-approve`). Cannot manage warehouses or
  adjust stock.
- Seeded `warehouse-specialist` has `warehouses.view` only (no
  `warehouses.manage.own` / `warehouses.stock.adjust`); `warehouse-manager` keeps
  `warehouses.view`, `warehouses.manage`, `warehouses.stock.adjust`.
- Old `production.warehouses.view` / `production.warehouses.manage` are removed.

### Operation decisions & operation bundles permissions

- `operation-decisions.view` — view operation decisions and operation shifts.
- `operation-decisions.manage` — create operation decisions (supply order / production batch).
- `operation-bundles.view` — view `/admin/operation/bundles` and `/admin/operation/bundles/{bundle}`.
- `operation-bundles.manage` — update `/admin/operation/bundles/{bundle}`.

Removed operations permissions:
- `operations.view`, `operations.create`, `operations.edit`, `operations.delete` — removed with `/admin/operations` CRUD and the `operations` / `operation_groups` tables.
- `operations.groups.manage` — removed with `GET /admin/operations/groups`, `POST /admin/operations/groups`, `POST /admin/operations/groups/{group}/deactivate`.
- `operations.pricing.bulk-update` — removed with `POST /admin/operations/bulk-update-price`.

### Data entry request permissions

- `data-entry-requests.view` — view data-entry requests.
- `data-entry-requests.manage` — assign/cancel data-entry requests.
- `GET /admin/data-entry-requests` and `GET /admin/data-entry-requests/{request}` use `data-entry-requests.view`.
- `POST /admin/data-entry-requests/{request}/assign` and `POST /admin/data-entry-requests/{request}/cancel` use `data-entry-requests.manage`.
- `data-entry-requests.manage` does not imply `data-entry-requests.view`; grant both for read + write.

### Bundle permission additions

- `bundles.view` — view all bundles.
- `bundles.manage` — view all and manage all bundles.
- `bundles.manage.own` — view and manage only bundles where `created_by = current admin`.
- `bundles.view` + `bundles.manage.own` — view all bundles, manage only own bundles.
- `bundles.manage.own` alone — own bundles are listed and can be managed.
- `bundles.manage.own` own means record ownership (`created_by`), not component assignment.
- Old `bundles.create`, `bundles.edit`, `bundles.delete`, `bundles.archive` and their `.own` variants are removed.
- `bundles.pricing.manage` is removed; it was unused (no endpoint/controller used it).

### Product permission additions

- `products.view` — view all products.
- `products.manage` — view all and manage all products.
- `products.manage.own` — view and manage only products where `created_by = current admin`.
- `products.view` + `products.manage.own` — view all products, manage only own products.
- `products.manage.own` alone — own products are listed and can be managed.
- `products.manage.own` own means record ownership (`created_by`), not component assignment.
- Old `products.create`, `products.edit`, `products.delete`, `products.archive` and their `.own` variants are removed.
- `products.supplier-inquiry.manage` is removed; `POST /admin/products/{product}/supplier-inquiry-preference` is now gated by `supply.manager` / `supply.printed-manager`.

### Product & bundle settings additions

- `products.settings.view` / `products.settings.manage` — product settings
  (product categories, brands, colors, units of measure).
- `bundles.settings.view` / `bundles.settings.manage` — bundle settings
  (bundle categories, bundle tags, bundle badges).

The old per-entity permissions (`categories.*`, `brands.*`, `colors.*`,
`unit-of-measures.*`, `tags.*`, `badges.*`) and `bundles.tags.manage` /
`bundles.badges.manage` are removed. Product categories and bundle categories
are separate: product categories use `products.settings.*`, bundle categories
use `bundles.settings.*`. No automatic migration of existing role permissions.

### Design project permissions

- `design-projects.view` — read all design projects/components (view only).
- `design-projects.manage` — manage all design projects/components (view all, edit any, change/clear assignees).
- `design-projects.manage.own` — manage own (view all, edit only components/briefs assigned to the admin, take unassigned tasks).

The old `design.projects.view` / `design.projects.manage` permissions are removed.
Assigned admins must have at least `design-projects.manage.own` or `design-projects.manage`.
Picker: `GET /admin/admins?design_permission=manage` returns admins with either manage permission.

### CRM additions

- `crm.customers.view` / `crm.customers.manage` / `crm.customers.request-lead`
  — customers. `manage` covers create, update, delete, activate/deactivate and
  notes. `crm.leads.manage` also allows updating a customer
  (`PUT /admin/customers/{customer}`) but not
  create/delete/activate/deactivate or notes. `request-lead` allows a CRM
  specialist to add a lead only for a customer unit bound to them.
- A user with role `crm-specialist` (without `crm.customers.manage`) sees only
  customers bound to them in `customer_unit_crm_specialists`; the customer list
  exposes `crm_assigned_units`, and profile endpoints return `403` for unbound
  customers.
- `crm.leads.cartable.view` / `crm.leads.cartable.manage` /
  `crm.leads.cartable.manage.own` — the CRM lead cartable
  (`GET /admin/crm/leads/my`). `view` and `manage` see all referred leads
  (`crm_referred_at`) plus leads awaiting evaluation (`stage = lead` with
  `crm_specialist_id`); `manage.own` sees only leads assigned to the acting
  admin (`admin_id`) and pending-evaluation leads created by them
  (`crm_specialist_id = current admin`). Query `mine=1` filters to own leads;
  `GET /admin/crm/leads/stats` returns `{ total, pending_evaluation, funnel_2_1,
  funnel_2_2 }`. Cold-pool leads are not part of the CRM cartable; the
  cartable list and stats (and the `crm.cartable.*` dashboard widgets) are
  closed (`403`) for role `crm-manager`; super-admin keeps access.
  The specialist sees their own leads (including assigned customer units'
  cold-pool leads) read-only in the leads control center (`GET /admin/leads`
  and `/admin/leads/stats`, scoped by `LeadAccess::scopeLeadsForView`). Editing
  a marketing cold-pool lead still requires `marketing.leads.manage` or
  `marketing.leads.pools.manage`.
- `crm.leads.pools.view` / `crm.leads.pools.manage` — the CRM cold pool
  (`cold_pool_source = crm`). `view` lists CRM cold-pool leads; `manage` covers
  `assign-crm-specialist` (seeded to `crm-manager`).
  A CRM specialist who owns the lead (`crm.leads.cartable.manage.own`) can view
  it read-only.
- `crm.happy-calls.view` / `crm.happy-calls.manage` / `crm.happy-calls.evaluate`
  — post-delivery happy-call flow (see `docs/flows/32-happy-calls.md`):
  - `view`: read access to the assigned invoice's delivery/qualification
    endpoints (the duplicate `GET /admin/happy-calls/my` endpoint was removed)
  - `manage`: CRM manager list (`GET /admin/happy-calls/manager`) and assignment
    (`POST /admin/happy-calls/{happyCall}/assign`)
  - `evaluate`: submit the order qualification for an assigned happy call
- CRM add-lead (`POST /admin/customers/{customer}/leads`) requires
  `crm.customers.manage` or `crm.customers.request-lead` (only for a unit bound
  to the specialist) and a unit with a negotiator binding; the lead enters the
  unified evaluation queue at `lead` stage, and if created by a CRM specialist
  it stores `crm_specialist_id` and appears in their CRM cartable under
  «در انتظار ارزیابی».
- `crm.leads.view` / `crm.leads.manage` are legacy CRM lead permissions kept for
  compatibility (customer edit/CRM record access); seeded CRM roles use the
  cartable and happy-call permissions instead.
- CRM specialists can access only their assigned invoices through
  `HappyCallAccess`; delivery permissions (`production.deliveries.*`) remain
  unchanged for delivery staff.
- Customer + unit CRM specialist bindings (`GET/PUT
  /admin/customers/{customer}/crm-specialists`) accept only active admins with
  role `crm-specialist`; the customer CRM specialists tab picker uses
  `GET /admin/admins/picker?crm_role=specialist`.

Removed CRM permissions: `crm.customers.create`, `crm.customers.edit`,
`crm.customers.delete`, `crm.leads.create`. No automatic migration of existing
role permissions.

### Production permissions

- `production.batches.view` / `production.batches.manage` — production batches
  (`/admin/production-batches`) read endpoints (`view` / `manage`).
- `production.operations.view` / `production.operations.manage` — production
  operations screen (`/dashboard/production/operations`). `view` grants the
  operations read endpoints (monitoring, stop reasons, active stop, config);
  `manage` grants operations actions (batch lifecycle actions: `line`, `start`,
  `split`, `approve-items`, `scrap`, `scraps`, `qc-scan`, `qc-scan-all`,
  `complete`, `send-to-delivery`, unit status, and total production
  `stop`/`resume`). Batch read endpoints stay on `production.batches.view`.
- `production.monitoring.view` — production monitoring (view only):
  `/admin/production/monitoring`, `/admin/production/stop-reasons`,
  `/admin/production/stops/active`, and `/admin/production/config` (shared with
  `production.slots.view` and `production.operations.view`). Stop/resume actions
  use `production.operations.manage`.
- `production.finalized-batches.view` / `production.finalized-batches.manage` —
  finalized batches report (`/admin/production/finalized-batches`).
- `production.deliveries.view` / `production.deliveries.manage` — deliveries and
  order qualification (`/admin/deliveries`).
- `production.slots.view` / `production.slots.manage` — production slots.

Removed production permissions: `production.supply-orders.view`,
`production.supply-orders.manage`. Supply orders are now supply-role only
(`supply.officer`, `supply.printed-officer`, `supply.manager`,
`supply.printed-manager`). No automatic migration of existing role permissions.

### Finance permissions

All finance screens expose `view` / `manage` pairs. `manage` also grants read
access on the GET routes.

- `finance.pre-invoices.view` / `finance.pre-invoices.manage` — Finance Approval
  (`/admin/finance/pre-invoices`): queue, detail, payment/invoice approve/reject.
- `finance.cancellation-requests.view` / `finance.cancellation-requests.manage`
  — Cancellation Requests (`/admin/finance/pre-invoices/cancellation-requests`).
- `finance.credits.view` / `finance.credits.manage` — Order Credits
  (`/admin/finance/credits`).
- `finance.customer-debts.view` / `finance.customer-debts.manage` — Customer
  Debts (`/admin/finance/customer-debts`).
- `finance.payments.view` / `finance.payments.manage` — due payments
  (`/admin/finance/payments`): pay, mark-paid, mark-bounced, mark-overdue,
  extend.
- `finance.coupon-budgets.view` / `finance.coupon-budgets.manage` — Sales
  Discount Budget (`/admin/finance/coupon-budgets`).
- `finance.supply-orders.view` / `finance.supply-orders.manage` — Supplier
  Payments (group permission for the supplier payment section).
- `finance.supply-order-payment-requests.view` /
  `finance.supply-order-payment-requests.manage` — Supplier Payment Requests
  (`/admin/finance/supply-order-payment-requests`).
- `finance.supply-order-payment-orders.view` /
  `finance.supply-order-payment-orders.manage` /
  `finance.supply-order-payment-orders.pay` — Payment Orders
  (`/admin/finance/supply-order-payment-orders`). `manage` covers creating and
  rejecting payment orders; `pay` is required to submit payment
  (`POST .../{paymentOrder}/pay`). `manage` does not grant `pay`.
  Seeded `treasury-specialist` has `pay` (not `manage`); `finance-manager` and
  `finance-specialist` keep `manage` (not `pay`).

Removed finance permissions: `finance.pre-invoices.approve`,
`finance.coupons.view`, `finance.coupons.manage`, `finance.credits.approve`,
`finance.payments.pay`, `finance.supply-orders.approve`. No automatic migration
of existing role permissions.

### Media permissions

- Every authenticated admin can upload media (`POST /admin/media/upload`); there
  is no `media.upload` permission anymore.
- `media.delete` — delete media (`DELETE /admin/media/{media}`). Granted to
  super-admin by default.

### Notification permissions

- `notifications.view` — list notification types and their delivery settings
  (`GET /admin/notification-settings`).
- `notifications.manage` — update a notification type's `enabled` flag and
  `roles` audience (`PUT /admin/notification-settings/{key}`).
- `notifications.manage` does not imply `notifications.view`; grant both for
  read + write.

Returns `groups[]` (same shape as modules) and a flat `permissions[]` list with
`id`, `name`, `label`.

## 3. Roles

| Method | Route | Purpose |
|---|---|---|
| GET | `/admin/roles?search=&per_page=` | list global roles |
| GET | `/admin/roles/{role}` | role + permissions + counts |
| POST | `/admin/roles` | create role |
| PUT | `/admin/roles/{role}` | update label/description/modules/permissions |
| DELETE | `/admin/roles/{role}` | delete (blocked if assigned) |
| GET | `/admin/roles/{role}/dashboard` | saved dashboard layout for the role (`admins.roles.view` or `admins.roles.assign`) |
| PUT | `/admin/roles/{role}/dashboard` | save dashboard layout (`admins.roles.assign`) |
| DELETE | `/admin/roles/{role}/dashboard` | reset dashboard layout to unconfigured (`admins.roles.assign`) |

- `admins.roles.view` - read-only role/catalog access (`GET /admin/roles*`,
  `GET /admin/modules`, `GET /admin/permissions`, `GET /admin/roles/{role}/dashboard`).
- `admins.roles.assign` - create/update/delete roles and assign permissions,
  including saving/resetting role dashboards. Dashboard contract and widget
  catalog: `docs/dashboard.md`.

`GET /admin/roles` and `GET /admin/roles/{role}` require `admins.roles.view` or
`admins.roles.assign`. Writes (`POST`/`PUT`/`DELETE`) require
`admins.roles.assign`.

### Create

```json
{
  "name": "supplier-manager",
  "label": "مدیر تامین",
  "description": "مدیریت تامین‌کنندگان",
  "modules": ["suppliers", "inquiries"],
  "permissions": [
    "suppliers.view", "suppliers.create", "suppliers.edit",
    "supply.manager"
  ]
}
```

- `name` is immutable after creation.
- `modules` must be existing module keys.
- `permissions` must be existing `admin-api` permission names.
- No enforcement that permissions belong to modules (human responsibility).

### Update

```json
{
  "label": "مدیر تامین ارشد",
  "description": "...",
  "modules": ["suppliers"],
  "permissions": ["suppliers.view", "suppliers.edit"]
}
```

`modules` and `permissions` replace the role's sets.

### Delete

- `409` for `super-admin`.
- `409` when the role is assigned to any admin.

### Role resource

```json
{
  "id": 12,
  "name": "supplier-manager",
  "label": "مدیر تامین",
  "description": "...",
  "modules": ["suppliers", "inquiries"],
  "permissions": ["suppliers.view", "suppliers.edit"],
  "permissions_count": 2,
  "admins_count": 1,
  "created_at": "1405/09/08 10:00",
  "updated_at": "1405/09/08 10:00"
}
```

### Seeded roles

`database/seeders/RoleSeeder.php` seeds the final role catalog (run after
`PermissionSeeder`). Role names are stable slugs; labels are Persian.

| # | Role name | Label | Modules |
|---|---|---|---|
| 1 | `data-entry-specialist` | کارشناس ورود اطلاعات | products, data-entry-requests |
| 2 | `design-operations-specialist` | کارشناس عملیات طراحی | products, bundles, design |
| 3 | `product-specialist` | کارشناس محصول | products, bundles, design, sales |
| 4 | `print-specialist` | کارشناس چاپ | suppliers, inquiries, price-inquiries, supplier-accounting, production, supply, products |
| 5 | `product-manager` | مدیر محصول | products, bundles, design, sales, suppliers, inquiries, price-inquiries, supplier-accounting, production, supply |
| 6 | `supply-manager` | مدیر تامین | suppliers, inquiries, price-inquiries, supplier-accounting, production, supply, products, sales |
| 7 | `supply-specialist` | کارشناس تامین | suppliers, inquiries, price-inquiries, supplier-accounting, production, supply, products |
| 8 | `operations-manager` | مدیر عملیات | production, products, bundles, operations |
| 9 | `warehouse-manager` | مدیر انبار | production, products |
| 10 | `warehouse-specialist` | کارشناس انبار | production, products |
| 11 | `sales-manager` | مدیر فروش | sales, sale-pricing, price-inquiries, products |
| 12 | `sales-specialist` | کارشناس فروش | sales, products |
| 13 | `marketing-manager` | مدیر مارکتینگ | marketing, crm, sales, products |
| 14 | `marketing-team-lead` | سرپرست تیم مارکتینگ | marketing, crm, sales, products |
| 15 | `marketing-specialist` | کارشناس مارکتینگ | marketing, sales, products |
| 16 | `crm-manager` | مدیر CRM | crm, sales, products |
| 17 | `crm-specialist` | کارشناس CRM | crm, sales, products |
| 18 | `lead-evaluator` | ارزیاب لید | marketing, crm, sales, products |
| 19 | `production-manager` | مدیر تولید | production |
| 20 | `production-specialist` | کارشناس تولید | production |
| 21 | `qc-specialist` | کارشناس QC | production |
| 22 | `delivery-specialist` | کارشناس تحویل | production |
| 23 | `finance-manager` | مدیر مالی | finance |
| 24 | `finance-specialist` | کارشناس مالی | finance |
| 25 | `treasury-specialist` | کارشناس خزانه | finance |
| 26 | `system-manager` | مدیر سیستم | all modules |

- `system-manager` gets every catalog permission except `admins.roles.assign`
  (it includes `admins.roles.view`).
- Supply-role mapping: `supply-manager` → `supply.manager`, `supply-specialist`
  → `supply.officer`, `product-manager` → `supply.printed-manager`,
  `product-specialist` → `supply.printed-officer`.
- `RoleSeeder` is idempotent (`updateOrCreate` + `syncPermissions`).
- `PermissionSeeder` only creates permissions, departments and `super-admin`;
  the old `manager`/`specialist`/`viewer` definitions were removed.
- Final permissions for the evaluation/CRM roles:
  - `lead-evaluator`: `marketing.input-requests.view/manage`,
    `marketing.leads.pools.view`, `crm.customers.view` (no `crm.leads.*`).
  - `crm-specialist`: `crm.leads.cartable.manage.own`, `crm.happy-calls.view`,
    `crm.happy-calls.evaluate`, `crm.customers.view`,
    `crm.customers.request-lead`, `sales.shop.view`, `products.view`.
    (No `marketing.*` or `crm.settings.*` permissions, so the Marketing and
    CRM settings menu sections stay hidden; cold-pool leads are view-only.)
  - `crm-manager`: `crm.customers.view/manage`, `crm.leads.cartable.manage.own`,
    `crm.leads.pools.view/manage`, `crm.happy-calls.view/manage`,
    `crm.settings.view/manage`, `sales.shop.view`, `products.view`. The CRM
    cartable permission stays seeded but the cartable endpoints (`/admin/crm/leads/my`,
    `/stats`) and `crm.cartable.*` dashboard widgets are closed for this role
    (`403`); the leads control center remains personal (own leads only), and
    the Marketing menu section is hidden.
  - `marketing-team-lead`: `marketing.leads.manage`, `marketing.leads.pools.view/manage`,
    `marketing.leads.death-pool.view/manage`, `marketing.leads.prospector-head`,
    `marketing.input-requests.view`, `marketing.settings.view`,
    `crm.customers.view`, `sales.shop.view`, `products.view`.
    The role has no cartable (`/admin/leads/my` → `403`) and cannot take or
    request leads (`can_take = false`; `/take`, `/request` → `403`); evaluation
    `team_lead` leaves the lead in pending assignment. Lead management and
    assignment remain available. This role (and super-admin) is also the only
    reviewer of Funnel 3 information discrepancies
    (`LeadAccess::isDiscrepancyReviewer`) — see flow 13. Customer/lead editing
    during a discrepancy (`PUT /admin/leads/{lead}/discrepancy-customer`) is
    disabled for all roles including super-admin (`403 discrepancy_edit_disabled`).
  - `marketing-specialist`: `marketing.leads.prospector`, `sales.shop.view`, `products.view`.

### Seeded test users

`database/seeders/RoleTestUsersSeeder.php` seeds one active admin per role
(password `12345678`, `first_name = تست`) for permission testing. Disable with
`ADMIN_SEED_ROLE_TESTERS=false`.

| Email | Role |
|---|---|
| `crm-manager@ara.com` | `crm-manager` |
| `crm-specialist@ara.com` | `crm-specialist` |
| `data-entry-specialist@ara.com` | `data-entry-specialist` |
| `delivery-specialist@ara.com` | `delivery-specialist` |
| `design-operations-specialist@ara.com` | `design-operations-specialist` |
| `finance-manager@ara.com` | `finance-manager` |
| `finance-specialist@ara.com` | `finance-specialist` |
| `lead-evaluator@ara.com` | `lead-evaluator` |
| `marketing-manager@ara.com` | `marketing-manager` |
| `marketing-specialist@ara.com` | `marketing-specialist` |
| `marketing-team-lead@ara.com` | `marketing-team-lead` |
| `operations-manager@ara.com` | `operations-manager` |
| `print-specialist@ara.com` | `print-specialist` |
| `production-manager@ara.com` | `production-manager` |
| `production-specialist@ara.com` | `production-specialist` |
| `product-manager@ara.com` | `product-manager` |
| `product-specialist@ara.com` | `product-specialist` |
| `qc-specialist@ara.com` | `qc-specialist` |
| `sales-manager@ara.com` | `sales-manager` |
| `sales-specialist@ara.com` | `sales-specialist` |
| `supply-manager@ara.com` | `supply-manager` |
| `supply-specialist@ara.com` | `supply-specialist` |
| `system-manager@ara.com` | `system-manager` |
| `treasury-specialist@ara.com` | `treasury-specialist` |
| `warehouse-manager@ara.com` | `warehouse-manager` |
| `warehouse-specialist@ara.com` | `warehouse-specialist` |

## 4. Effective access

`GET /admin/auth/permissions` returns (and `GET /admin/auth/me` returns the same
fields except `impersonation_enabled`):

```json
{
  "is_super_admin": false,
  "roles": ["supplier-manager"],
  "modules": ["suppliers", "inquiries"],
  "permissions": ["suppliers.view", "suppliers.edit", "supply.manager"],
  "departments": [
    { "id": 2, "key": "supply", "name": "تامین" }
  ],
  "impersonation_enabled": false
}
```

- `roles` = the admin's global role slugs (additive; used by the frontend to
  gate cartables/menu entries for `marketing-team-lead`, `sales-manager` and
  `crm-manager`).
- `modules` = union of the admin's role modules.
- `permissions` = union of role permissions + direct permissions.
- `departments` = the admin's departments (grouping only).
- `impersonation_enabled` = `config('app.impersonation_enabled')` (local user
  switcher availability; see section 10).
- Super-admin → `is_super_admin: true`, `modules` = all modules,
  `permissions: ["*"]`.

## 5. Departments

Fixed seeded list:

`product`, `supply`, `warehouse`, `design`, `production`, `operation`,
`marketing`, `sale`, `finance`, `crm`, `hr`, `management`.

- Departments are grouping + filtering only. No permission effect, **except**
  warehouse-user and supplier-marketer assignment, which are restricted to
  admins sharing a department with the acting admin (super-admins bypass).
- `GET /admin/departments/{department}` returns the department plus `roles[]`,
  each with the users who have that role:

```json
{
  "data": {
    "id": 2,
    "name": "تامین",
    "slug": "supply",
    "admins_count": 1,
    "roles": [
      {
        "role": "supplier-manager",
        "users": [
          { "id": 7, "full_name": "علی احمدی", "email": "ali@example.com" }
        ]
      }
    ]
  }
}
```

- `department_id` was removed from `suppliers`; suppliers are grouped by their
  categories/work areas instead.
- `GET /admin/suppliers` no longer accepts `department_id`.

## 6. Admin assignment

`POST /admin/admins` / `PUT /admin/admins/{admin}`:

```json
{
  "first_name": "علی",
  "last_name": "احمدی",
  "email": "ali@example.com",
  "phone": "09120000000",
  "password": "password123",
  "password_confirmation": "password123",
  "roles": ["supplier-manager"],
  "departments": [2]
}
```

- `phone` = optional; digits only, mobile `09xxxxxxxxx` or landline `0` + 9–10
  digits (see `docs/validation-formats.md`).
- `roles` = global role names.
- `departments` = department ids (grouping only).
- `status` = `active` | `suspended` (maps to `is_active`); `is_active` is also
  accepted. New admins default to `is_active = true`.
- Inactive admins (`is_active = false`) are rejected with `401` on every admin
  API request (`EnsureAdminActive`). Deactivating an admin revokes their tokens;
  an admin cannot deactivate themselves (`403`).

## 7. Frontend gating

```ts
can(permission) {
  if (isSuperAdmin) return true;
  return permissions.includes(permission) || permissions.includes(permission + '.own');
}
```

| UI element | Rule |
|---|---|
| Menu item / page route | show when the module is in `modules` |
| Create button | `can('<module>.create')` |
| Edit button / inline edit | `can('<module>.edit')` |
| Delete button | `can('<module>.delete')` |
| Archive | `can('<module>.archive')` |
| Approve / reject | `can('<module>.approve')` |
| `.own` action | `can('<module>.<action>.own')` and `record.created_by === currentUserId` |
| Super-admin | `is_super_admin = true` → show everything |

- The backend enforces permissions and `.own` scope; the UI is a convenience.
- After role/permission changes, refresh `GET /admin/auth/permissions`.
- No `department_slug` is needed for permissions.
- Role-based cartable gates (use the additive `roles` list from
  `GET /admin/auth/permissions`; super-admin bypasses):
  - `marketing-team-lead`, `sales-manager`: hide marketing cartable
    (`/leads/my` menu/page, lead card `can_take`, request-lead button).
  - `sales-manager`: hide sales meetings cartable (`/sales-meetings/my`, stats
    widget) and meeting take / sales request buttons (`can_take = false`).
  - `crm-manager`: hide CRM cartable (`/crm/leads/my`, stats, `crm.cartable.*`
    dashboard widgets).
  - These roles keep their other managerial menu entries and actions.
- On lead cards use `can_take`, `can_assign`, `can_manage` and
  `is_pending_assignment`: when pending assignment is true, hide take/edit
  actions (`can_manage = false`) and keep only view + assign; the «در انتظار
  تخصیص کارشناس» tag clears once a specialist is assigned.

## 8. Shared read endpoints & domain authorization

Authorization is based on the **resource and action**, not on the screen that
calls the endpoint. The frontend may reuse shared read endpoints across screens.

### Shared reference endpoints (any authenticated admin)

These are lookups/reference data and do not require a module permission:

- `GET /admin/admins/picker` — minimal admin picker (`id`, `full_name`,
  `is_active`). Supports the same filters as `GET /admin/admins`
  (`supply_permission`, `design_permission`, `lead_permission`,
  `negotiator_permission`, `crm_role`). CRM specialists are selected with
  `crm_role=specialist` (active admins with role `crm-specialist`); the
  permission-based `crm_permission` filter was removed. Use this for pickers;
  `GET /admin/admins` remains the admin-management list (`admins.view`).
- `GET /admin/rejection-reasons` — active rejection reasons (optional
  `context`, `is_active`, `per_page`). Writes remain `approvals.reasons.manage`.
- `GET /admin/states`, `GET /admin/cities` — geography reference data.
- `GET /admin/notifications` — the acting admin's own notifications (see
  `docs/notifications.md`).
- `GET /admin/input-sources`, `GET /admin/input-sources/{inputSource}` — input
  source reference data. Writes remain `marketing.settings.manage`.
- `GET /admin/lead-categories` — lead category reference data. Writes remain
  `marketing.settings.manage`.
- `GET /admin/showroom-slots/availability` — showroom availability lookup.
  `GET /admin/showroom-slots` (settings list) remains
  `marketing.showroom-slots.view`.
- `GET /admin/sales/products`, `GET /admin/sales/bundles` — sale-side
  product/bundle pickers.
- `GET /admin/product-categories` — product category lookup.
  `GET /admin/product-categories/{category}` and writes remain gated by product
  settings/manage permissions.
- `GET /admin/bundles/product-options` - variation options for the bundle
  product select.
- `GET /admin/widgets/dashboard` - dashboard widget catalog (any authenticated
  admin; frontend owns labels/icons by key). See `docs/dashboard.md`.
- `GET /admin/dashboard` - the acting admin's resolved dashboard layout for
  their roles (any authenticated admin; permission-filtered). See
  `docs/dashboard.md`.

### Domain record reads

Domain record endpoints are authorized by policies/access helpers, not by a
single route module permission. The route middleware is only a coarse gate; the
controller/policy decides `view`/`manage` from the record context:

- **Leads** (`LeadAccess`): marketing roles, prospecting roles, pools,
  `marketing.input-requests.*` (all evaluation leads at `stage = lead`),
  `crm.leads.cartable.*` (referred CRM leads, `crm_referred_at`),
  `sales.leads.negotiate` (own sale-stage leads), `sales.leads.super-negotiator`
  (any sale-stage lead, plus cold-pool leads with `cold_pool_source = sales`;
  can reassign the negotiator via `PUT /admin/leads/{lead}/assignee`, and can
  send sales cold-pool leads to the returnable death pool). Sales write
  endpoints are blocked with `422` on `lead` for expired (`sla_expired_at`) and
  `cold_pool`/`death_pool` leads.
  Death-pool leads are visible/managed only with
  `marketing.leads.death-pool.view/manage` (or super-admin), except CRM-origin
  death-pool leads which are also viewable read-only by
  `marketing.leads.view`/`manage`/`pools.view`, `crm.leads.pools.view`/`manage`
  and the owning CRM specialist; CRM cold-pool leads (`cold_pool_source = crm`)
  are visible/managed with `crm.leads.pools.view/manage` (or read-only for the
  owning CRM specialist) and are excluded from marketing lead lists.
- **Happy-call invoices** (`HappyCallAccess`): delivery staff with
  `production.deliveries.view/manage` or the assigned CRM specialist
  (`crm.happy-calls.view/evaluate` + `happy_calls.crm_specialist_id = admin`).
- **Customers** (`CustomerPolicy`): `crm.customers.*`, lead permissions
  (including `marketing.leads.prospector*`, `sales.leads.negotiate`,
  `sales.leads.super-negotiator`), sales pre-invoice/invoice/credit/shop
  permissions, finance permissions, supply-order permissions and supply roles.
- **Pre-invoices / invoices** (`SaleAccess`): sales pre-invoice/invoice
  permissions, finance pre-invoice/credits/payments/cancellation/supply-payment
  permissions, sales credits/shop permissions.
- **Credits** (`CreditPolicy`): `sales.credits.*`, `finance.credits.*`,
  `finance.payments.*`, `sales.pre-invoices.*`, `finance.pre-invoices.*`.
  `manage` also allows `sales.pre-invoices.manage` / `.manage.own` (the
  pre-invoice payment page can manage its credits and consume an approved
  credit).
- **Products / bundles / suppliers / inquiries / warehouses / supply orders /
  design projects**: the existing policies also allow the related module
  permissions needed by their screens (e.g. `suppliers.*`,
  `design-projects.*`, `sales.price-inquiries.*`, `price-inquiries.*`,
  `sales.shop.*`, `sales.leads.*`, `crm.leads.cartable.*`, `marketing.leads.*`,
  `operation-decisions.*`, supply roles). Inquiries are supply-role only for
  actions; related read permissions still allow reading inquiries.
- **Supply order detail** (`GET /admin/supply-orders/{order}`): supply roles,
  `operation-decisions.*`, `finance.supply-order-payment-*`, and
  `warehouses.manage` / `warehouses.manage.own` / `warehouses.view` for orders
  with `promised_delivery_date` set and not cancelled (warehouse approval panel;
  `manage.own` and `view` are limited to the order's assigned warehouse).

### Screen-owned actions

- `POST /admin/pre-invoices/{invoice}/status`: `finance.pre-invoices.manage`
  may only perform `finance_approved → supply`; sales/invoice managers keep the
  full transition set.
- `POST /admin/production-batches/{batch}/send-to-delivery`:
  `production.finalized-batches.manage` only.
- `POST /admin/pre-invoices/{invoice}/credits` and the credit mutations:
  `sales.credits.manage` or `sales.pre-invoices.manage` / `.manage.own`.
- `GET /admin/finance/coupon-budgets/summary`: `finance.coupon-budgets.*` or
  `sales.coupons.*`.
- `GET /admin/finance/pre-invoices/{invoice}`: `finance.pre-invoices.*` or
  `finance.payments.*`.

### Form settings lookups

- `GET /admin/product-brands`, `/colors`, `/unit-of-measures`:
  `products.settings.view` or `products.manage` / `.manage.own`.
- `GET /admin/bundle-categories`, `/bundle-tags`, `/bundle-badges`:
  `bundles.settings.view` or `bundles.manage` / `.manage.own`.
- `GET /admin/suppliers/work-areas`, `/categories`: `supply.settings.view`,
  supplier permissions (`suppliers.view|create|edit|delete`), or any supply
  role (`supply.officer`, `supply.printed-officer`, `supply.manager`,
  `supply.printed-manager`).

### Composition fields

- `SupplyOrderResource` and `SupplyOrderRequestResource` expose
  `invoice_frozen` and `cancellation_pending`; `SupplyOrderPaymentOrderResource`
  exposes them under `supply_order`. Use these instead of calling
  `GET /admin/pre-invoices/{id}` for the freeze flag.
- `GET /admin/input-requests/{lead}` includes `lead_detail` (`LeadResource`) and
  `notes` (`LeadNoteResource[]`) in addition to the evaluation brief.
- `GET /admin/happy-calls/manager` returns paginated `HappyCallResource` rows.
- `GET /admin/crm/leads/stats` returns CRM cartable status counts and
  `GET /admin/deliveries/qualification-stats` returns evaluation status counts.

## 9. Errors

| HTTP | When |
|---|---|
| 401 | Missing/invalid admin token |
| 403 | Missing permission |
| 404 | Role/department not found |
| 409 | Deleting `super-admin` or a role assigned to admins |
| 422 | Invalid module, unknown permission, duplicate role name, invalid dashboard widget key/size |

## 10. Local user switcher (development only)

Gated by `config('app.impersonation_enabled')` (`IMPERSONATION_ENABLED` env,
default `false`). When disabled, both endpoints return `404`. Keep it `false`
on every server; it is not tied to `APP_ENV`.

`GET /admin/auth/switchable-users` — no auth required (local only).

```json
{
  "admins": [
    {
      "id": 7,
      "full_name": "تست CRM مدیر",
      "email": "crm-manager@ara.com",
      "roles": ["crm-manager"],
      "is_active": true
    }
  ]
}
```

`POST /admin/auth/switch` — no auth required (local only). Body: `admin_id`
or `email` (one required, must exist). Returns the same shape as
`POST /admin/auth/login` (`message`, `access_token`, `token_type`, `admin`)
and logs an `admin.switched` audit event. The frontend replaces its stored
token with `access_token`; no logout is needed. Switching to an inactive admin
returns `403` (`حساب کاربری غیرفعال است`).

`POST /admin/auth/login` also returns `403` (`حساب کاربری غیرفعال است`) for an
inactive admin (and records a failed-login event).

| HTTP | When |
|---|---|
| 404 | `IMPERSONATION_ENABLED` is false |
| 422 | Missing/unknown `admin_id` or `email` |
