# Pre-invoice (پیش‌فاکتور)

Frontend integration guide.

## 1. Concept

The **admin (sales department)** builds a cart and, at checkout, enters the lead's
one-time `pre_invoice_code`. That is the **only** way to create a pre-invoice.

- One lead ↔ one **active** pre-invoice. A pre-invoice cannot exist without a
  code. The code is one-time, but a pre-invoice cancelled **before conversion**
  frees the code for reuse (the lead returns to `pre_invoice`); a converted
  invoice keeps it locked.
- The **customer** and the **person** (`customer_user`) are **snapshotted** from
  the lead and are **readonly** afterwards.
- The `pre_invoice_code` is entered at creation and **locked** (there is no
  update endpoint that changes it).
- Pre-invoice and invoice share one table (`invoices`) driven by `status`:
  `pre_invoice → finance_approved (becomes an invoice) → supply → production →
  ready_for_delivery → completed` (+ `cancelled`). Customer approval is a separate
  boolean flag (`customer_approved`), set by the sales SLA upload — **not** a status.

## 2. Flow

1. Add a bundle to the cart (from the catalog).
2. Read the bundle's BOM tree + brandings → render the required option choices.
3. On each change call **preview** → live unit price, MOQ state, supplier
   capacity and earliest delivery date per line.
4. At checkout, enter the `pre_invoice_code` → call **resolve lead** → show the
   readonly customer/person and offer the lead's bundles for optional add.
5. Choose delivery / sale options.
6. **Create** the pre-invoice.
7. Add payments afterwards via §9.1 — creation does **not** create a payment or
   receipt.

## 3. Auth & permission

- Sanctum `admin-api` guard — send `Authorization: Bearer <admin_access_token>`.
- All endpoints require the relevant sales permission: `sales.pre-invoices.view` / `sales.pre-invoices.manage` / `sales.pre-invoices.manage.own` for pre-invoices, `sales.invoices.view` / `sales.invoices.manage` / `sales.invoices.manage.own` for invoices, and `sales.shop.manage` for checkout endpoints (`sales.shop.view` can call `preview` only).
- Base path: `/admin/pre-invoices`.

## 4. Routes

| Method | Path | Purpose |
|---|---|---|
| GET | `/admin/pre-invoices/lead?pre_invoice_code=12345` | Resolve the lead (bridge) |
| GET | `/admin/pre-invoices/bank-accounts` | Company bank accounts (payment select) |
| POST | `/admin/pre-invoices/preview` | Cart line preview (price + MOQ + lead time) |
| POST | `/admin/pre-invoices` | Create the pre-invoice |
| POST | `/admin/pre-invoices/{invoice}/payments` | Add a payment to an order |
| GET | `/admin/pre-invoices/{invoice}/commitment-form` | Commitment form PDF (print) |
| GET | `/admin/pre-invoices/{invoice}/pdf` | Download pre-invoice/invoice PDF |
| POST | `/admin/pre-invoices/{invoice}/sla` | Upload the signed SLA file |
| POST | `/admin/pre-invoices/{invoice}/cancel` | Request cancellation (finance approval required) |
| GET | `/admin/pre-invoices/{invoice}` | Show a pre-invoice |

All responses use the envelope: `{ "data": ... }` on success,
`{ "error": { "code", "message", "details" } }` on failure.

Creation does **not** create a payment or receipt. Payments are added after
creation via `POST /admin/pre-invoices/{invoice}/payments` (§9.1).

## 5. Reading the bundle for cart options

`GET /admin/bundles/{bundle}` returns `bundle.bom` (the nested BOM tree) and
`bundle.brandings`. Walk the tree recursively (`bom[].children[]`) and for each
node look at `change_type`:

| Node | Frontend must |
|---|---|
| `change_type = "alternative"` | Let the user pick the node's `product_id` (default) **or** one of `alternatives[].product_id` |
| `change_type = "custom_design"` | Ask **needed** yes/no |
| `change_type = null` | Nothing — always included |

Plus: for **every** row in `brandings`, ask **needed** yes/no.

The same options are then sent in each cart item under `selections` (see §9).

## 6. Price & MOQ rules

**Unit price of one bundle** (computed server-side):

```
plain node        → product.sale_price × node.quantity
alternative node  → chosen_product.sale_price × alternative.quantity
custom_design     → product.sale_price × node.quantity   (always, the choice does NOT change price)
branding row      → branding.product.sale_price × 1         (only when needed)
unit_price        = Σ above × (1 + bundle.extra_fees%)
```

> The base bundle price (catalog / sale-pricing page) is the default configuration:
> default BOM products, `custom_design` included, no optional brandings, no
> alternatives. The cart price above is selection-aware.

**Required MOQ** (depends on the selections):

```
base                 = bundle.moq.level_one
alternative used     → raise to bundle.moq.level_two
custom_design needed → raise to bundle.moq.level_three
required_moq         = highest triggered level
```

> `custom_design` never changes the price — it only moves the MOQ.
> Branding **does** change the price (only needed rows count).

## 7. Resolve lead (the bridge)

`GET /admin/pre-invoices/lead?pre_invoice_code=12345`

