# Credits — API contract

Base path: `/admin` · auth: Sanctum `admin-api` Bearer token.
Amounts use the same unit as `invoices.total` (Rial).

## 1. Status model

| Status | Meaning |
|---|---|
| `requested` | Sale submitted the credit request. |
| `customer_confirmed` | Customer name and phone recorded. |
| `signed_document_uploaded` | Scanned signed form uploaded; ready for finance. |
| `approved` | Finance approved an amount and generated a credit code. |
| `rejected` | Finance rejected the request with a reason. |
| `consumed` | Sale created the invoice payment for the approved credit. |
| `paid` | Finance marked the credit payment paid. |
| `cancelled` | Sale cancelled the request before approval. |

> **Invoice cancellation:** all non-cancelled/non-rejected credits become
> `cancelled`, and their credit payments (`method = credit`) become `cancelled`
> (dead). Credits are never refunded to the wallet.

Permissions:

- Sale: `sales.credits.view`, `sales.credits.manage`
- Finance: `finance.credits.view`, `finance.credits.manage`, `finance.payments.view`, `finance.payments.manage`

---

## 2. Sale flow

Credits can only be requested while the invoice is still a `pre_invoice`.

### 2.1 Request credit

`POST /admin/pre-invoices/{invoice}/credits`

```json
{
  "requested_amount": 800000,
  "due_date": "1405/09/01",
  "sale_note": "درخواست اعتبار فروش"
}
```

Response: `{ "data": { "credit": { ... } } }` with `status = "requested"`.

`requested_amount` must not exceed the invoice's remaining amount: invoice total
minus coupon discount, minus paid/pending non-coupon payments and approved
credits. Otherwise `422` with `errors.requested_amount`.

### 2.2 Customer confirmation

`POST /admin/credits/{credit}/customer`

```json
{
  "customer_name": "علی محمدی",
  "customer_phone": "09120000000"
}
```

Sets `customer_confirmed_at` and status `customer_confirmed`.

### 2.3 Upload signed document

First upload the scan via `POST /admin/media/upload`, then:

`POST /admin/credits/{credit}/document`

```json
{ "signed_media_id": 91 }
```

Sets `document_uploaded_at` and status `signed_document_uploaded`.

### 2.4 Show credit

`GET /admin/credits/{credit}`

### 2.5 Consume approved credit

`POST /admin/credits/{credit}/consume`

- Permission: `sales.pre-invoices.manage` / `.manage.own` (or
  `sales.credits.manage`).
- Allowed only when status is `approved` and `due_date <= today`.
- Creates an `invoice_payments` row:
  - `source = credit`, `method = credit`
  - `amount = approved_amount`, `due_date = credit due_date`
  - `status = pending`
- Credit status becomes `consumed`.

### 2.6 Cancel request

`POST /admin/credits/{credit}/cancel`

Allowed for `requested`, `customer_confirmed`, or `signed_document_uploaded`.

---

## 3. Finance flow

### 3.1 Credit approval list

`GET /admin/finance/credits?status=&invoice_id=&customer_id=&due_from=&due_to=&search=&per_page=20`

Response: paginated `CreditResource` plus `meta.metrics`:

```json
{
  "awaiting_finance": 3,
  "awaiting_finance_amount": 2400000,
  "approved": 12,
  "approved_amount": 9600000,
  "rejected": 2,
  "rejected_amount": 1600000,
  "total": 17,
  "total_requested_amount": 13600000,
  "total_approved_amount": 9600000
}
```

### 3.2 Credit detail

`GET /admin/finance/credits/{credit}`

### 3.3 Approve credit

`POST /admin/finance/credits/{credit}/approve`

```json
{ "approved_amount": 750000 }
```

- Finance may approve more or less than `requested_amount`.
- `approved_amount` must not exceed the invoice's remaining amount (same rule as
  the request). Otherwise `422` with `errors.approved_amount`.
- Generates a unique `credit_code` (`CR-{jalaliYear}-{id}`).
- Status becomes `approved`.
- Approved credits count toward the pre-invoice → invoice conversion threshold.
- If the invoice becomes eligible, it converts to `finance_approved` and creates the
  invoice-remaining payment.

### 3.4 Reject credit

`POST /admin/finance/credits/{credit}/reject`

```json
{
  "rejection_reason_id": 55,
  "rejection_notes": "مدارک ناقص است."
}
```

