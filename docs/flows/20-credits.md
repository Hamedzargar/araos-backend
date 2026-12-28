# 20 — Credits (customer credit payment)

- Flow ID: `sales.credits`
- Status: canonical
- Audience: Admin frontend (Sales + Finance)
- Base paths: `/admin/pre-invoices/{invoice}/credits`, `/admin/credits`, `/admin/finance/credits`
- Auth: `auth:admin-api`
- Permissions: `sales.credits.view`, `sales.credits.manage`, `finance.credits.view`, `finance.credits.manage`, `finance.payments.view`, `finance.payments.manage`

## Purpose

A credit is an invoice-scoped deferred payment. Sales requests it, the customer
confirms and signs, finance approves an amount, and sales consumes it to create a
`paid` credit payment (the credit was already approved, so no second approval is
needed). The credit payment then appears in the pre-invoice finance queue as
`paid` (flow 19).

## Rules

- Credits are only available while the invoice is `pre_invoice`.
- One active credit per invoice. A `rejected` / `cancelled` credit can be
  re-requested.
- Status pipeline:
  `requested → customer_confirmed → signed_document_uploaded → approved →
  paid` (+ `rejected`, `cancelled`). Consume sets `paid` directly.
- Finance may approve more or less than `requested_amount`.
- `requested_amount` and `approved_amount` are capped by the invoice's
  **remaining amount**: `conversionBaseAmount - registeredPaymentAmount`
  (invoice total minus coupon discount, minus paid/pending non-coupon payments
  and approved credits). Exceeding it returns `422`.
- `due_date` is the date the **customer** will pay; it does not gate consumption.
- Consumed credits count toward the pre-invoice → invoice conversion threshold
  (`consumed`, `paid`). An `approved` but not-yet-consumed credit does **not**
  count.
- Consume requires `approved`.
- Consume creates a `paid` payment:
  `source = credit`, `method = credit`, `amount = approved_amount`,
  `due_date = credit due_date`. The credit was already approved by finance, so
  the payment is created `paid` (no second approval).
- The credit payment appears in `/admin/finance/pre-invoices` as `paid`.

Credit access is domain-based (`CreditPolicy`): `sales.credits.*`,
`finance.credits.*`, `finance.payments.*`, `sales.pre-invoices.*` and
`finance.pre-invoices.*` can view a credit; `sales.credits.manage` or
`sales.pre-invoices.manage` / `.manage.own` can manage it (the pre-invoice
payment page can manage its credits). Consuming an approved credit is a
pre-invoice payment action: `sales.pre-invoices.manage` / `.manage.own` (or
`sales.credits.manage`) can consume it.

## 1. Request a credit

`POST /admin/pre-invoices/{invoice}/credits`

```json
{
  "requested_amount": 800000,
  "due_date": "1405/09/01",
  "sale_note": "توضیح اختیاری"
}
```

Validation:

| Field | Rules |
|---|---|
| `requested_amount` | required, numeric, `>= 1` |
| `due_date` | required, Jalali date |
| `sale_note` | nullable, string, max 2000 |

`requested_amount` must be `<=` the invoice's remaining amount (see Rules).

Rules:

- Invoice must be `pre_invoice`.
- No active credit (not `rejected` / `cancelled`) may exist.

Response `200`: `{ "data": { "credit": { ... } } }` with `status = requested`.

## 2. Customer confirmation

`POST /admin/credits/{credit}/customer`

```json
{ "customer_name": "علی رضایی", "customer_phone": "09120000000" }
```

- Allowed from `requested` or `customer_confirmed`.
- `customer_phone` must be a mobile number `09xxxxxxxxx` (digits only). See `docs/validation-formats.md`.
- Sets `customer_name`, `customer_phone`, `customer_confirmed_at`.
- Status: `customer_confirmed`.

## 3. Upload the signed document

`POST /admin/credits/{credit}/document`

```json
{ "signed_media_id": 91 }
```

- Upload the scan via `POST /admin/media/upload` first.
- Allowed from `customer_confirmed` or `signed_document_uploaded`.
- Sets `signed_media_id`, `document_uploaded_at`.
- Status: `signed_document_uploaded`.

## 4. Finance approve / reject

`POST /admin/finance/credits/{credit}/approve`

```json
{ "approved_amount": 750000 }
```

- Only `signed_document_uploaded`.
- `approved_amount` must be `<=` the invoice's remaining amount (see Rules).
- Generates a unique 6-digit random `credit_code` (e.g. `482913`).
- Status: `approved`.
- If the invoice is eligible, it may convert to `finance_approved` (flow 19).

