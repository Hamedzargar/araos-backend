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

## Seed data

`CustomerVerificationSeeder` verifies the 6 demo customers created by `LeadSeeder` and adds:
- a default address (state/city from the seeded geography)
- a default relation (contact person)
- `national_id`, `economic_code`, `number_of_employees`

## Current code gaps

None.
