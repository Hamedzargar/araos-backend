# Notifications

- Audience: Admin frontend
- Base path: `/admin/notifications`
- Auth: `auth:admin-api`
- Permission: any authenticated admin (own notifications only)

## Endpoints

- `GET /admin/notifications` — list own notifications. Query: `unread`
  (boolean), `seen` (boolean), `page`, `per_page` (default `15`, max `100`).
  Newest first.
- `GET /admin/notifications/unread-count` — `{ "data": { "count": int } }`.
- `POST /admin/notifications/{notification}/seen` — sets `seen_at` (keeps
  `read_at` null).
- `POST /admin/notifications/{notification}/read` — sets `seen_at` and
  `read_at`.
- `POST /admin/notifications/read-all` — marks all unread as read;
  `{ "data": { "updated": int } }`.
- `DELETE /admin/notifications/{notification}` — deletes an own notification.

## Payload

`NotificationResource`:

```json
{
  "id": "uuid",
  "type": "App\\Notifications\\...",
  "data": {
    "title": "...",
    "body": "...",
    "action_url": "/leads/12",
    "severity": "info|warning|critical",
    "context": { ... }
  },
  "read_at": "1405/10/04 13:30",
  "seen_at": "1405/10/04 13:30",
  "created_at": "1405/10/04 13:30"
}
```

- `read_at`, `seen_at`, and `created_at` are absolute Jalali datetimes
  (`Y/m/d H:i`, Tehran time) or `null`. They are not relative text, so the
  frontend can parse them as dates.
- `action_url` is a frontend route to the related page. When the event has no
  related page (login events), it is `/notifications` (the notification listing
  page).
- `context` carries the IDs used to build `action_url` (and, for role-split
  notifications, the IDs the frontend needs to pick the role-specific route —
  see "Action URLs and role-specific routing").

## Notification settings

Per-notification-type delivery settings.

- Base path: `/admin/notification-settings`
- Auth: `auth:admin-api`
- Permissions: `notifications.view` (read), `notifications.manage` (write)
- Catalog: `config/notifications.php`; overrides are stored in
  `notification_settings` (one row per changed type).

Semantics:

- `enabled` — master switch. When `false`, the notification is not stored for
  anyone. **All notification types are off by default** (`enabled: false`); a
  super-admin must enable a type before it is delivered.
- `roles` — `null` means **all users** (no role restriction); an array of
  global role names means only admins holding at least one of those roles.
  `[]` means nobody (no role matches).
- Delivery is gated at dispatch time in `BaseNotification::via()`. Disabled or
  role-mismatched notifications are not stored at all.
- For event-resolved notifications (targeted to a person or a permission-based
  group), `roles` filters the resolved recipients; `null` leaves them
  unrestricted. For broadcast notifications (`product_updated`,
  `supplier_opt_in`, `supplier_opt_out`), `roles` defines the audience: `null`
  means all active admins, an array means only active admins with one of those
  roles.
- Default `roles`: `supplier_opt_in` and `supplier_opt_out` default to
  `["super-admin"]`; every other type defaults to `null` (all users).
- The actor who performed the action is not notified about their own action
  (rule 6), except for the login notifications where the actor is the account
  owner.
- Seeding: `database/seeders/NotificationSettingSeeder.php` (called by
  `DatabaseSeeder`) writes the 108 overrides mirrored from the dev server's
  `notification_settings` table via `updateOrCreate` and flushes the settings
  cache. The remaining catalog keys fall back to the `config/notifications.php`
  defaults (all disabled).

### 1. List notification settings

`GET /admin/notification-settings` (permission `notifications.view`)

```json
{
  "data": {
    "notifications": [
      {
        "key": "lead_evaluated",
        "label": "ارزیابی لید",
        "type": "App\\Notifications\\LeadEvaluatedNotification",
        "enabled": true,
        "roles": null,
        "default_enabled": true,
        "default_roles": null
      }
    ],
    "roles": [
      { "name": "sales-manager", "label": "مدیر فروش" }
    ]
  }
}
```