`rejection_reason_id` must be an active reason with `context = credit`.

### 3.5 Credit rejection reasons

`GET /admin/finance/credits/rejection-reasons`

```json
{ "rejection_reasons": [ { "id": 55, "title": "اطلاعات اعتباری ناقص است" } ] }
```

---

## 4. Payment integration

### 4.1 Conversion impact

`Invoice::conversionPaidAmount()` = paid non-credit, non-coupon payments +
consumed/paid credits (`consumed`, `paid`). The conversion threshold uses this
value against `conversionBaseAmount` (`total - couponDiscountAmount`).

### 4.2 Invoice-remaining payment

On transition to `finance_approved`, the system creates:

- `source = invoice_remaining`
- `method = undetermined`
- `status = pending`
- `amount = invoice.conversionBaseAmount - conversionPaidAmount`
- `due_date = latest invoice-item delivery date + 7 days`

No duplicate remaining payment is created for the same invoice.

### 4.3 Finance due-payments list

`GET /admin/finance/payments?source=&status=&due_from=&due_to=&customer_id=&invoice_id=&search=&per_page=20`

- Sources: `invoice_remaining` | `credit`
- Response includes invoice/customer, source, amount, due date, status, and credit code.
- Cancelled payments (from invoice cancellation) are dead: excluded from the active
  queue and metrics unless `status=cancelled` is sent explicitly.
- `meta.metrics`: count and amount totals for `pending`, `paid`, `overdue`,
  plus `total`, `total_amount`, `invoice_remaining_count`,
  `invoice_remaining_amount`, `credit_count`, and `credit_amount`.

### 4.4 Pay a due payment

`POST /admin/finance/payments/{payment}/pay`

```json
{
  "method": "bank_transfer",
  "payment_date": "1405/09/05",
  "notes": "تسویه شد"
}
```

- Only `pending` invoice-remaining or credit payments can be paid.
- `method` is optional; for invoice-remaining it replaces `undetermined`.
- A credit-linked payment also marks the credit `paid`.

---

## 5. Pre-invoice listing action

`GET /admin/pre-invoices?type=pre_invoice` adds a `credit` block to each card:

```json
{
  "credit": {
    "id": 10,
    "status": "signed_document_uploaded",
    "status_label": "مدارک امضا شده",
    "requested_amount": 800000,
    "approved_amount": null,
    "due_date": "1405/09/01",
    "credit_code": null,
    "action": "view",
    "can_request": false
  }
}
```

- No credit exists: `action = "request"`.
- A credit exists: `action = "view"`.
- `can_request = true` when the latest credit is `rejected` or `cancelled`.

---

## 6. Frontend response additions

### Pre-invoice show

`GET /admin/pre-invoices/{invoice}` returns the credit block, not only the listing:

```json
{
  "credit": {
    "id": 10,
    "status": "signed_document_uploaded",
    "status_label": "مدارک امضا شده",
    "requested_amount": 800000,
    "approved_amount": null,
    "due_date": "1405/09/01",
    "credit_code": null
  },
  "credits": [ { "...": "..." } ]
}
```

### Credit mutation responses

All credit mutations return `data.credit` with the refreshed resource:

- `POST /admin/credits/{credit}/customer`
- `POST /admin/credits/{credit}/document`
- `POST /admin/credits/{credit}/consume`
- `POST /admin/credits/{credit}/cancel`
- `POST /admin/finance/credits/{credit}/approve` — includes `credit_code`
- `POST /admin/finance/credits/{credit}/reject`

### Finance credit row shape

`GET /admin/finance/credits` rows include:

- `invoice { id, pre_invoice_code, number, is_invoice, type, type_label, total, status, status_label }`
- `customer { id, legal_name }`
- `requested_amount`, `approved_amount`, `credit_code`
- `status`, `status_label`, `created_at`
- `rejection_reason_title`, `rejection_notes`

### Finance due-payment row shape

`GET /admin/finance/payments` rows include:

- `id`, `source`, `source_label`, `method`, `method_label`
- `amount`, `paid_amount`, `remaining_amount`
- `status`, `status_label`
- `due_date`, `paid_at`, `payment_date`, `last_payment_date`
- `credit_id`, `credit_code`
- `invoice { id, pre_invoice_code, number, total, delivery_date }`
- `customer { id, legal_name }`
- `payments[]` (invoice payment history)
- `created_at`