```json
{
  "data": {
    "lead": { "id": 88, "pre_invoice_code": "12345", "stage": "invoice", "stage_label": "فاکتور شده" },
    "customer": { "id": 4, "legal_name": "شرکت درجی کالا", "national_id": "14008824060", "economic_code": "15698", "..." : "..." },
    "customer_user": { "id": 9, "full_name": "مدیر منابع انسانی", "organizational_unit": "hr", "organizational_position": "manager" },
    "bundles": [
      { "bundle_id": 7, "name": "پک شب یلدا", "quantity": 100, "bundle_needed_date": "1405/08/10" }
    ],
    "already_invoiced": false
  }
}
```

- `404` → `{ "error": { "code": "lead_not_found", ... } }` when the code is unknown.
- Show `customer` / `customer_user` in the **readonly** box and list `bundles` as
  “add to cart” suggestions.
- Block creation in the UI when `already_invoiced = true`. A pre-invoice
  cancelled before conversion does not count, so its code can be reused.

## 8. Preview (cart lines + totals)

`POST /admin/pre-invoices/preview`

Request (one entry per cart line, same shape as create `items`). `sale_method`
is **optional** — send it once the user has chosen it at checkout to get the
full totals breakdown:

```json
{
  "sale_method": "online",
  "coupon_codes": ["CP-1"],
  "items": [
    {
      "bundle_id": 7,
      "quantity": 100,
      "delivery_timing": "vip",
      "selections": {
        "alternatives": [ { "bundle_bom_item_id": 21, "product_id": 55 } ],
        "custom_design": [ { "bundle_bom_item_id": 22, "needed": true } ],
        "branding": [ { "bundle_branding_id": 9, "needed": true } ]
      }
    }
  ]
}
```

Response:

```json
{
  "data": {
    "items": [
      {
        "bundle_id": 7,
        "quantity": 100,
        "delivery_timing": "vip",
        "unit_price": 1400000,
        "line_total": 140000000,
        "required_moq": 100,
        "below_moq": false,
        "missing_pricing": false,
        "normal_days": 10,
        "vip_days": 4,
        "earliest_date": "1405/08/08"
      }
    ],
    "coupons": [
      { "id": 10, "code": "CP-1", "amount": 5000000 }
    ],
    "totals": {
      "items_subtotal": 140000000,
      "vip_amount": 7000000,
      "sale_method_amount": 5600000,
      "tax_amount": 15260000,
      "discount_amount": 5000000,
      "total": 162860000,
      "advance_amount": 0,
      "remaining_amount": 0,
      "complete": true
    }
  }
}
```

- **Cart page** (no `sale_method` yet): `totals.items_subtotal` and `totals.vip_amount`
  are filled; the rate-dependent fields are `null` and `complete = false`. Show the
  subtotal; leave tax/total blank until checkout.
- **Checkout** (with `sale_method`): `complete = true` and the full breakdown is
  returned — identical to what `create` will persist.
- `advance_amount` / `remaining_amount` are always `0`; payments are added after
  creation (§9.1).
- `coupon_codes` are validated but not consumed; `discount_amount` is applied
  after tax and reduces `total`.
- `below_moq = true` or `missing_pricing = true` → block checkout.
- `delivery_date` entered later must be **≥** `earliest_date`.
- Nothing is persisted (call it debounced on every change).

The full per-line error contract (`exceeds_capacity`, `capacity_shortfalls`,
`missing_lead_time`, `missing_process_time`, `over_horizon`,
`unavailable_reason`) is documented in `docs/flows/18-cart-and-order.md`.

## 9. Create

`POST /admin/pre-invoices`

```json
{
  "pre_invoice_code": "12345",
  "legal_name": "شرکت درجی کالا",
  "national_id": "14008824060",
  "economic_code": "15698",
  "postal_code": "1234567890",
  "delivery_method": "ship_to_address",
  "delivery_address_id": 12,
  "delivery_mode": "consolidated",
  "sale_method": "online",
  "coupon_codes": ["CP-1"],
  "notes": "توضیح اختیاری",
  "items": [
    {
      "bundle_id": 7,
      "quantity": 100,
      "delivery_timing": "vip",
      "delivery_date": "1405/08/15",
      "selections": {
        "alternatives": [ { "bundle_bom_item_id": 21, "product_id": 55 } ],
        "custom_design": [ { "bundle_bom_item_id": 22, "needed": true } ],
        "branding": [ { "bundle_branding_id": 9, "needed": true } ]
      }
    }
  ]
}
```

Notes:

- `delivery_address_id` is **required** when `delivery_method = "ship_to_address"`.
- **Funnel 3 shop data:** `legal_name`, `national_id`, `economic_code` are
  persisted on the customer; `postal_code` is persisted on the customer's
  **default** address (created if missing). They are optional on the wire but
  required when the stored value is empty (`422` on the matching key). Once set,
  the lead's `shop_data_complete` becomes `true`.
- **Shop-data formats** (digits only, see `docs/validation-formats.md`):
  `national_id` exactly 11 digits, `economic_code` 1–14 digits, `postal_code`
  exactly 10 digits.
- Dates are **Jalali** (`1405/07/28`) - see §14. The API accepts and returns Jalali; you never convert.
- Creation does **not** create a payment or receipt. Add payments afterwards via
  §9.1. `payment_mode` is no longer sent; the server stores `full` for backward
  compatibility and `advance_amount` / `remaining_amount` are `0`.
