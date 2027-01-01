# 14 — CRM: Customers

- Flow ID: `crm.customers`
- Status: canonical
- Audience: Admin frontend
- Base path: `/admin/customers`
- Auth: `auth:admin-api`
- Permissions: `crm.customers.view`, `crm.customers.manage`,
  `crm.customers.request-lead`, `crm.leads.manage` (update only)

## v2 — Customer lifecycle (implemented)

> Full spec: `docs/plans/marketing-funnel-redesign.md`.

- `is_verified` and reject are removed. Customers have `is_active`
  (activate/deactivate). Deactivation blocks new leads/assignments only.
- `POST /admin/customers/{customer}/activate` / `deactivate`
  (`crm.customers.manage`).
- New fields: `other_industry` (`Industry`), `email`. Removed:
  `organization_work_area`, `rejection_*`, `organization_size`.
- `trade_name` is the display name; search `trade_name` then `legal_name`.
- Assignment history: `GET /admin/customers/{customer}/assignments?role=&organization_unit=&released_reason=`.
- Cold-lead correction: `POST /admin/leads/{lead}/correct-cold-lead` creates a
  new customer from the corrected data (the old customer is left untouched);
  `POST /admin/leads/{lead}/correct-crm-cold-lead` reuses the customer, sets
  `customer_locked = true` on the new lead, and updates the customer-unit
  negotiator and CRM specialist bindings (see flow 13). Leads with an unresolved
  discrepancy are not corrected through either path; they are corrected in place
  via `PUT /admin/leads/{lead}/discrepancy-customer` (both endpoints return
  `422` on `lead`).

> **Legacy sections below are superseded by v2.** `POST /customers/{customer}/reject`,
> `is_verified`, and the old create payload are removed.

## Purpose

A customer is the organization behind a lead. Leads link to a customer and one of its contact persons. A customer must be **verified** before its leads appear in the evaluation queue.

## Rules

- `is_verified = true` means the customer is confirmed.
- The evaluation queue only lists leads whose customer is verified.
- Rejecting a customer sets `is_verified = false` and moves **all** its leads to `death_pool`.
- Addresses and relations (contacts) are synced on save.
- Contacts are `customer_user` rows linking a `User` to the customer.
- `legal_name` / `national_id` / `trade_name` uniqueness is enforced only when the matching `crm_data_rules` row is active.
- `sepidar_code` is always unique.

## 1. List customers

`GET /admin/customers`

Excludes rejected customers (`rejection_reason_id` null).

Query: `search`, `page`, `per_page`, `exclude_id`.

- `exclude_id` — optional integer. When present, the customer with that id is
  omitted from `data` and from `meta.total`. When absent, the list is unchanged.
  Used by the lead-evaluation customer search to hide the lead's own
  auto-created customer.

Response `200`:

```json
{
  "data": [
    {
      "id": 1,
      "legal_name": "آرمان تجارت پارس",
      "trade_name": "آرمان تجارت",
      "industry": "banking_insurance_financial",
      "is_verified": true,
      "addresses": [],
      "customer_users": []
    }
  ],
  "meta": { "current_page": 1, "last_page": 1, "per_page": 15, "total": 1, "from": 1, "to": 1 }
}
```

## 2. Show a customer

`GET /admin/customers/{customer}`

Response `200`: customer with `addresses.state`, `addresses.city`,
`customerUsers.user`, and `wallet`.

```json
{
  "data": {
    "id": 1,
    "legal_name": "شرکت نمونه",
    "wallet": { "balance": 123456 }
  }
}
```

`wallet.balance` is the customer's current wallet balance (0 when no wallet row
exists).

The show payload also includes `profile_stats` (see section 9). The same payload
is available from `GET /admin/customers/{customer}/profile`.

A user with role `crm-specialist` who lacks `crm.customers.manage` sees only
customers with a `customer_unit_crm_specialists` binding to them in the list;
list rows include `crm_assigned_units`, and profile/sub-resource endpoints
return `403` for unbound customers. Such specialists can add leads for their
assigned units when they hold `crm.customers.request-lead` (see flow 13).