- `notifications[]` is the full catalog (148 types).
- `type` matches `notification.type` in the notification payload.
- `roles[]` is the global-role list for the audience picker.

### 2. Update a notification setting

`PUT /admin/notification-settings/{key}` (permission `notifications.manage`)

Partial body:

```json
{ "enabled": true, "roles": ["sales-manager"] }
```

All users:

```json
{ "enabled": true, "roles": null }
```

- `enabled` (boolean, optional) and `roles` (array of existing global role
  names or `null`, optional). Omitted fields keep their current value.
- Response: the updated setting (same shape as a list item).
- Unknown key → `404`; unknown role → `422` on `roles.{index}`.

### Errors

| HTTP | When |
|---|---|
| 401 | Missing/invalid admin token |
| 403 | Missing `notifications.view` / `notifications.manage` |
| 404 | Unknown notification key |
| 422 | Invalid `enabled` / `roles` |

## Notification catalog

All active notifications share the payload shape (`title`, `body`,
`action_url`, `severity`, `context`).

### Lead evaluation notification

`App\Notifications\LeadEvaluatedNotification` is sent to the lead's prospector
when a lead is evaluated (flow 13 §5).

- `title`: `لید پذیرفته شد` / `لید رد شد`
- `body`:
  - accepted: `لید توسط {evaluator} در {date} پذیرفته شد و به شما تخصیص یافت.`
  - rejected: `لید توسط {evaluator} در {date} رد شد. دلیل: {reason}. توضیحات: {description}. منتقل شد به {pool}.`
- `action_url`: `/leads/{lead_id}`
- `severity`: `info` (accepted) / `warning` (rejected)
- `context`: `{ lead_id, result: "accepted"|"rejected", evaluator_id, reason, description, pool }`
  (`pool` is the stage label, e.g. `استخر خاموش`; `reason` / `description` are
  `null` for accepted).

### Lead reopened after meeting no-show

`App\Notifications\LeadReopenedNotification` is sent to the lead's latest
prospector when a sales meeting is marked as a no-show (flow 16 §4).

- `title`: `لید برای جلسه جدید بازگشایی شد`
- `body`: `جلسه لید «{customer}» با وضعیت «{status_label}» ثبت شد و لید برای تنظیم جلسه جدید به شما بازگشت.` plus `دلیل: {reason}.` when a reason is given.
- `action_url`: `/leads/{lead_id}`
- `severity`: `warning`
- `context`: `{ lead_id, meeting_id, status: "customer_no_show"|"expert_no_show", reason }`

### New sales meeting

`App\Notifications\SalesMeetingCreatedNotification` is sent to the meeting's
negotiator (`expert_id`) when a new meeting is created with a negotiator
(handoff with a unit negotiator binding, or a newly created scheduled meeting).

- `title`: `جلسه فروش جدید`
- `body`: `جلسه جدید ({route_label}) برای لید «{customer}» در تاریخ {date} ساعت {time} تنظیم شد.` (date/time omitted when both are null, e.g. fast-track).
- `action_url`: `/sales-meetings`
- `severity`: `info`
- `context`: `{ meeting_id, lead_id, route, date, time, expert_id, actor_id }`

### Supply order delivery date changed

`App\Notifications\SupplyOrderDeliveryDateChangedNotification` is sent to the
order's negotiator (the invoice lead's admin, falling back to the invoice
creator) and every active super-negotiator (`sales.leads.super-negotiator`)
when an operation decision changes the order's delivery date (flow 26 §2).

- `title`: `تغییر تاریخ تحویل سفارش`
- `body`: `تاریخ تحویل سفارش {pre_invoice_code} به {date} تغییر یافت.`
  (`سفارش #{id}` when the order has no invoice code).