- **Every payment added later starts `pending`** and must be approved by finance (§15.3).

Response: `201` is not used; success is `200` with the created document:

```json
{
  "data": {
    "invoice": {
      "id": 31,
      "pre_invoice_code": "12345",
      "status": "pre_invoice",
      "status_label": "پیش‌فاکتور",
      "is_invoice": false,
      "customer": { "id": 4, "legal_name": "شرکت درجی کالا" },
      "customer_user": { "id": 9, "full_name": "مدیر منابع انسانی" },
      "delivery_method": "ship_to_address",
      "delivery_mode": "consolidated",
      "delivery_address": { "id": 12, "address_name": "دفتر مرکزی" },
      "sale_method": "online",
      "sale_method_rate": 0.04,
      "payment_mode": "full",
      "items_subtotal": 140000000,
      "vip_amount": 7000000,
      "sale_method_amount": 5600000,
      "tax_amount": 15260000,
      "discount_amount": 5000000,
      "total": 162860000,
      "advance_amount": 0,
      "remaining_amount": 0,
      "notes": "توضیح اختیاری",
      "issued_at": "1405/07/28 13:05",
      "valid_until": "1405/08/01 13:05",
      "items": [
        {
          "id": 51,
          "bundle_id": 7,
          "bundle": { "id": 7, "name": "پک شب یلدا", "slug": "yalda-pack", "bundle_type": "odm" },
          "quantity": 100,
          "unit_price": 1400000,
          "line_total": 140000000,
          "delivery_timing": "vip",
          "delivery_timing_label": "ویژه",
          "delivery_date": "1405/08/15",
          "components": [
            { "id": 1, "product_id": 55, "quantity": 100, "ordered_quantity": 100,
              "is_bom": true, "is_branding": false, "is_custom_print": true, "is_cloud": true,
              "kinds": ["bom", "custom_print", "cloud"],
              "design_sync_needed": true, "design_review_needed": true,
              "design_control_status": "unchanged" },
            { "id": 2, "product_id": 9, "quantity": 100, "ordered_quantity": 100,
              "is_bom": false, "is_branding": true, "kinds": ["branding"],
              "design_sync_needed": true, "design_review_needed": true }
          ]
        }
      ],
      "coupons": [
        { "id": 10, "code": "CP-1", "amount": 5000000, "status": "used", "status_label": "مصرف تخفیف" }
      ],
      "payments": [],
      "created_at": "1405/07/28 13:05",
      "updated_at": "1405/07/28 13:05"
    }
  }
}
```

### 9.1 Add a payment to an order

`POST /admin/pre-invoices/{invoice}/payments`

Sales adds a payment to an existing order — this is the **only** way to add a
payment (creation no longer creates one), typically to push the paid share up to
the conversion threshold (see §15).

- **Allowed in every status**, including after conversion (`finance_approved`,
  `supply`, `production`, `ready_for_delivery`, `completed`), so the remaining
  unpaid amount can be collected. The `settlement` stage (§10.0) exposes
  `add_payment` for converted, non-cancelled orders with `remaining_amount > 0`.

```json
{ "amount": 30000000, "method": "bank_transfer", "receipt_media_id": 91, "payment_date": "1405/08/01", "bank_account_id": "mellat-ara", "transfer_reference": "TR-1" }
```

Pay with the customer wallet:

```json
{ "amount": 30000000, "method": "wallet" }
```

- `amount` — required, `> 0`.
- `method` — required (`cash` | `bank_transfer` | `check` | `wallet`).
- `receipt_media_id` — **required** for `cash` / `bank_transfer` / `check`; **not**
  required for `wallet`. Upload via `POST /admin/media/upload`.
- `payment_date` — optional Jalali date the payment was made.
- `bank_account_id` — optional company account (see §9.5).
- `role` — optional (`advance` | `settlement`); defaults to `settlement`.
- Method-specific fields as in §9.
- Cash / bank-transfer / check payments start `pending` and are approved/rejected by finance
- `wallet` payments are **paid immediately**: the customer's wallet is debited
  (`wallet_transactions` type `debit`), the payment is stored with
  `source = wallet`, and the remaining amount decreases. The amount must be
  `<=` the wallet balance and `<=` the invoice's remaining payable amount.
  The customer's balance is returned by the resolve-lead endpoint
  (`data.wallet.balance`). (§15.3).

Response: `{ "data": { "invoice": { ... } } }` (the §10 shape).

### 9.2 Upload the SLA file

`POST /admin/pre-invoices/{invoice}/sla`

```json
{ "media_id": 91 }
```

- Upload the signed SLA via `POST /admin/media/upload` first, then send the returned `id`.
- Sets `customer_approved = true` and stores `sla_media_id` / `sla_uploaded_at`.
- Response: `{ "data": { "invoice": { ... } } }` (the §10 shape, now including
  `customer_approved`, `sla_media_id`, `sla_url`, `sla_uploaded_at`).

### 9.3 Cancel a pre-invoice

`POST /admin/pre-invoices/{invoice}/cancel`

```json
{ "rejection_reason_id": 12, "rejection_notes": "توضیح اختیاری" }
```

- `rejection_reason_id` — **required**; a `rejection_reasons` row with
  `context = "pre_invoice"` (fetch from `GET /admin/rejection-reasons?context=pre_invoice`).