## 3. Create a customer

`POST /admin/customers`

Payload:

```json
{
  "legal_name": "????? ????? ????",
  "trade_name": "????? ?????",
  "organization_type": "????? ???",
  "website": "irancell.ir",
  "industry": "banking_insurance_financial",
  "national_id": "10000000001",
  "economic_code": "200000000001",
  "number_of_employees": 50,
  "is_verified": true,
  "addresses": [
    {
      "address_name": "دفتر مرکزی",
      "state_id": 1,
      "city_id": 1,
      "address_detail": "تهران، خیابان نمونه، پلاک ۱",
      "postal_code": "1234567890",
      "phone_number": "09120001001",
      "is_default": true
    }
  ],
  "relations": [
    {
      "phone": "09120001001",
      "full_name": "علی رضایی",
      "email": "ali@arman-demo.ir",
      "organizational_unit": "marketing_pr",
      "organizational_position": "manager",
      "is_default": true
    }
  ]
}
```

`organizational_unit` is optional.

Formats (digits only; see `docs/validation-formats.md`):
`national_id` exactly 11 digits, `economic_code` 1–14 digits,
`addresses[].postal_code` exactly 10 digits,
`addresses[].phone_number` mobile `09xxxxxxxxx` or landline `0` + 9–10 digits,
`relations[].phone` mobile `09xxxxxxxxx` or landline `0` + 9–10 digits.
Format mismatches return `422` on the matching field key.

Response `201`:

```json
{ "data": { "id": 1, "legal_name": "آرمان تجارت پارس", "is_verified": true } }
```

## 4. Update a customer

`PUT /admin/customers/{customer}`

Permission: `crm.customers.manage` or `crm.leads.manage`.

Payload: same as create, all optional. Addresses/relations replace the set when present.

## 5. Delete a customer

`DELETE /admin/customers/{customer}`

Success: `204 No Content`.

## 6. Reject a customer

`POST /admin/customers/{customer}/reject`

```json
{
  "rejection_reason_id": 1,
  "rejection_notes": "اطلاعات شرکت ناقص است."
}
```

Side effects:
- `is_verified = false`
- rejection fields stored
- all customer leads → `death_pool` with the same rejection

## 7. Verify a customer

There is no dedicated endpoint: set `is_verified = true` via `PUT /admin/customers/{customer}`.

## 8. Wallet

The customer wallet is a CRM-owned ledger. The current balance is also exposed
on the customer show payload (`wallet.balance`), but the full ledger lives on
its own routes.

### 8.1 Wallet summary

`GET /admin/customers/{customer}/wallet`

Response `200`:

```json
{
  "data": {
    "customer_id": 1,
    "balance": 380000,
    "total_credit": 500000,
    "total_debit": 120000,
    "transactions_count": 2
  }
}
```

- `balance` is the current wallet balance (`0` when no wallet row exists).
- `total_credit` / `total_debit` are lifetime sums of the ledger.
- `transactions_count` is the number of ledger rows.

### 8.2 Wallet ledger

`GET /admin/customers/{customer}/wallet/transactions`

Query:

| Param | Type | Description |
|---|---|---|
| `type` | `credit` \| `debit` | Filter by transaction type. |
| `from` | Jalali date | `created_at >= from` (Jalali `Y/m/d` or Gregorian). |
| `to` | Jalali date | `created_at <= to` (Jalali `Y/m/d` or Gregorian). |
| `page` | int | Page number. |
| `per_page` | int | Page size, default `15`, max `100`. |

Newest first. Response `200`:

```json
{
  "data": [
    {
      "id": 2,
      "type": "debit",
      "type_label": "برداشت",
      "amount": 120000,
      "signed_amount": -120000,
      "balance_after": 380000,
      "notes": "پرداخت از کیف پول برای پیش‌فاکتور 12345",
      "reference": { "type": "invoice", "id": 31, "label": "12345" },
      "created_by": { "id": 2, "name": "مدیر مالی" },
      "created_at": "1405/07/28 13:05"
    }
  ],
  "meta": { "current_page": 1, "last_page": 1, "per_page": 15, "total": 1, "from": 1, "to": 1 }
}
```