- `action_url`: `/pre-invoices/{invoice_id}` (or `/pre-invoices` when the order has no invoice)
- `severity`: `warning`
- `context`: `{ supply_order_id, invoice_id, new_delivery_date, actor_id }`

### Product updated

`App\Notifications\ProductUpdatedNotification` is sent to every active admin
(except the actor) when a product is updated.

- `title`: `کالا به‌روزرسانی شد`
- `body`: `کالای «{name}» به‌روزرسانی شد.` or `یک کالا به‌روزرسانی شد.`
- `action_url`: `/products/{product_id}` or `/products`
- `severity`: `info`
- `context`: `{ product_id, actor_id }`

### Supplier created

`App\Notifications\SupplierCreatedNotification` is sent to the supplier's
assigned admin when a supplier is created (the actor is skipped).

- `title`: `تأمین‌کننده جدید ثبت شد`
- `body`: `تأمین‌کننده «{name}» ثبت شد و در انتظار بررسی است.`
- `action_url`: `/suppliers/{supplier_id}`
- `severity`: `info`
- `context`: `{ supplier_id, actor_id }`

### Supplier inquiry preference (opt-in / opt-out)

`App\Notifications\SupplierOptInNotification` and
`App\Notifications\SupplierOptOutNotification` are sent to active admins
(default audience: `super-admin` role) except the actor when a product+supplier
inquiry preference is toggled.

- opt-in `title`: `فعال‌شدن قیمت‌گذاری خرید تأمین‌کننده`
- opt-in `body`: `قیمت‌گذاری خرید خودکار برای «{product}» دوباره فعال شد. محصولات آماده برای فعال‌سازی مجدد:`
- opt-in `severity`: `info`
- opt-in `context`: `{ product_id, supplier_id, candidate_bundles: [{ id, name }] }`
- opt-out `title`: `غیرفعال‌شدن قیمت‌گذاری خرید تأمین‌کننده`
- opt-out `body`: `قیمت‌گذاری خرید خودکار برای «{product}» توسط تأمین‌کننده غیرفعال شد.`
- opt-out `severity`: `warning`
- opt-out `context`: `{ product_id, supplier_id }`
- `action_url` (both): `/products/{product_id}`

### Production halted

`App\Notifications\ProductionHaltedNotification` is sent to production managers
(`production.operations.manage` or `production.batches.manage`) and the
referred admin when production is halted (the actor is skipped).

- `title`: `توقف تولید`
- `body`: `تولید متوقف شد: {reason}`
- `action_url`: `/production/monitoring`
- `severity`: `critical`
- `context`: `{ production_stop_id, reason, notes, affected_batches, stopped_by }`

### Permission changed

`App\Notifications\PermissionChangedNotification` is sent to the admin whose
custom permissions changed (self-change is skipped).

- `title`: `دسترسی‌های شما تغییر کرد`
- `body`: `دسترسی‌های سفارشی حساب شما به‌روزرسانی شد.`
- `action_url`: `/notifications`
- `severity`: `info`
- `context`: `{ admin_id, before, after, actor_id }`

### Role assigned

`App\Notifications\RoleAssignedNotification` is sent to the admin whose role
was assigned (self-assignment is skipped).

- `title`: `نقش جدید به شما اختصاص یافت`
- `body`: `نقش «{role}» به شما اختصاص یافت.` or `نقش جدیدی به شما اختصاص یافت.`
- `action_url`: `/notifications`
- `severity`: `info`
- `context`: `{ admin_id, role, department_id, actor_id }`

### Successful login

`App\Notifications\UserLoggedInNotification` is sent to the account owner on a
successful login (admin or web user).

- `title`: `ورود موفق به حساب`
- `body`: `ورود جدیدی به حساب شما انجام شد.`
- `action_url`: `/notifications`
- `severity`: `info`
- `context`: `{ account_id, ip, user_agent }`

### Failed login

`App\Notifications\UserLoginFailedNotification` is sent to the account owner on
a failed login attempt.