- `rejection_notes` — optional.
- Creates a **pending cancellation request**; it does **not** cancel the invoice
  immediately.
- Allowed only in `pre_invoice`, `finance_approved`, `supply`.
- Blocked with `422` when:
  - a payment is still `pending`,
  - a payment has `decision_required = true` (cheque/credit past due),
  - another cancellation request is already pending, or
  - the invoice is `production`, `ready_for_delivery`, `completed`, or `cancelled`.
- Response: `{ "data": { "cancellation_request": { ... }, "invoice": { ... } } }`.
- The invoice resource exposes:
  - `cancellation` — latest request object
  - `cancellation_status` / `cancellation_status_label`
  - `cancellation_pending` — true while finance has not decided
  - `can_request_cancellation` — false while pending/blocked

Finance decides the request:

- `POST /admin/finance/pre-invoices/cancellation-requests/{request}/approve`
  - requires `cancellation_penalty` (numeric, `>= 0`)
  - optional `cancellation_notes` (non-empty string when sent; stored on the
    cancellation request and returned in `cancellation_request.cancellation_notes`)
  - cancels the invoice, releases capacity, and credits the refund to the wallet
- `POST /admin/finance/pre-invoices/cancellation-requests/{request}/reject`
  - marks the request `rejected`; the invoice stays unchanged and sales can
    submit a new cancellation request.

Refund rule:

```text
refundable_paid = paid, non-coupon, non-credit payments
refund = max(0, refundable_paid - cancellation_penalty)
```

If `payable < cancellation_penalty`, no wallet refund is created and
`cancellation_penalty - refundable_paid` becomes the customer's cancellation debt.

On cancellation, used coupons become `cancelled` (unusable, budget recharged) and
all non-cancelled/non-rejected credits + their credit payments become `cancelled`.

A pre-invoice cancelled **before conversion** frees the lead's one-time code
(lead returns to `funnel_3`, `pre_invoice_created_at` cleared), so the code
can be used again. A converted invoice keeps the lead `cancelled`. In both
cases the active assignment SLA is reset for the new stage: `funnel_3` resets
the timer (no deadline until attendance unless fast-track; `funnel_3` deadline
for fast-track) and `cancelled` clears `deadline`/`sla_minutes`; both clear
`leads.sla_expired_at`.

Sales SLA expiry in `funnel_4` auto-cancels the active pre-invoice through the
same `pre_invoice` auto-cancel path (zero penalty, system reason «انقضای مهلت
SLA», context `pre_invoice`) and then moves the lead to `cold_pool` with
`cold_pool_source = sales`. If the auto-cancel is blocked (pending payment,
payment decision required, or pending cancellation request), the lead stays in
`funnel_4` with `leads.sla_expired_at` set and retries on later `leads:sla`
runs. While `leads.sla_expired_at` is set or the lead is in
`cold_pool`/`death_pool`, pre-invoice write endpoints are blocked with `422` on
`lead`.

Full policy and all side effects are documented in
[`flows/27-invoice-cancellation.md`](flows/27-invoice-cancellation.md).

### 9.4 Commitment form (PDF)

`GET /admin/pre-invoices/{invoice}/commitment-form`

Returns the «فرم تعهد سفارش» as a printable **PDF** (`Content-Type: application/pdf`,
`Content-Disposition: inline`). The admin prints it, signs it, and re-uploads the
signed copy via §9.2.

The form contains: company specs, order items, payment terms, and totals. It is
generated server-side (mPDF + the YekanBakh font, so Persian/RTL renders correctly).

### 9.4b Pre-invoice / invoice PDF

`GET /admin/pre-invoices/{invoice}/pdf`

Returns a downloadable **PDF** (`Content-Type: application/pdf`,
`Content-Disposition: attachment`).

- Title is derived from the conversion state:
  - `pre_invoice` → **پیش فاکتور**
  - converted invoice → **فاکتور فروش**
- Contains customer/order info, item table, totals, payments, notes, and
  signature area.
- Uses the shared YekanBakh font configuration (Persian/RTL uses the Fanum
  family; English/LTR uses the non-Fanum family).

### 9.5 Company bank accounts

`GET /admin/pre-invoices/bank-accounts`

Config-driven list for the payment "destination bank" select (extend in
`config/bank_accounts.php`).

```json
{
  "data": {
    "bank_accounts": [
      { "id": "mellat-ara", "bank": "بانک ملت", "title": "حساب شرکت آراهنر", "number": "0000000000", "label": "بانک ملت - حساب شرکت آراهنر" }
    ]
  }
}
```

- Send the chosen `id` as `bank_account_id` on a payment; the backend stores it and
  resolves `bank_name` to `label`.

### 9.6 Coupons

Coupons can be applied **at checkout** via `coupon_codes[]` on preview/create.
The discount is applied after tax and reduces `total`; creation marks the
coupons `used` and links them to the invoice.

A coupon can also be linked to an existing order via
`POST /admin/coupons/{coupon}/use` with `{ "invoice_id": 31, "customer_id": 4 }`.
That path records the discount but does **not** change `invoices.total`.
Multiple coupons may be applied to one order. See `docs/coupons.md`.

## 10. Show

