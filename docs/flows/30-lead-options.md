# 30 — Lead options (marketing dropdowns & scoring)

- Flow ID: `marketing.lead-options`
- Status: canonical
- Audience: Admin frontend (Marketing settings)
- Base path: `/admin/lead-options`
- Auth: `auth:admin-api`
- Permissions: `marketing.settings.view` (read), `marketing.settings.manage` (write)
- Reads (`GET /admin/lead-options`, `GET /admin/lead-options/types`) require
  `marketing.settings.view`; writes require `marketing.settings.manage`.

## Purpose

Admin-managed option lists for the lead/marketing dropdowns that used to be
hard-coded enums. Each option has a stable `key`, an editable `label`, an
active flag, a sort order, and an optional `score`. Per-dropdown scoring and
"other" flags plus lead level thresholds live in the `marketing` settings group
(flow 29).

## Dropdown types

Stored in `lead_options`:

| `type` | Used by | Default scored |
|---|---|---|
| `industry` | `customers.industry`, `customers.other_industry` | yes (coef 2) |
| `organizational_unit` | `customer_user.organizational_unit` | yes (coef 1) |
| `organizational_position` | `customer_user.organizational_position` | yes (coef 2) |
| `order_size` | `leads.order_size` | yes (coef 3) |
| `purchase_intent` | `leads.purchase_intent` | yes (coef 2) |
| `lead_type` | `leads.lead_type` | no |
| `interaction_type` | `leads.interaction_type` | no |
| `connection_type` | `leads.connection_type`, `sales_meetings.route` | no |

`phone_type` is **not** configurable (fixed `phone` / `fixed` values).

Table-backed dropdowns (own CRUD, also have a `score` column):

| `type` | Table | Used by |
|---|---|---|
| `input_source` | `input_sources` | `leads.input_source_id` |
| `lead_category` | `lead_categories` | `leads.request_category_id` |

`rejection_reasons` and `cities` are not part of this flow.

## Rules

- `key` is the value stored in the lead/customer columns. It is immutable after
  creation. When omitted on create it is generated from the label
  (`Str::slug($label, '_')`, with a numeric suffix on collision).
- Existing enum values are seeded as keys, so existing data stays valid.
- `label` is editable and is what the API returns in `*_label` fields.
- `score` is nullable, integer `0..10`. Only used when the dropdown type is
  marked `scored` in `marketing.dropdowns`.
- Deleting an option used by any lead/customer/meeting/phone returns `409`.
  Prefer `is_active = false` to hide an option.
- Validation of lead/customer fields accepts any active option of the matching
  type (not only the seeded enum values).
- When `allows_other = true` for a type, the key `other` is **always valid**
  without an option row. The frontend adds the «سایر» choice automatically; the
  key `other` is reserved and cannot be created as an option (`422`).

## 1. List options

`GET /admin/lead-options?type=&is_active=&search=`

- `type` optional, one of the types above.
- `is_active` optional boolean.
- `search` optional, matches `label` or `key`.
- Ordered by `type`, `sort_order`, `id`.

```json
{
  "data": [
    {
      "id": 1,
      "type": "industry",
      "key": "banking_insurance_financial",
      "label": "بانک - بیمه - موسسات مالی",
      "is_active": true,
      "sort_order": 1,
      "score": 10
    }
  ]
}
```

## 2. List types

`GET /admin/lead-options/types`

Returns every dropdown type with its scoring/other configuration and option
count.

```json
{
  "data": {
    "types": [
      {
        "type": "industry",
        "scored": true,
        "coefficient": 2,
        "allows_other": false,
        "other_score": 0,
        "options_count": 6
      }
    ]
  }
}
```

## 3. Create an option

`POST /admin/lead-options`

```json
{
  "type": "order_size",
  "label": "خیلی بزرگ",
  "key": "xlarge",
  "score": 9,
  "sort_order": 4,
  "is_active": true
}
```

- `type` required, one of the types above.
- `label` required, string, max 255.
- `key` optional, `^[a-z0-9_]+$`, unique per type; auto-generated when omitted.
- `score` optional, integer `0..10`.
- Response `201`: `{ "data": { "lead_option": { ... } } }`.

## 4. Update an option

`PUT /admin/lead-options/{leadOption}`

```json
{ "label": "بسیار بزرگ", "score": 10, "is_active": false, "sort_order": 4 }
```

- `type` and `key` are immutable (ignored if sent).
- Response `200`: `{ "data": { "lead_option": { ... } } }`.

## 5. Delete an option

`DELETE /admin/lead-options/{leadOption}`

- Success: `204 No Content`.
- Used option: `409`:

```json
{
  "error": {
    "code": "resource_in_use",
    "message": "Lead option is in use.",
    "details": { "usage": { "leads": 3, "customers": 1 } }
  }
}
```

## 6. Scoring settings

`PUT /admin/settings/marketing` (flow 29)