- `title`: `تلاش ناموفق برای ورود`
- `body`: `تلاش ناموفقی برای ورود به حساب شما انجام شد.`
- `action_url`: `/notifications`
- `severity`: `warning`
- `context`: `{ account_id, ip, user_agent }`

## Catalog-driven notifications

Notifications added from the notification catalog use
`App\Notifications\DomainNotification` with a stable catalog key. The key is
stored in `data.context.key` (and is the `key` in
`/admin/notification-settings`). Payloads are built by
`App\Support\NotificationCatalog`; the full list (title, body, action_url,
severity, context) is in `docs/notifications-catalog.csv`.

`docs/notifications-catalog.csv` columns:

- `action_url` — the default frontend route emitted by the backend
  (`{placeholder}` names are `context` keys).
- `route_ids` — the `context` keys relevant to the route: placeholders used in
  `action_url`/`role_routes`, plus IDs useful for selecting or filtering the
  target screen.
- `role_routes` — `role:url` pairs for role-split notifications (empty when the
  default `action_url` is correct for every recipient).

The following keys are catalogued and dispatched:

- Auth & account: `password_changed`, `account_deactivated`
- Admin / RBAC: `role_removed`, `admin_created`, `department_assigned`
- Catalog: `product_created`, `product_archived`, `product_deleted`,
  `product_price_changed`, `product_detached_from_supplier`, `bundle_changed`
- Suppliers: `supplier_approved`, `supplier_rejected`, `supplier_assigned`,
  `supplier_profile_completed`, `supplier_import_finished`,
  `supplier_capacity_reached`
- Inquiries: `inquiry_created`, `inquiry_suppliers_assigned`,
  `supplier_quote_saved`, `inquiry_pricing_finalized`, `inquiry_approved`,
  `inquiry_rejected`, `inquiry_cancelled`, `inquiry_moved_to_review`
- Price inquiries: `price_inquiry_created`, `price_inquiry_supplier_changed`,
  `price_inquiry_quote_saved`, `price_inquiry_answered`
- CRM leads: `lead_created`, `lead_assigned`, `lead_taken_by_head`,
  `lead_reassigned`, `lead_returned_to_pool`, `lead_revived`, `lead_rejected`,
  `lead_stage_advanced`, `lead_handed_off_to_sales`,
  `lead_sent_to_cold_pool`,
  `lead_claimed_by_negotiator`, `lead_finalized`, `lead_invoiced`,
  `lead_sla_breached`, `lead_awaiting_evaluation`, `lead_evaluated`,
  `lead_sent_to_team_lead`, `lead_sent_to_random_pool`, `lead_referred_to_crm`,
  `happy_call_assigned`, `happy_call_unassigned`, `customer_changed`,
  `lead_discrepancy_registered`, `lead_discrepancy_reviewed`
- Sales meetings: `sales_meeting_assigned`, `sales_meeting_status_changed`,
  `sales_meeting_completed`, `showroom_slot_changed`
- Pre-invoice / invoice / payments / finance: `pre_invoice_created`,
  `signed_sla_uploaded`, `payment_added`, `payment_approved`,
  `payment_rejected`, `payment_overdue`, `payment_bounced`,
  `payment_due_date_extended`, `invoice_finance_approved`,
  `invoice_finance_rejected`, `pre_invoice_converted`,
  `invoice_status_changed`, `invoice_cancelled`, `cancellation_requested`,
  `cancellation_approved`, `cancellation_rejected`, `wallet_refunded`
- Credits: `credit_requested`, `credit_customer_confirmed`,
  `credit_document_uploaded`, `credit_approved`, `credit_rejected`,
  `credit_consumed`, `credit_cancelled`
- Coupons: `coupon_changed`, `coupon_budget_closed`, `coupon_used`,
  `coupon_returned`