`GET /admin/pre-invoices/{invoice}` → same `data.invoice` shape as §9, plus a
sale-side `tracking` block:

```json
"tracking": {
  "sla_uploaded": true,
  "customer_approved": true,
  "paid_amount": 50000000,
  "coupon_discount_amount": 0,
  "conversion_base_amount": 50000000,
  "paid_percent": 60,
  "threshold_percent": 70,
  "finance_approved": false
}
```

- `sla_uploaded` = an SLA file is attached; `customer_approved` = the flag is set.
- `paid_amount` / `paid_percent` = total paid payments and its share of `conversion_base_amount` (total - coupons).
- `threshold_percent` = the conversion threshold (default 70). Conversion uses the rounded `paid_percent`, so exactly `70.00%` converts.
- `finance_approved` = the invoice has passed the pre-invoice phase (`is_invoice`).

### 10.0 Detailed stages (`stages[]`)

The detail response carries the same **five** checklist steps the sales page
already renders (`created`, `sla`, `payment`, `finance`, `settlement`). Each row
has `key`, `label`, `state`, `state_label`, `next_action`, `next_action_label`,
`can_act`, `blocked_reason`. The `payment` row additionally has `payments_count`;
the `settlement` row additionally has `remaining_amount`.

The payment step (`payment`) is percentage-driven by `paid_percent`:

| Condition | `state` | `state_label` | `can_act` |
|---|---|---|---|
| no payment added | `pending` | در انتظار پرداخت | true |
| only rejected payments (no active) | `payment_rejected` | پرداخت رد شده | true |
| payment added, 0% paid | `awaiting_receipt_upload` | در انتظار بارگذاری | false |
| 0% < paid < 70% | `awaiting_upload_completion` | در انتظار تکمیل بارگذاری | true |
| paid ≥ 70% | `done` | انجام شده | true |

Coupon payments are a discount, not a registered payment: they are excluded from
`has_registered_payment` and from the conversion paid amount. A coupon-only
order therefore stays at `pending` / `add_payment` until a real payment is
registered.

`payments_count` (payment row only) = active (`pending` or `paid`) payments that
are neither coupons nor credits. Use it for the stage badge.

The finance step (`finance`) waits for finance once the paid share reaches the
threshold:

| Condition | `state` | `state_label` | `can_act` |
|---|---|---|---|
| paid < 70% | `pending` | در انتظار پرداخت | false |
| paid ≥ 70%, not approved | `awaiting_finance_approval` | در انتظار تایید مالی | false |
| converted to invoice | `done` | انجام شده | true |

The settlement step (`settlement`) tracks the **100% collection** of the order:

| Condition | `state` | `state_label` | `can_act` |
|---|---|---|---|
| `status = cancelled` (checked first) | `cancelled` | لغو شده | false (`blocked_reason = "سفارش لغو شده است."`) |
| `remaining_amount = 0` | `done` | تسویه شده | false |
| `remaining_amount > 0`, not converted (`is_invoice = false`) | `pending` | در انتظار تسویه | false (`blocked_reason = "پس از تایید مالی"`) |
| `remaining_amount > 0`, converted (`is_invoice = true`) | `pending` | در انتظار تسویه | true (`next_action = "add_payment"`) |

- A cancelled order always shows `cancelled` (even when `remaining_amount = 0`);
  it is never `done`/`pending`. The row is kept so the checklist stays 5 rows.
