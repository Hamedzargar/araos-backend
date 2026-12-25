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