- Supply orders: `supply_order_created`, `supply_order_accepted`,
  `supply_order_stage_changed`, `supply_order_design_reviewed`,
  `supply_order_finance_requirement_set`,
  `supply_order_payment_request_created`,
  `supply_order_payment_request_receipt_uploaded`,
  `supply_order_payment_order_created`,
  `supply_order_payment_order_reviewed`, `supply_order_payment_order_paid`,
  `supply_order_payment_recorded`, `supply_order_warehouse_approved`,
  `supply_order_delayed`, `supply_order_cancelled`,
  `supply_order_awaiting_warehouse_approval`,
  `supply_order_final_settlement_completed`
- Production: `production_scheduled`, `production_batch_line_assigned`,
  `production_batch_started`, `production_batch_completed`,
  `production_batch_sent_to_delivery`, `production_batch_split`,
  `production_resumed`, `production_scrap_reported`,
  `production_scrap_resolved`, `production_qc_failed`,
  `production_batch_delayed`
- Operation decisions / delays: `operation_decision_pending`,
  `operation_decision_recorded`, `delay_cleared`
- Delivery: `order_ready_for_delivery`, `order_delivered`
- Warehouse: `stock_adjusted`, `incoming_supply_order_awaiting_approval`,
  `warehouse_approval_recorded`, `stock_reservation_changed`
- Supplier accounting: `supplier_credit_created`, `supplier_credit_applied`,
  `overpayment_shortfall_credit`
- Design projects: `design_project_created`, `design_project_assigned`,
  `design_snapshot_created`, `design_reviewed`
- Data entry requests: `data_entry_request_created`,
  `data_entry_request_assigned`, `data_entry_request_finished`
- Settings: `settings_changed`, `settings_reset`

Catalogued but not yet dispatched (no trigger in code yet):
`login_new_device`, `sales_meeting_reminder`, `delivery_scheduled`.

Notes on CRM lead / happy-call notifications:

- `lead_sent_to_cold_pool` body is «لید «{customer}» به استخر سرد منتقل شد.»
  (no longer mentions Funnel 3). Receivers depend on the source:
  `sales.leads.super-negotiator` for `cold_pool_source = sales`,
  `crm.leads.pools.manage` for `cold_pool_source = crm`.
- `lead_sla_breached` is also sent on sales SLA expiry: to
  `sales.leads.super-negotiator` and the previous negotiator when an expired
  `negotiator` assignment moves the lead to the sales cold pool, and (once) to
  the same receivers when the expiry is blocked by an active pre-invoice that
  cannot be auto-cancelled. `assign-sales-specialist` notifies the newly assigned
  negotiator with `lead_assigned`.
- `lead_sent_to_team_lead` (evaluation `action = team_lead`) no longer mentions
  the team-lead cartable: title «لید «{customer}» در انتظار تخصیص کارشناس است»,
  body «لید «{customer}» توسط ارزیاب در انتظار تخصیص کارشناس است و تخصیص آن به
  شما ({teamLeadName}) سپرده شد.» The lead evaluation note uses the matching
  text «لید توسط {evaluator} در {date} در انتظار تخصیص کارشناس است (مسئول تخصیص:
  {teamLeadName}).» (key unchanged).
- `happy_call_assigned` / `happy_call_unassigned` are sent when the happy call
  becomes available (`available_at <= now()`): immediately when
  `crm.happy_call_delay_days` is `0`, otherwise by the scheduled
  `happy-calls:activate-due` command (every minute), which also sets
  `notified_at`.
- `lead_reopened` (no-show) goes to the last active marketing/CRM owner of the
  lead (prospector/team_lead or crm_specialist), not only the latest prospector.
- `lead_discrepancy_registered` is sent once when a lead first gets an
  unresolved discrepancy to active `marketing-team-lead` admins (actor
  excluded); `lead_discrepancy_reviewed` is sent after the discrepancy is
  accepted/rejected to the lead's sales expert (active negotiator assignment,
  fallback `lead.admin`) and active `sales.leads.super-negotiator` admins
  (reviewer excluded). Both follow their notification settings; seeded roles
  are `marketing-team-lead` and `sales-specialist`/`sales-manager` respectively.

