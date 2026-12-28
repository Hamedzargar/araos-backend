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

- `notifications[]` is the full catalog (141 types).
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
  (`pool` is the stage label, e.g. `استخر مرگ`; `reason` / `description` are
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
- `action_url`: `/supply-orders/{supply_order_id}`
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
- `action_url`: `/account`
- `severity`: `info`
- `context`: `{ admin_id, before, after, actor_id }`

### Role assigned

`App\Notifications\RoleAssignedNotification` is sent to the admin whose role
was assigned (self-assignment is skipped).

- `title`: `نقش جدید به شما اختصاص یافت`
- `body`: `نقش «{role}» به شما اختصاص یافت.` or `نقش جدیدی به شما اختصاص یافت.`
- `action_url`: `/account`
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
  `lead_claimed_by_negotiator`, `lead_finalized`, `lead_invoiced`,
  `lead_sla_breached`, `lead_awaiting_evaluation`, `lead_evaluated`,
  `lead_sent_to_team_lead`, `lead_sent_to_random_pool`, `lead_referred_to_crm`,
  `happy_call_assigned`, `happy_call_unassigned`, `customer_changed`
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

## Removed notifications

`ProductionStoppedNotification` and `PriceExpiredNotification` were defined but
never dispatched; they were removed. `ProductionHaltedNotification` covers
production stops.
