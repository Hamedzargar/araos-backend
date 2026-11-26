# 14 — CRM: Customers

- Flow ID: `crm.customers`
- Status: canonical
- Audience: Admin frontend
- Base path: `/admin/customers`
- Auth: `auth:admin-api`
- Permissions: `crm.customers.view`, `crm.customers.create`, `crm.customers.edit`, `crm.customers.delete`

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

Query: `search`, `page`, `per_page`.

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

## 3. Create a customer

`POST /admin/customers`

Payload:

```json
{
  "legal_name": "آرمان تجارت پارس",
  "trade_name": "آرمان تجارت",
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

Response `201`:

```json
{ "data": { "id": 1, "legal_name": "آرمان تجارت پارس", "is_verified": true } }
```

## 4. Update a customer

`PUT /admin/customers/{customer}`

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

## Seed data

`CustomerVerificationSeeder` verifies the 6 demo customers created by `LeadSeeder` and adds:
- a default address (state/city from the seeded geography)
- a default relation (contact person)
- `national_id`, `economic_code`, `number_of_employees`

## Current code gaps

None.