## Action URLs and role-specific routing

Every notification payload carries `data.action_url` (a frontend route) and
`data.context`. `docs/notifications-catalog.csv` documents, per notification
key:

- `action_url` — the default frontend route emitted by the backend.
- `route_ids` — the `context` keys relevant to the route: placeholders used in
  `action_url`/`role_routes`, plus IDs useful for selecting or filtering the
  target screen.
- `role_routes` — `role:url` pairs for role-split notifications; empty when the
  default `action_url` is correct for every recipient.

The backend builds one payload per notification and sends it to all recipients,
so `action_url` is the default route. For role-split notifications the frontend
picks the route for the current admin's role using `role_routes` and the IDs in
`context` (the placeholders in `role_routes` are `context` keys).

### Role-split domains

| Domain | Keys | Default `action_url` | Role route | Context IDs |
|---|---|---|---|---|
| Leads | `lead_stage_advanced`, `lead_handed_off_to_sales`, `lead_claimed_by_negotiator`, `lead_finalized`, `lead_invoiced`, `second_lead_created`, `showroom_slot_changed`, `lead_discrepancy_reviewed` | `/leads/{lead_id}` | sales → `/sales/leads/{lead_id}` | `lead_id` |
| Price inquiries | `price_inquiry_created`, `price_inquiry_supplier_changed`, `price_inquiry_quote_saved`, `price_inquiry_answered` | `/price-inquiries/{price_inquiry_id}` | sale → `/sales/products/{product_id}` | `price_inquiry_id`, `product_id` |
| Pre-invoices | `signed_sla_uploaded`, `payment_added`, `payment_overdue`, `payment_bounced`, `invoice_finance_approved`, `pre_invoice_converted`, `invoice_status_changed`, `invoice_cancelled`, `cancellation_requested` | `/pre-invoices/{invoice_id}` | finance → `/finance/pre-invoices/{invoice_id}` | `invoice_id` |
| Wallet refund | `wallet_refunded` | `/customers/{customer_id}` | finance → `/finance/pre-invoices/{invoice_id}` | `customer_id`, `invoice_id` |
| Credits | `credit_requested`, `credit_customer_confirmed`, `credit_document_uploaded`, `credit_approved`, `credit_rejected`, `credit_consumed`, `credit_cancelled` | `/credits/{credit_id}` | finance → `/finance/credits/{credit_id}`; sale → `/pre-invoices/{invoice_id}` | `credit_id`, `invoice_id` |
| Coupons | `coupon_budget_closed` | `/finance/coupon-budgets` | sales → `/sales/coupons` | `coupon_budget_id` |
| Supply orders (finance requirement) | `supply_order_finance_requirement_set` | `/supply-orders/{supply_order_id}` | finance → `/finance/supply-order-payment-requests` | `supply_order_id` |
| Supply orders (payment requests) | `supply_order_payment_request_created`, `supply_order_payment_request_receipt_uploaded` | `/supply-orders/{supply_order_id}` | finance → `/finance/supply-order-payment-requests/{request_id}` | `supply_order_id`, `request_id` |
| Supply orders (payment orders) | `supply_order_payment_order_created`, `supply_order_payment_order_reviewed`, `supply_order_payment_order_paid` | `/supply-orders/{supply_order_id}` | finance → `/finance/supply-order-payment-orders/{payment_order_id}` | `supply_order_id`, `payment_order_id` |
| Supply orders (finance list) | `supply_order_payment_recorded`, `supply_order_final_settlement_completed`, `supply_order_cancelled`, `overpayment_shortfall_credit` | `/supply-orders/{supply_order_id}` | finance → `/finance/supply-order-payment-orders` | `supply_order_id` (+ `payment_id` / `supplier_credit_id`) |
| Supply orders (design) | `supply_order_design_reviewed` | `/supply-orders/{supply_order_id}` | design → `/design-projects/{design_project_id}` (fallback `/design-projects`) | `supply_order_id`, `design_project_id`, `invoice_id` |
| Supply orders (sales / operations) | `supply_order_delayed`, `supply_order_warehouse_approved` | `/supply-orders/{supply_order_id}` | sales → `/pre-invoices/{invoice_id}`; operations → `/operation-decisions` (only `supply_order_delayed`) | `supply_order_id`, `invoice_id` |
| Supply orders (warehouse approval) | `supply_order_awaiting_warehouse_approval` | `/supply-orders/{supply_order_id}` | warehouse → `/supply-orders/{supply_order_id}/warehouse-approval` | `supply_order_id`, `warehouse_id` |
| Supply orders (incoming) | `incoming_supply_order_awaiting_approval` | `/supply-orders/{supply_order_id}` | warehouse → `/warehouses/incoming` | `supply_order_id`, `warehouse_id` |
| Supply orders (warehouse recorded) | `warehouse_approval_recorded` | `/supply-orders/{supply_order_id}` | operations → `/operation-decisions` | `supply_order_id` |
| Warehouse stock | `stock_adjusted` | `/warehouses/operations` | — | `warehouse_id`, `product_id` |
| Stock reservations | `stock_reservation_changed` | `/pre-invoices/{invoice_id}` | warehouse → `/warehouses/operations` | `reservation_id`, `invoice_id`, `warehouse_id` |
| Production batches | `production_batch_line_assigned`, `production_batch_started`, `production_batch_completed`, `production_batch_sent_to_delivery`, `production_batch_split`, `production_scrap_reported`, `production_scrap_resolved`, `production_qc_failed`, `production_batch_delayed` | `/production-batches` | delivery → `/deliveries/{invoice_id}` (only `production_batch_completed`, `production_batch_sent_to_delivery`) | `batch_id` (+ `invoice_id` for delivery) |