- `signed_amount` is `+amount` for `credit` and `-amount` for `debit`.
- `balance_after` is the wallet balance after this row, computed over the full
  ledger (filters do not change it).
- `reference` is the source document (`invoice` / `credit`) or `null`.
- `created_by` is the admin who wrote the row, or `null` for system rows.
- When the customer has no wallet, the list is empty with `meta.total = 0`.

### 8.3 Ledger sources

| Source | Type | Reference |
|---|---|---|
| Invoice cancellation refund | `credit` | `invoice` |
| Wallet payment on a pre-invoice | `debit` | `invoice` |

The ledger is written by `CreditCustomerWalletAction` / `DebitCustomerWalletAction`
in the same DB transaction as the balance change.

## 9. Profile summary

`GET /admin/customers/{customer}` and `GET /admin/customers/{customer}/profile`
return the customer plus `profile_stats`:

```json
{
  "data": {
    "id": 1,
    "legal_name": "???? ?????",
    "organization_type": "????? ???",
    "website": "irancell.ir",
    "profile_stats": {
      "total_purchase_amount": 50350000000,
      "orders_count": 3,
      "last_purchase_date": "1405/05/28",
      "satisfaction_score": 8.9,
      "loyalty_tier": "loyal",
      "loyalty_label": "????? ?????"
    }
  }
}
```

- `total_purchase_amount` / `orders_count` / `last_purchase_date` use
  `completed` invoices only.
- `satisfaction_score` is the average `invoices.qualification_average` of
  completed invoices (1 decimal, `null` when none).
- `loyalty_tier` is the higher of the amount tier and the orders tier. The
  thresholds and labels live in `config/crm.php` under `loyalty.tiers`.

## 10. Purchase history

`GET /admin/customers/{customer}/purchases`

Query:

| Param | Type | Description |
|---|---|---|
| `status` | `InvoiceStatus` | Filter by invoice status. |
| `from` | Jalali date | `created_at >= from`. |
| `to` | Jalali date | `created_at <= to`. |
| `page` | int | Page number. |
| `per_page` | int | Page size, default `5`, max `100`. |
| `format` | `csv` \| `json` | `csv` returns the export instead of JSON. |

Newest first. Response `200`:

```json
{
  "data": [
    {
      "id": 4812,
      "invoice_number": 4812,
      "status": "completed",
      "status_label": "????? ???",
      "amount": 20350000000,
      "quantity": 800,
      "sales_expert": "??? ?????",
      "date": "1405/05/17",
      "order_title": "?? ??? ????",
      "order_subtitle": "?? ????? ??????"
    }
  ],
  "meta": { "current_page": 1, "last_page": 30, "per_page": 5, "total": 150, "from": 1, "to": 5 }
}
```

- `invoice_number` is the invoice id (number).
- `quantity` is the sum of the invoice items' quantities.
- `sales_expert` is the invoice creator, falling back to the lead's expert.
- `order_title` is the joined bundle names; `order_subtitle` is the first
  bundle's `sale_description`, then `short_description`, then category name.

### 10.1 Export

`GET /admin/customers/{customer}/purchases/export?format=csv&status=&from=&to=`

Same filters as the list, no pagination. Returns a UTF-8 CSV with the columns
`invoice_number, status, status_label, amount, quantity, sales_expert, date,
order_title, order_subtitle`. The list endpoint also accepts `format=csv`.

## 11. Active leads

`GET /admin/customers/{customer}/leads`

Query: `active` (boolean: `1`/`0` or `true`/`false`), `page`, `per_page`
(default `5`, max `100`).

`active=1` / `active=true` excludes terminal stages (`cold_pool`, `death_pool`,
`cancelled`, `invoiced`). Newest first. Response `200`:

```json
{
  "data": [
    {
      "id": 1001,
      "lead_code": "LID-1001",
      "progress": 90,
      "status": "pre_invoice",
      "status_label": "??????????",
      "expert": "??? ?????",
      "input_source": "???? ??????",
      "status_tone": "amber",
      "input_source_tone": "blue"
    }
  ],
  "meta": { "current_page": 1, "last_page": 3, "per_page": 5, "total": 12, "from": 1, "to": 5 }
}
```

- `id` is the lead row id (`leads.id`, شناسه لید).
- `lead_code` here is the display code `LID-{lead id}` (not the pre-invoice
  code `leads.lead_code`). The pre-invoice code (کد پیش‌فاکتور) is exposed as
  `lead_code` on lead and note resources (flow 13 §12, flow 14 §13).
- `progress` is `LeadStage::completionPercent()`.
- `status_tone` is derived from the stage (`slate`, `blue`, `purple`, `amber`,
  `green`, `red`).
- `input_source_tone` is a deterministic palette value based on
  `input_source_id`.

## 12. Score history

`GET /admin/customers/{customer}/scores`

Query: `page`, `per_page` (default `5`, max `100`). Only invoices with a
non-null `qualification_average`, newest first.

```json
{
  "data": [
    {
      "id": 4812,
      "invoice_id": 4812,
      "invoice_number": 4812,
      "order_title": "?? ??? ????",
      "order_subtitle": "?? ????? ??????",
      "amount": 20350000000,
      "quantity": 800,
      "date": "1405/05/17",
      "score": 8.7,
      "notes": "????? ??? ?? ???? ? ???? ????."
    }
  ],
  "meta": { "current_page": 1, "last_page": 30, "per_page": 5, "total": 150, "from": 1, "to": 5 }
}
```

- `score` is `invoices.qualification_average`.
- `notes` is `invoices.notes`.
- The satisfaction label is derived client-side.

## 13. Notes history

`GET /admin/customers/{customer}/notes`

Query: `page`, `per_page` (default `15`, max `100`). The feed merges CRM
customer notes and the customer's lead notes (call results), newest first.

```json
{
  "data": [
    {
      "id": 1,
      "key": "customer_note:1",
      "body": "????? ????? ????? ??? ?????.",
      "side": "crm",
      "stage": null,
      "lead_id": null,
      "lead_code": null,
      "author": "????? ????????",
      "created_at": "1405/12/07 12:24",
      "source": "customer_note",
      "source_label": "??????? ?????",
      "editable": false
    }
  ],
  "meta": { "current_page": 1, "last_page": 1, "per_page": 15, "total": 4, "from": 1, "to": 4 }
}
```

- `source` is `customer_note` or `lead_note`.
- `side` is `crm` for customer notes; `marketing` / `sale` for lead notes.
- `stage` is `null` for CRM notes; `lead_create` / `evaluation` / the funnel
  stage for lead notes. Lead evaluation outcomes (flow 13 §5) are recorded as
  lead notes and appear here with `source = lead_note` and `stage = evaluation`.
- `lead_id` is the lead row id (`leads.id`, شناسه لید) for lead notes; `null`
  for customer notes.
- `lead_code` is the lead's pre-invoice code (`leads.lead_code`, کد پیش‌فاکتور) for
  lead notes; `null` for customer notes.
- `editable` is always `false` (editing/deleting customer notes is disabled).
- `key` is unique across both sources (`{source}:{id}`); use it as the list key.
- All notes in this feed are read-only; lead notes are written through the lead
  notes endpoint.
- Creating a note (`POST`) requires `crm.customers.manage`.

### 13.1 Create a note

`POST /admin/customers/{customer}/notes`

```json
{ "body": "????? ????? ????? ??? ?????." }
```

Response `201`: a `customer_note` row.

### 13.2 Update / delete a note (removed)

`PUT /admin/customers/{customer}/notes/{note}` and
`DELETE /admin/customers/{customer}/notes/{note}` are removed and return `404`.
Customer notes are immutable once created.

## Seed data

`CustomerVerificationSeeder` verifies the 6 demo customers created by `LeadSeeder` and adds:
- a default address (state/city from the seeded geography)
- a default relation (contact person)
- `national_id`, `economic_code`, `number_of_employees`

## Current code gaps

None.