`POST /admin/finance/credits/{credit}/reject`

```json
{ "rejection_reason_id": 55, "rejection_notes": "توضیح اختیاری" }
```

- `rejection_reason_id` must be an active `credit` context reason.
- Status: `rejected`.

## 5. Consume the approved credit

`POST /admin/credits/{credit}/consume`

- Permission: `sales.pre-invoices.manage` / `.manage.own` (or
  `sales.credits.manage`).
- Only `approved`.
- `due_date` is the customer's payment due date; it does **not** block
  consumption.
- Creates one `paid` payment:
  - `source = credit`, `method = credit`,
  - `amount = approved_amount`,
  - `due_date = credit due_date`,
  - `credit_id = credit.id`.
- Status: `paid`.
- A credit can be consumed only once.

## 6. Credit payment in the finance queue

The consumed credit appears in `/admin/finance/pre-invoices` as a **`paid`**
payment with `source = credit`. It does **not** need approval again — the credit
was already approved by finance before consumption.

Consuming the credit may convert the invoice to `finance_approved` if the
threshold is met (flow 19 §9).

## 7. Cancel

`POST /admin/credits/{credit}/cancel`

- Allowed for `requested`, `customer_confirmed`, `signed_document_uploaded`.
- Status: `cancelled`.

## 8. Show / list

| Method | Path | Notes |
|---|---|---|
| GET | `/admin/credits/{credit}` | Sale view |
| GET | `/admin/finance/credits?status=&invoice_id=&customer_id=&due_from=&due_to=&search=&per_page=20` | Finance list + `meta.metrics` |
| GET | `/admin/finance/credits/{credit}` | Finance detail |
| GET | `/admin/finance/credits/rejection-reasons` | Active `credit` reasons |

Finance list metrics: `awaiting_finance`, `awaiting_finance_amount`, `approved`,
`approved_amount`, `rejected`, `rejected_amount`, `total`,
`total_requested_amount`, `total_approved_amount`.

## Credit resource

```json
{
  "id": 10,
  "status": "approved",
  "status_label": "تایید شده",
  "requested_amount": 800000,
  "approved_amount": 750000,
  "due_date": "1405/09/01",
  "sale_note": "توضیح اختیاری",
  "customer_name": "علی رضایی",
  "customer_phone": "09120000000",
  "credit_code": "482913",
  "invoice": {
    "id": 31,
    "pre_invoice_code": "12345",
    "number": "31",
    "is_invoice": false,
    "type": "pre_invoice",
    "type_label": "پیش‌فاکتور",
    "total": 167860000,
    "status": "pre_invoice",
    "status_label": "پیش‌فاکتور"
  },
  "customer": { "id": 4, "legal_name": "شرکت درجی کالا" },
  "signed_document": { "id": 91, "url": "https://...", "file_name": "signed.pdf" },
  "requested_by": { "id": 2, "name": "کارشناس فروش" },
  "approved_by": { "id": 5, "name": "مدیر مالی" },
  "rejected_by": null,
  "rejection": { "reason_id": null, "reason_title": null, "notes": null },
  "customer_confirmed_at": "1405/07/28 13:05",
  "document_uploaded_at": "1405/07/28 14:05",
  "approved_at": "1405/07/29 09:00",
  "rejected_at": null,
  "consumed_at": null,
  "paid_at": null,
  "cancelled_at": null,
  "created_at": "1405/07/28 13:05"
}
```

## Errors

| HTTP | When |
|---|---|
| 401 | Missing/invalid admin token |
| 403 | Missing sales/finance credit permission |
| 404 | Invoice/credit not found |
| 422 | Invoice not `pre_invoice`, active credit already exists, wrong status transition, credit already consumed, invalid rejection reason |

## Seed data

`CreditTest` covers request → confirm → document → approve → consume → pay.

## Current code gaps

None.

## Confirmed decisions

1. Credits are invoice-scoped and only available while the invoice is
   `pre_invoice`.
2. One active credit per invoice; rejected/cancelled can be re-requested.
3. Finance approves the credit; sales consumes it to create a `paid` payment.
4. The credit payment is already paid, so it does not need a second approval; it
   appears in the finance queue as `paid`.
5. Consumed credits count toward the conversion threshold; approved-only credits
   do not.
6. When the invoice is cancelled, every non-cancelled/non-rejected credit is
   cancelled and its credit payment (`method = credit`) becomes `cancelled`
   (dead). The credit payment is not refunded to the wallet
   (see `27-invoice-cancellation.md`).
