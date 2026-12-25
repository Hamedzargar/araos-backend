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

## Lead evaluation notification

`App\Notifications\LeadEvaluatedNotification` is sent to the lead's prospector
when a lead is evaluated (flow 13 §5 and second-lead evaluation).

- `title`: `لید پذیرفته شد` / `لید رد شد`
- `body`:
  - accepted: `لید توسط {evaluator} در {date} پذیرفته شد و به شما تخصیص یافت.`
  - rejected: `لید توسط {evaluator} در {date} رد شد. دلیل: {reason}. توضیحات: {description}. منتقل شد به {pool}.`
- `action_url`: `/leads/{lead_id}`
- `severity`: `info` (accepted) / `warning` (rejected)
- `context`: `{ lead_id, result: "accepted"|"rejected", evaluator_id, reason, description, pool }`
  (`pool` is the stage label, e.g. `استخر مرگ`; `reason` / `description` are
  `null` for accepted).

## Lead reopened after meeting no-show

`App\Notifications\LeadReopenedNotification` is sent to the lead's latest
prospector when a sales meeting is marked as a no-show (flow 16 §4).

- `title`: `لید برای جلسه جدید بازگشایی شد`
- `body`: `جلسه لید «{customer}» با وضعیت «{status_label}» ثبت شد و لید برای تنظیم جلسه جدید به شما بازگشت.` plus `دلیل: {reason}.` when a reason is given.
- `action_url`: `/leads/{lead_id}`
- `severity`: `warning`
- `context`: `{ lead_id, meeting_id, status: "customer_no_show"|"expert_no_show", reason, notes }`

## New sales meeting

`App\Notifications\SalesMeetingCreatedNotification` is sent to the meeting's
negotiator (`expert_id`) when a new meeting is created with a negotiator
(handoff with a unit negotiator binding, or a newly created scheduled meeting).

- `title`: `جلسه فروش جدید`
- `body`: `جلسه جدید ({route_label}) برای لید «{customer}» در تاریخ {date} ساعت {time} تنظیم شد.` (date/time omitted when both are null, e.g. fast-track).
- `action_url`: `/sales-meetings`
- `severity`: `info`
- `context`: `{ meeting_id, lead_id, route, date, time, expert_id, actor_id }`

## Supply order delivery date changed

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