```json
{
  "settings": {
    "dropdowns": {
      "industry": { "scored": true, "coefficient": 2, "allows_other": false, "other_score": 0 },
      "lead_type": { "scored": false, "coefficient": 0, "allows_other": false, "other_score": null }
    },
    "lead_levels": { "diamond": 90, "golden": 75, "silver": 60 }
  }
}
```

- `dropdowns.{type}`: `scored` (bool), `coefficient` (int `0..10`),
  `allows_other` (bool), `other_score` (nullable int `0..10`). Partial updates
  are merged with defaults.
- `other_score` is **required** when both `scored = true` and
  `allows_other = true`; sending `null`/omitting it in that case returns `422`
  on `settings.dropdowns.{type}.other_score` (or `value.{type}.other_score` for
  the single-key endpoint).
- `lead_levels`: minimum score for `diamond`, `golden`, `silver`; below
  `silver` is `stone`.

Score formula (unchanged shape):

```text
lead.score = Σ (coefficient × option.score) over scored dropdown types
```

Defaults preserve the previous weights: industry 2, organizational_unit 1,
organizational_position 2, order_size 3, purchase_intent 2; max score 100.
`input_source` and `lead_category` use the `score` column of their own tables;
to score them, set `scored = true` and a `coefficient` in `marketing.dropdowns`
and set `score` on the source/category rows.

- **Stone gate at Funnel 2-1 → 2-2:** the 2-1 fields are saved and the score
  recalculated first; if the resulting level is `stone`, the advance is blocked
  with `422` and the lead stays in `funnel_2_1` (see flow 13).

### "Other" score

When a scored dropdown resolves to "other" — the selected option key is `other`
or the lead/customer has a non-empty `other_values.{type}` — the score is:

1. `dropdowns.{type}.other_score` when set;
2. otherwise `0`.

`other` is a synthetic choice when `allows_other = true`; no option row is
required and the key `other` is reserved (the industry `other` row is no longer
seeded and industry never allows `other`). `other_score` is required when the
type is scored and allows other.

## 6.1 Changing options after leads are scored

- `lead.score` is a **stored snapshot** written by `RecalculateLeadAction` on
  lead create/update/advance. Changing an option `score`, a dropdown
  `coefficient`/`scored` flag, or an input-source/category `score` does **not**
  retroactively change existing leads; it applies on the next recalculation of
  each lead.
- `lead.level` is derived at read time from the stored score and the current
  `lead_levels` thresholds, so changing thresholds changes the displayed level
  immediately.
- Changing an option `label` only changes display text; `key` is immutable.
- Deleting an option that is used by any lead/customer/meeting is blocked
  (`409`). Deactivating it (`is_active = false`) hides it from new selections
  while existing rows keep their key and label/score lookup still works.
- There is no automatic bulk recalculation on option/settings change.

## 7. "Other" values

- `allows_other` is per dropdown type and defaults to `false` for every type.
  `industry` never allows `other` (the setting is forced to `false` even if a
  stored marketing setting has `allows_other = true`).
- When allowed, the frontend appends an «سایر» choice (value `other`) to the
  dropdown automatically and shows a free-text input when it is selected.
- The lead/customer payload may include:

```json
{ "other_values": { "order_size": "سفارشی" } }
```

- Stored as `other_values` (jsonb) on `leads` and `customers`, returned by
  `LeadResource` and `CustomerResource`.
- Sending `other_values` for a type with `allows_other = false` returns `422`.
- Existing `customers.other_industry` and `leads.other_channel_name` remain.
- Scoring: see "Other score" in §6 (`other_score`).

## Schema / migration

`2026_12_24_000001_add_lead_options_and_scoring`:

- `lead_options` (`type`, `key`, `label`, `is_active`, `sort_order`, `score`,
  unique `(type, key)`), seeded with the current enum values and weights.
- `input_sources.score`, `lead_categories.score` (smallint nullable).
- `leads.other_values`, `customers.other_values` (jsonb nullable).

## Errors

| HTTP | When |
|---|---|
| 401 | Missing/invalid admin token |
| 403 | Missing `marketing.settings.manage` on writes |
| 404 | Option not found |
| 409 | Deleting an option that is in use |
| 422 | Invalid type/key/label/score, duplicate key, invalid `other_values` |

## Frontend notes

- Render dropdowns from `GET /admin/lead-options?type=...&is_active=1`; use
  `key` as the value and `label` as the display text.
- If `allows_other = true` for the type, append an «سایر» option with value
  `other` automatically (do not expect an option row for it) and show the
  free-text input when `other` is selected; save the text in
  `other_values.{type}`.
- Use `GET /admin/lead-options/types` to show the scoring/other toggles and
  coefficients; save them through `PUT /admin/settings/marketing`.
- `key` is not editable after creation; only `label`, `score`, `sort_order`,
  `is_active`.
- Changing options/settings does not retroactively recalculate existing lead
  scores; scores recalculate on the next lead update/advance.