Notes:

- The default `action_url` is always valid for the primary role of the domain
  (prospector/CRM for leads, supply for price inquiries and supply orders,
  sales for pre-invoices, credits and coupons, production for batches).
- Role routes mirror the admin API paths without the `/admin` prefix; the
  frontend route table is the final authority.
- `design_snapshot_created` links to `/design-projects/{design_project_id}`
  (the `DesignProject.id`, resolved from the snapshot's invoice item), falling
  back to `/design-projects` when no project exists. `context.design_project_id`
  is the project id (or `null`).
- `supply_order_design_reviewed` resolves `design_project_id` from the order's
  design snapshot; when it is `null`, design recipients fall back to
  `/design-projects`.
- Production batch notifications default to the batches list
  (`/production-batches`), which is safe for admins with
  `production.batches.view` / `.manage`. The batch line screen
  (`/production-batches/{batch_id}`) requires `production.operations.manage`;
  the frontend may deep-link to it using `context.batch_id` only when the admin
  has that permission.
- Notifications without a detail screen use the list/home route:
  `data_entry_request_*` → `/products/data-entry`; `coupon_changed`,
  `coupon_used`, `coupon_returned` → `/sales/coupons`; `settings_changed`,
  `settings_reset` → `/settings`; account/security notifications
  (`password_changed`, `account_deactivated`, `role_removed`, `admin_created`,
  `department_assigned`, `RoleAssignedNotification`,
  `PermissionChangedNotification`) → `/notifications`.
- `SupplyOrderDeliveryDateChangedNotification` is sent to sales recipients and
  links to `/pre-invoices/{invoice_id}` (fallback `/pre-invoices`).
- When the related record is missing, these notifications fall back to the list
  route: `ProductUpdatedNotification` → `/products`; `payment_*` and
  `cancellation_*` → `/pre-invoices`; `stock_reservation_changed` →
  `/pre-invoices`.

## Removed notifications

`ProductionStoppedNotification` and `PriceExpiredNotification` were defined but
never dispatched; they were removed. `ProductionHaltedNotification` covers
production stops.
