# 29 — App settings

- Flow ID: `settings.app-settings`
- Status: canonical
- Audience: Admin frontend (super-admin / settings managers)
- Base path: `/admin/settings`
- Auth: `auth:admin-api`
- Permissions: `settings.view` (read), `settings.manage` (write/reset)

## Purpose

Editable application settings stored in the database and overlaid onto
`config()` at boot. Existing `config('pricing.dollar_to_rial')`,
`config('production.shifts')`, etc. read the database value, so the whole app
uses the settings without changing call sites.

## Rules

- Settings are grouped. Each group is a form in the admin.
- Every setting has a `type` (`int`, `float`, `bool`, `string`, `array`, `json`),
  a `label`, a `default`, and validation rules.
- Group updates are **partial**: send only the keys you want to change.
- `POST /admin/settings/{group}/reset` restores the catalog defaults.
- Every change is audited (`audit_logs`).
- Secrets (mail passwords, API keys, DB credentials) are **not** editable.
- `approvals`, `permissions`, and infrastructure configs stay in code.

## Editable groups

| Group | Label | Contents |
|---|---|---|
| `pricing` | قیمت‌گذاری | dollar rate, tax/VIP rates, sale methods (key/label/rate), conversion threshold, validity hours, min margin |
| `production` | تولید | auto/critical rates, horizon, buffer days, warehouse buffer, shifts |
| `crm` | CRM | reservation days, happy-call delay days (`happy_call_delay_days`, default `7`), SLA hours, loyalty tiers |
| `showroom` | شوروم | slot minutes, horizon days |
| `supply_order` | سفارش تامین | mismatch types |
| `marketing` | بازاریابی | dropdown scoring/other flags (`dropdowns`), lead level thresholds (`lead_levels`) |
| `bank_accounts` | حساب‌های بانکی شرکت | company bank accounts list |

Notification delivery settings (per-type on/off and audience) are **not** an
app-settings group; they live under `/admin/notification-settings`
(`notifications.view` / `notifications.manage`). See `docs/notifications.md`.

## 1. List groups

`GET /admin/settings`

```json
{
  "data": {
    "groups": [
      {
        "key": "pricing",
        "label": "قیمت‌گذاری",
        "settings": [
          {
            "key": "dollar_to_rial",
            "label": "نرخ دلار به ریال",
            "type": "int",
            "value": 2800000,
            "default": 2800000
          },
          {
            "key": "sale_method_rates",
            "label": "نرخ روش‌های فروش",
            "type": "array",
            "value": [
              { "key": "online", "label": "اینترنتی", "rate": 0.04 },
              { "key": "broker", "label": "واسطه", "rate": 0.08 },
              { "key": "internal", "label": "داخلی", "rate": 0.10 }
            ],
            "default": [
              { "key": "online", "label": "اینترنتی", "rate": 0.04 },
              { "key": "broker", "label": "واسطه", "rate": 0.08 },
              { "key": "internal", "label": "داخلی", "rate": 0.10 }
            ]
          }
        ]
      }
    ]
  }
}
```

## 2. Show a group

`GET /admin/settings/{group}` → `{ "data": { "key", "label", "settings": [...] } }`.

Unknown group → `404`.

## 3. Update a group (partial)

`PUT /admin/settings/{group}`

```json
{
  "settings": {
    "dollar_to_rial": 2900000
  }
}
```

- Only the sent keys are validated and applied.
- Unknown keys are ignored by validation (they are not in the catalog).
- Invalid type/range → `422` on `settings.{key}`.
- Response: the refreshed group payload.
- Saving a `showroom` setting (group update, single key, or reset) immediately
  regenerates showroom slots (`ShowroomScheduleGenerator`) so the new slot
  minutes/horizon are reflected in slot availability.

## 4. Update a single setting

`PUT /admin/settings/{group}/{key}`

```json
{ "value": 45 }
```

- Response: `{ "data": { "key", "label", "type", "value", "default" } }`.
- Unknown group/key → `404`.
- Saving a `showroom` key regenerates showroom slots immediately (same as group
  update).

## 5. Reset a group

`POST /admin/settings/{group}/reset`

- Restores every setting in the group to its catalog default.
- Response: the refreshed group payload.
- Resetting `showroom` regenerates showroom slots immediately.
- The frontend must show a **double confirmation** before calling this.

## 6. Array settings

Array settings are sent as a whole value:

```json
{
  "settings": {
    "shifts": {
      "1": { "label": "شیفت ۱", "start": "08:00", "end": "16:00", "minutes": 480 },
      "2": { "label": "شیفت ۲", "start": "16:00", "end": "00:00", "minutes": 480 },
      "3": { "label": "شیفت ۳", "start": "00:00", "end": "08:00", "minutes": 480 }
    }
  }
}
```

`bank_accounts.accounts` is an array of rows:

```json
{
  "settings": {
    "accounts": [
      { "id": "mellat-ara", "bank": "بانک ملت", "title": "حساب شرکت آراهنر", "number": "0000000000" }
    ]
  }
}
```

`sale_method_rates` is an array of sale-method rows. Each row has a unique
`key` (letters/numbers/dashes/underscores), a Persian `label`, and a `rate`
fraction (`0`–`1`). Add, remove, rename, or edit rows by sending the whole
array; at least one row is required:

```json
{
  "settings": {
    "sale_method_rates": [
      { "key": "online", "label": "اینترنتی", "rate": 0.04 },
      { "key": "broker", "label": "واسطه", "rate": 0.08 },
      { "key": "internal", "label": "داخلی", "rate": 0.10 },
      { "key": "partner", "label": "همکار", "rate": 0.12 }
    ]
  }
}
```

`marketing.dropdowns` maps each lead dropdown type to its scoring/other flags;
`marketing.lead_levels` holds the lead level thresholds. See
[`30-lead-options.md`](30-lead-options.md) §6 for the full shape and defaults.

## 7. Errors

| HTTP | When |
|---|---|
| 401 | Missing/invalid admin token |
| 403 | Missing `settings.view` / `settings.manage` |
| 404 | Unknown group or setting key |
| 422 | Invalid value/type/range |

## 8. Frontend notes

- Render each group as a form using `type`:
  - `int` / `float` → number input
  - `bool` → switch
  - `string` → text input
  - `array` → JSON editor or structured repeater (shifts, bank accounts, loyalty tiers, sale methods)
- Show `default` next to each field.
- **Double confirm** before saving `pricing` and before any reset.
- After a successful save, the backend already applies the new values to the
  current request; the next request boots with the new config.
- The `settings` module is already in the role editor; grant `settings.view` /
  `settings.manage` to the relevant role.