- `remaining_amount` = `conversion_base_amount - conversion_paid_amount`, clamped
  to `≥ 0` (the same value as the list card's `remaining_amount`). It is still
  returned for a cancelled row.
- `next_action` is `add_payment` / `next_action_label` `ثبت پرداخت` only when
  `can_act = true`; otherwise both are `null`.
- `stages_progress.total` is `5`; `stages_progress.done` counts every row whose
  `state = "done"` (including `settlement` when fully paid). A cancelled
  settlement row is not counted.

- **Frontend gating:** enable the stage button only when `can_act = true`
  (`pending`, `payment_rejected`, or `awaiting_upload_completion`); otherwise
  disable it.
- `created` is always done; `sla` is done when `sla_uploaded` (fallback
  `customer_approved`); `finance` is done when `finance_approved` (fallback
  `is_invoice`); `settlement` is done when `remaining_amount = 0`.
- See `docs/flows/19-pre-invoice-to-invoice.md` §1.1 for the full row shape.

### 10.1 Control-center list

`GET /admin/pre-invoices?type=&stage=&search=&per_page=15`

One card per order (pre-invoice/invoice), with stage filters and per-stage counts.

| Query | Notes |
|---|---|
| `type` | `pre_invoice` \| `invoice` \| omitted = all |
| `stage` | `all` \| `customer_approved` \| `receipt_registered` \| `payment_rejected` \| `finance_approved` \| `ready_for_operations` \| `expired` (default `all`) |
| `settlement_status` | `all` \| `pending` \| `settled` (default `all`). `pending` = `remaining_amount > 0`; `settled` = `remaining_amount = 0`. **Both exclude `status = cancelled`** (a cancelled order is neither awaiting settlement nor settled). ANDed with `type`, `stage`, `search`. |
| `search` | `pre_invoice_code` / customer `legal_name` |
| `per_page` | default 15 |

**`type` separates the two pages:**

| `type` | Scope | Stage pills |
|---|---|---|
| `pre_invoice` | `status = pre_invoice` **or** cancelled before finance approval (no production/design/supply records) | `all`, `customer_approved`, `receipt_registered`, `payment_rejected`, `expired`, `cancelled` |
| `invoice` | `status ∈ finance_approved, supply, production, ready_for_delivery, completed` **or** cancelled after finance approval (has production/design/supply records) | `all`, `finance_approved`, `supply`, `design`, `production`, `ready_for_delivery`, `completed`, `cancelled` |
| omitted | everything | the full list (below) |

`meta.type` echoes the filter and `meta.stages` is scoped to it. `meta.stages`
also respects `search` and `settlement_status`, so the stage pills match the
filtered list.

```json
{
  "data": [
    {
      "id": 31, "order_number": 31, "pre_invoice_code": "12345",
      "status": "pre_invoice", "status_label": "پیش‌فاکتور", "is_invoice": false,
      "stage": "customer_approved", "stage_label": "تایید مشتری",
      "cancellation_status": null, "cancellation_status_label": null, "cancellation_pending": false,
      "rejection_reason_id": null, "rejection_reason_title": null, "rejection_notes": null,
      "customer_approved": true,
      "paid_amount": 50000000, "total": 167860000, "remaining_amount": 117860000, "expired": false,
      "valid_until": "1405/08/01 13:05",
      "issued_at": "1405/07/28 13:05",
      "customer": { "id": 4, "legal_name": "شرکت درجی کالا" },
      "items": [
        { "id": 51, "type": "pre_invoice", "bundle_id": 7,
          "bundle": { "id": 7, "name": "پک شب یلدا", "slug": "yalda-pack", "bundle_type": "odm",
                      "featured_image": "https://...", "description": "..." },
          "quantity": 100, "unit_price": 1400000, "line_total": 140000000,
          "delivery_timing": "vip", "delivery_timing_label": "ویژه", "delivery_date": "1405/08/15" }
      ]
    }
  ],
  "meta": { "current_page": 1, "last_page": 1, "per_page": 15, "total": 5, "from": 1, "to": 5,
            "stages": { "all": 5, "customer_approved": 1, "receipt_registered": 1,
                        "payment_rejected": 0, "finance_approved": 2, "ready_for_operations": 1, "expired": 3 } }
}
```

**Stage filters** (all exclude `cancelled` except `all` and `cancelled`):

| Pill | Key | Condition |
|---|---|---|
| همه | `all` | every order in the `type` scope (including cancelled) |
| تایید مشتری | `customer_approved` | `customer_approved = true` |
| ثبت فیش | `receipt_registered` | Σ(non-rejected payments) < `total × threshold` (70%), excluding orders whose only payments are rejected |
| پرداخت رد شده | `payment_rejected` | has a `rejected` payment and no `paid`/`pending` payment |
| تایید مالی | `finance_approved` | `status = finance_approved` |
| آماده عملیات | `ready_for_operations` | `status = supply` |
| تامین | `supply` | `status = supply` |
| طراحی | `design` | `status = supply` and `design_done = false` |
| تولید | `production` | `status = production` |
| آماده تحویل | `ready_for_delivery` | `status = ready_for_delivery` |
| تحویل شده | `completed` | `status = completed` |
| لغو شده | `cancelled` | `status = cancelled` |
| مقضی شده | `expired` | `valid_until < now`, not completed/cancelled |

- **Card header pill** = `stage` / `stage_label` (server-derived, the furthest stage
  reached): `pre_invoice` → `customer_approved` (SLA) → `receipt_registered` (an
  active payment exists) → `payment_rejected` (only rejected payments remain; the
  sale must add a new payment) → `finance_approved` → `supply` → `production` →
  `ready_for_delivery` → `completed`. It is **not** `status_label` (a `pre_invoice`
  with an SLA shows `customer_approved`).
- `supply_done` / `design_done` are the operations-phase flags (parallel); the status
  advances `supply → production` when both are set, and `production → ready_for_delivery`
  when all production batches complete (see §10.2).
- `customer_approved`, `paid_amount` (Σ paid), `total`, `remaining_amount`, and
  `expired` are included so the frontend can render the pill/progress without
  extra calls.
- `remaining_amount` (integer, Rial) = `conversion_base_amount - conversion_paid_amount`
  = `total - coupon_discount_amount - conversion_paid_amount` (same as the payment
  page). It is computed per card; it is not the stored `invoices.remaining_amount`
  column (which stays `0`).
- `type` on an item is derived from the parent: `invoice` when `is_invoice`, else `pre_invoice`.
- `valid_until` = `issued_at + pre_invoice_validity_hours` (default 72h, `config/pricing.php`).

### 10.2 Operations stage (auto-advanced)

The operations pipeline is a **stored** status (not derived on read). A single
`SyncInvoiceStageAction` advances it from the underlying state:

| From | To | When |
|---|---|---|
| `supply` | `production` | `supply_done` (warehouse approval); `design_done` does not block |
| `production` | `ready_for_delivery` | all production batches are `completed` |

- `supply_done` is set automatically when **all** of the invoice's supply orders are delivered.
- `design_done` is a flag set by the design module (not built yet); it does not
  block the invoice status.
- `ready_for_delivery → completed` and `→ cancelled` are advanced via the status endpoint.

## 11. Totals formula (server, rial)

```
line_total        = unit_price × quantity
items_subtotal    = Σ line_total
vip_amount        = Σ(line_total of VIP lines) × vip_delivery_rate      (5%)
sale_method_amount= items_subtotal × sale_method_rate
pre_tax_total     = items_subtotal + vip_amount + sale_method_amount
tax_amount        = pre_tax_total x pre_invoice_tax_rate                 (10%)
gross_total       = pre_tax_total + tax_amount
discount_amount   = Σ applied coupon amounts (after tax)
total             = gross_total - discount_amount
advance_amount    = 0   (payments are added after creation)
remaining_amount  = 0
```

Rates live in `config/pricing.php` (`pre_invoice_tax_rate`, `vip_delivery_rate`,
`sale_method_rates`). `sale_method_rates` is editable in app settings as a list
of `{ key, label, rate }` rows (flow 29 §6); `GET /admin/pre-invoices/sale-methods`
returns the configured list. `advance_payment_rate` is no longer used by
creation; the admin adds payments after the order exists (§9.1).

## 12. Enums

| Field | Values |
|---|---|
| `delivery_method` | `ship_to_address`, `customer_pickup` |
| `delivery_mode` | `consolidated`, `split` |
| `delivery_timing` | `normal`, `vip` |
| `sale_method` | configured keys from `pricing.sale_method_rates` (default: `online` 4%, `broker` 8%, `internal` 10%) |
| `payment_mode` (read) | always `full` on create; kept for backward compatibility |
| `payments[].method` | `cash`, `bank_transfer`, `check`, `wallet` (add-payment only) |
| `payments[].role` | `advance`, `settlement` (optional on add-payment; defaults to `settlement`) |
| `status` (read) | `pre_invoice`, `finance_approved`, `supply`, `production`, `ready_for_delivery`, `completed`, `cancelled` |
| `customer_approved` (read) | boolean flag — customer approval (set by the sales SLA upload) |

## 13. Errors

| HTTP | When |
|---|---|
| 401 | Missing/invalid admin token |
| 403 | Missing the matching sales pre-invoice/invoice permission (or `sales.shop.manage` for checkout; `sales.shop.view` for preview) |
| 404 | `pre_invoice_code` not found (resolve lead) |
| 422 | Validation, plus business rules: unknown code, lead not at `invoice` stage, lead already invoiced, quantity below required MOQ, missing sale price, `delivery_date` before `earliest_date`, invalid/inactive coupon code, insufficient wallet balance, or wallet amount above the remaining payable amount |

## 14. Dates (Jalali)

Dates are **Jalali on the wire and Gregorian in the database**. You send and
receive Jalali (`1405/07/28`); the backend converts centrally — the frontend
never does calendar math.

| Direction | Field(s) | Format |
|---|---|---|
| **Send** | `items[].delivery_date`, `requested_products[].bundle_needed_date`, `customer_site_suggested_date`, `payments[].due_date`, `payments[].check_due_date` | Jalali date `1405/07/28` |
| **Receive (date)** | `delivery_date`, `bundle_needed_date`, `customer_site_suggested_date`, `due_date`, `check_due_date`, `earliest_date`, `expiration_date` | Jalali date `1405/07/28` |
| **Receive (datetime)** | `price_ttl`, `deadline`, `follow_up_at`, `last_price_updated_at`, `paused_at` | Jalali datetime `1405/07/28 13:05` |
| **Display-only** | `created_at`, `updated_at`, `issued_at`, `paid_at` | Jalali display string (`۱۳ دقیقه پیش` or `1405/07/28 13:05`) |

Notes:
- Send the date exactly as the picker gives it (`1405/07/28`). Zero-padded is
  safest, but non-padded (`1405/7/8`) is accepted.
- Gregorian/ISO input is still tolerated for backwards compatibility, but the
  contract is Jalali.
- Timezone: datetime values are interpreted as **Tehran** local time. A Jalali
  date has no time component and is not shifted.
- Do not format/parse dates in the frontend; just echo what the API returns and
  post what the user picked.

## 15. Finance approval (پرداخت)

The finance department reviews a pre-invoice's payments and approves/rejects each
one. These endpoints live under `/admin/finance/pre-invoices`, use the
`admin-api` guard, and are gated by `finance.pre-invoices.view` (read) /
`finance.pre-invoices.manage` (write) — **separate** from the sales
`sales.pre-invoices.*` / `sales.invoices.*` permissions.

### 15.1 Listing — one row per payment

`GET /admin/finance/pre-invoices`

| Query | Notes |
|---|---|
| `status` | **payment** status: `pending` \| `paid` \| `rejected` \| `bounced` \| `overdue` \| `cancelled` |
| `invoice_status` | **invoice** status: `pre_invoice` \| `finance_approved` \| `supply` \| ... |
| `per_page` | default 15 |

> Cancelled payments (from invoice cancellation) are dead: they are excluded from
> the active queue and metrics unless `status=cancelled` is sent explicitly.

The listing is **payment-centric**: an order with 5 payments appears as 5 rows,
each carrying its order context. `coupon` payments are **excluded** from the
listing and from the detail's `payments[]` array — they are a discount, not a
finance approval item. The coupon amount is still reported as
`coupon_discount_amount`.

```json
{
  "data": [
    {
      "id": 62,
      "order_number": 31,
      "pre_invoice_code": "12345",
      "customer": { "id": 4, "legal_name": "شرکت درجی کالا" },
      "current_payment": 100716000,
      "total_paid": 67144000,
      "status": "pending",
      "status_label": "در انتظار",
      "invoice_status": "pre_invoice",
      "invoice_status_label": "پیش‌فاکتور",
      "created_at": "1405/07/28 13:05"
    }
  ],
  "links": { "...": "..." },
  "meta": { "current_page": 1, "last_page": 1, "per_page": 15, "total": 2, "from": 1, "to": 2 }
}
```

| Field | Meaning |
|---|---|
| `id` | the **payment** row id (used by approve/reject) |
| `order_number` | the **invoice** id (same across that order's payment rows) |
| `pre_invoice_code` | the order's one-time code |
| `customer` | `{ id, legal_name }` snapshot |
| `current_payment` | this payment row's amount |
| `total_paid` | the order's total paid (Σ its `paid` payments) |
| `status` / `status_label` | this payment's status |
| `invoice_status` / `invoice_status_label` | the parent invoice's status |

### 15.2 Detail

`GET /admin/finance/pre-invoices/{invoice}` → `{ "data": { "invoice": { ... } } }`

Returns the standard pre-invoice shape (§10) **plus** the finance extras:

| Field | Meaning |
|---|---|
| `order_name` | joined bundle names of the items (e.g. «پک یلدا، پک نوروز») |
| `customer_approved` | boolean flag — customer approval (set by the sales SLA upload) |
| `paid_amount` | total of the invoice's `paid` payments |
| `coupon_discount_amount` | total paid coupon payments (excluded from conversion) |
| `conversion_base_amount` | `total - coupon_discount_amount` |
| `paid_percent` | `conversion_paid_amount / conversion_base_amount x 100` (0-100) |
| `remaining_amount` | `conversion_base_amount - conversion_paid_amount` (the actual unpaid balance) |
| `invoice_threshold_percent` | the conversion threshold (0–100, default 70) |
| `current_payment` | amount of the pending payment awaiting approval, else `null` |
| `payments[].receipt_url` | URL of the payment's receipt file, else `null` |
| `payments[].rejection_reason_id` / `rejection_reason_title` / `rejection_notes` | rejection details (set on reject) |
| `payments[].rejected_at` / `rejected_by` | rejection timestamp and admin id |

> `remaining_amount` here is **conversion_base_amount - conversion_paid_amount** (the finance meaning). The sales
> show/create endpoints keep their own `remaining_amount`, which is `0` because
> payments are added after creation.

### 15.3 Approve / reject a payment

Both require `finance.pre-invoices.manage` and only work on a **pending** payment
that belongs to the invoice.

`POST /admin/finance/pre-invoices/{invoice}/payments/{payment}/approve` — no body.

- Marks the payment `paid` (`paid_at = now()`).
- If the invoice's `customer_approved` flag is **true** and the paid share reaches
  `invoice_threshold_percent` (default 70%), the invoice advances to
  `finance_approved` (which commits production). Otherwise the invoice status is
  unchanged.

`POST /admin/finance/pre-invoices/{invoice}/payments/{payment}/reject`

```json
{ "rejection_reason_id": 12, "rejection_notes": "توضیح اختیاری" }
```

- `rejection_reason_id` — **required**; must be a `rejection_reasons` row with
  `context = "payment"` (fetch them from `GET /admin/rejection-reasons?context=payment`).
- `rejection_notes` — optional.
- Marks the payment `rejected` and stores the reason title, notes, `rejected_at`,
  and `rejected_by`.
- **A rejected payment is dead:** it no longer counts as a registered payment,
  does not count toward the conversion threshold, and cannot be approved again.
  The invoice stays `pre_invoice`.
- The sales card moves to the `payment_rejected` stage and the payment checklist
  step exposes `next_action = add_payment`; the sale must register a **new**
  payment. The rejected row stays in `payments[]` for audit (status `rejected`
  plus the reason fields).

Both return `{ "data": { "invoice": { ... } } }` (the §15.2 shape).

### 15.4 Approve / reject the invoice as a whole

Use these to approve/reject the **pre-invoice as a whole**, independent of the
individual payment approvals in §15.3.

`POST /admin/finance/pre-invoices/{invoice}/approve` — no body.

- Requires `finance.pre-invoices.manage`.
- Only a `pre_invoice` can be approved.
- Requires `customer_approved = true` **and** the paid share ≥
  `invoice_threshold_percent` (default 70%), else `422`.
- Converts the invoice to `finance_approved` (which commits production).

`POST /admin/finance/pre-invoices/{invoice}/reject`

```json
{ "rejection_reason_id": 12, "rejection_notes": "توضیح اختیاری" }
```

- `rejection_reason_id` — **required**; must be a `rejection_reasons` row with
  `context = "pre_invoice"`.
- Records `rejection_reason_id` / `rejection_reason_title` / `rejection_notes` on the
  invoice; the status stays `pre_invoice` so sales can fix and resubmit.

Both return `{ "data": { "invoice": { ... } } }` (the §15.2 shape).

