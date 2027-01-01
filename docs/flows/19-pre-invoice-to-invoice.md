# 19 — Pre-invoice → Invoice (payments, SLA, finance)

- Flow ID: `sales.pre-invoice-to-invoice`
- Status: canonical
- Audience: Admin frontend (Sales + Finance)
- Base paths: `/admin/pre-invoices`, `/admin/finance/pre-invoices`, `/admin/credits`
- Auth: `auth:admin-api`
- Permissions: `sales.pre-invoices.view`, `sales.pre-invoices.manage`, `sales.pre-invoices.manage.own`, `sales.invoices.view`, `sales.invoices.manage`, `sales.invoices.manage.own`, `sales.credits.manage`, `finance.pre-invoices.view`, `finance.pre-invoices.manage`, `finance.credits.view`, `finance.credits.manage`

## v2 — Funnel stages (implemented)

- Pre-invoice code is `leads.lead_code` (UI label: «کد پیش‌فاکتور»; was `pre_invoice_code`).
- `POST /admin/pre-invoices` requires the lead at `funnel_3` (code consumed) and moves it to `funnel_4` (label «پیش‌فاکتور»).
- From 70% paid (same finance conversion/`finance_approved` behavior as before) the pre-invoice converts; the lead moves to `funnel_5` (label «پیش‌فاکتور رسمی») only after that conversion (it stays in `funnel_4` while the invoice is still `pre_invoice`, even if 70% is paid).
- Full payment/settlement on a converted invoice moves the lead to `invoiced` (label «فاکتور رسمی»).
- Cancellation before conversion reverts the lead to `funnel_3` (code reusable); after conversion it becomes `cancelled`. After returning to `funnel_3` the lead is editable again from the sales lead detail page (the «ویرایش اطلاعات» button opens the funnel wizard), and the cancel/send-to-cold action becomes available again when a meeting is completed. In both cases the active assignment SLA is reset for the target stage (`funnel_3` timer rule / `cancelled` clears `deadline` + `sla_minutes`) and `sla_expired_at` is cleared.
- Sales SLA expiry in `funnel_4` auto-cancels the active pre-invoice (zero penalty, rejection reason «انقضای مهلت SLA», context `pre_invoice`) and moves the lead to `cold_pool` with `cold_pool_source = sales`; if cancellation is blocked (pending payment, payment decision required, or pending cancellation request) the lead stays in `funnel_4` with `sla_expired_at` set and retries on later `leads:sla` runs. While `sla_expired_at` is set or the lead is in `cold_pool`/`death_pool`, pre-invoice write endpoints are blocked with `422` on `lead`.

## Purpose

After the pre-invoice is created (flow 18), sales uploads the signed SLA, adds
payments, and finance approves them. When the customer has approved **and** the
paid share reaches the conversion threshold, the pre-invoice becomes an
**invoice** (`finance_approved`) and operations take over.

## Rules

- The pre-invoice starts at `status = pre_invoice`.
- `GET /admin/pre-invoices?type=pre_invoice` uses `sales.pre-invoices.*`;
  `?type=invoice` uses `sales.invoices.*`. `manage.own` scopes list and record
  actions to `created_by = current admin`.
- Customer approval is a **flag** (`customer_approved`), set by the signed SLA
  upload — not a status.
- Payments:
  - `cash` / `bank_transfer` / `check` → `pending`, approved/rejected by finance.
  - `wallet` → `paid` immediately (wallet debited).
  - `coupon` → `paid` immediately (created at checkout, flow 18).
  - `credit` → request → finance approve → consume (creates a `paid` payment).
- Conversion requires **both**:
  1. `customer_approved = true`, and
  2. `conversionPaidAmount / conversionBaseAmount >= config('pricing.invoice_conversion_threshold')`
     (default `0.70`).
  The comparison uses the rounded `paid_percent` (2 decimals), so exactly
  `70.00%` converts.
- `conversionBaseAmount` = `total - couponDiscountAmount`. Coupons are a discount,
  so they reduce the base and are **not** counted as paid.
- `conversionPaidAmount` = paid non-credit, non-coupon payments + consumed/paid
  credits (`consumed`, `paid`). An `approved` but not-yet-consumed credit does
  **not** count.
- The 70% threshold is only for conversion. Delivery to the customer is the
  **only** step that requires **100% payment** (`remaining_amount = 0`); see
  `23-delivery.md`.
- On conversion to `finance_approved`:
  - production is scheduled (capacity + supply orders),
  - design projects are created,
  - the lead stage becomes `invoiced`.
- Status pipeline: `pre_invoice → finance_approved → supply → production →
  ready_for_delivery → completed` (+ `cancelled`).
- Cancellation is a **finance-approved request**: sales requests it, finance
  approves/rejects. On approval the invoice is cancelled, capacity is released,
  and finance-verified paid payments are refunded to the wallet.

## 1. Read the pre-invoice

`GET /admin/pre-invoices/{invoice}`

The response includes a sale-side `tracking` block:

```json
"tracking": {
  "sla_uploaded": false,
  "customer_approved": false,
  "paid_amount": 0,
  "credited_amount": 0,
  "coupon_discount_amount": 0,
  "conversion_base_amount": 0,
  "conversion_paid_amount": 0,
  "paid_percent": 0,
  "threshold_percent": 70,
  "finance_approved": false
}
```

- `paid_amount` = Σ `paid` payments.
- `credited_amount` = Σ consumed/paid credits.
- `coupon_discount_amount` = paid coupon payments (excluded from conversion).
- `conversion_base_amount` = `total - coupon_discount_amount`.
- `conversion_paid_amount` = paid non-credit, non-coupon payments + consumed/paid credits.
- `paid_percent` = `conversion_paid_amount / conversion_base_amount x 100`.
- `threshold_percent` = conversion threshold (default `70`).
- `finance_approved` = the invoice has passed the pre-invoice phase.

### 1.1 Detailed stages (`stages[]`)

The detail response carries the same **five** checklist steps the sales page
already renders (`created`, `sla`, `payment`, `finance`, `settlement`). Each row
adds the derived `state`/`state_label` and the single allowed `next_action`:

```json
"stages": [
  { "key": "created", "label": "ثبت پیش‌فاکتور", "state": "done", "state_label": "انجام شده", "next_action": "view_document", "next_action_label": "مشاهده", "can_act": true, "blocked_reason": null },
  { "key": "sla", "label": "بارگذاری SLA توسط مشتری", "state": "pending", "state_label": "در انتظار تایید مشتری", "next_action": "upload_sla", "next_action_label": "بارگذاری SLA", "can_act": true, "blocked_reason": null },
  { "key": "payment", "label": "ثبت پرداخت", "state": "pending", "state_label": "در انتظار پرداخت", "next_action": "add_payment", "next_action_label": "ثبت پرداخت", "can_act": true, "blocked_reason": null, "payments_count": 0 },
  { "key": "finance", "label": "تایید مالی سفارش", "state": "pending", "state_label": "در انتظار پرداخت", "next_action": "view_document", "next_action_label": "مشاهده", "can_act": false, "blocked_reason": "پرداخت به حد نصاب نرسیده است." },
  { "key": "settlement", "label": "تسویه", "state": "pending", "state_label": "در انتظار تسویه", "next_action": null, "next_action_label": null, "can_act": false, "blocked_reason": "پس از تایید مالی", "remaining_amount": 800800000 }
],
"stages_progress": { "done": 1, "total": 5 }
```

**Payment step (`payment`) is percentage-driven** (`paid_percent`):

| Condition | `state` | `state_label` | `can_act` |
|---|---|---|---|
| no payment added | `pending` | در انتظار پرداخت | true |
| only rejected payments (no active) | `payment_rejected` | پرداخت رد شده | true |
| payment added, 0% paid | `awaiting_receipt_upload` | در انتظار بارگذاری | false |
| 0% < paid < 70% | `awaiting_upload_completion` | در انتظار تکمیل بارگذاری | true |
| paid ≥ 70% | `done` | انجام شده | true |

Coupon payments are a discount, not a registered payment: they are excluded from
`has_registered_payment` and from the conversion paid amount. A coupon-only
order stays at `pending` / `add_payment` until a real payment is registered.

The `payment` stage also exposes `payments_count`: the number of **active**
(`pending` or `paid`) payments that are neither coupons nor credits. Use it for
the stage badge (e.g. `1 payment`, `2 payments`).

**Finance step (`finance`) waits for finance once the paid share reaches the
threshold:**

| Condition | `state` | `state_label` | `can_act` |
|---|---|---|---|
| paid < 70% | `pending` | در انتظار پرداخت | false |
| paid ≥ 70%, not approved | `awaiting_finance_approval` | در انتظار تایید مالی | false |
| converted to invoice | `done` | انجام شده | true |

**Settlement step (`settlement`) tracks the 100% collection of the order:**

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
  (i.e. `pending`, `payment_rejected`, or `awaiting_upload_completion`); otherwise
  disable it.
- `next_action` is the single allowed action for the row; `blocked_reason`
  explains why a row cannot advance.
- `created` is always done; `sla` is done when `sla_uploaded` (fallback
  `customer_approved`); `finance` is done when `finance_approved` (fallback
  `is_invoice`); `settlement` is done when `remaining_amount = 0`.

## 2. Upload the signed SLA (customer approval)

`POST /admin/pre-invoices/{invoice}/sla`

```json
{ "media_id": 91 }
```

- Upload the signed SLA via `POST /admin/media/upload` first.
- Sets `sla_media_id`, `sla_uploaded_at`, and `customer_approved = true`.
- Response: `{ "data": { "invoice": { ... } } }`.

The printable commitment form is available at
`GET /admin/pre-invoices/{invoice}/commitment-form` (PDF).

The downloadable pre-invoice/invoice PDF is available at
`GET /admin/pre-invoices/{invoice}/pdf`. Its title is **پیش فاکتور** while the
status is `pre_invoice` and **فاکتور فروش** after conversion.

## 3. Add a payment

`POST /admin/pre-invoices/{invoice}/payments`

```json
{
  "amount": 30000000,
  "method": "bank_transfer",
  "receipt_media_id": 91,
  "payment_date": "1405/08/01",
  "bank_account_id": "mellat-ara",
  "transfer_reference": "TR-1"
}
```

Wallet:

```json
{ "amount": 30000000, "method": "wallet" }
```

- `amount` required, `> 0`.
- `method` required (`cash` | `bank_transfer` | `check` | `wallet`).
- `receipt_media_id` required for `cash` / `bank_transfer` / `check`; not for
  `wallet`.
- `role` optional (`advance` | `settlement`); defaults to `settlement`.
- Cash / bank / check start `pending`; wallet is `paid` immediately and debits
  the wallet.
- `wallet` amount must be `<=` wallet balance and `<=` remaining payable.
- **Allowed in every status except `cancelled`**, including after conversion
  (`finance_approved`, `supply`, `production`, `ready_for_delivery`,
  `completed`), so the remaining unpaid amount can be collected. The
  `settlement` stage exposes `add_payment` for converted, non-cancelled orders
  with `remaining_amount > 0`.
- A `cancelled` invoice rejects the request with `422` (`errors.invoice`); no
  payment row is created and a `wallet` payment does not debit the wallet.

## 4. Coupons (after creation)

`POST /admin/coupons/{coupon}/use`

```json
{ "invoice_id": 31, "customer_id": 4 }
```

- Only `unused` coupons; the budget must be active.
- Creates a `paid` coupon payment; `invoices.total` is unchanged.
- Checkout coupons (flow 18) already create a `paid` coupon payment.

## 5. Credits (customer credit payment)

Credits are invoice-scoped and only available while the invoice is
`pre_invoice`. The full credit lifecycle (request → customer confirmation →
signed document → finance approve/reject → consume) is in
`docs/flows/20-credits.md`.

Summary:
- `POST /admin/pre-invoices/{invoice}/credits` — request.
- `POST /admin/credits/{credit}/customer` — customer confirmation.
- `POST /admin/credits/{credit}/document` — signed document.
- `POST /admin/finance/credits/{credit}/approve|reject` — finance decision.
- `POST /admin/credits/{credit}/consume` — creates a `paid` credit payment
  (auto-approved; the credit was already approved).
- The credit payment appears in the finance pre-invoice queue as `paid` (§6–§9).

## 6. Finance queue

`GET /admin/finance/pre-invoices`

Payment-centric: one row per payment, with its order context.

| Query | Notes |
|---|---|
| `status` | **payment status**: `pending` \| `paid` \| `rejected` \| `bounced` \| `overdue` \| `cancelled` |
| `invoice_status` | **order status**: `pre_invoice` \| `finance_approved` \| `supply` \| `production` \| `ready_for_delivery` \| `completed` \| `cancelled` |
| `per_page` | default `15` |

> Cancelled payments (from invoice cancellation) are dead: they are excluded from
> the approval queue unless `status=cancelled` is sent explicitly.

The queue includes these payment sources:
- `manual` — cash / bank / check (`pending`, needs finance approval).
- `wallet` — `paid` immediately (auto-approved).
- `credit` — `paid` on consume (auto-approved; the credit was already approved),
  so it appears here as `paid`.

`coupon` payments are **excluded** from the queue and from the detail's
`payments[]` array — they are a discount, not a finance approval item. The
coupon amount is still reported as `coupon_discount_amount` and is already
reflected in `conversion_base_amount`.

No `invoice_remaining` payment is created on conversion; the remaining amount is
tracked but not paid yet.

Row shape:

```json
{
  "id": 62,
  "order_number": 31,
  "pre_invoice_code": "12345",
  "customer": { "id": 4, "legal_name": "شرکت درجی کالا" },
  "current_payment": 100716000,
  "total_paid": 67144000,
  "source": "manual",
  "source_label": "دستی",
  "method": "check",
  "method_label": "چک",
  "status": "pending",
  "status_label": "در انتظار",
  "invoice_status": "pre_invoice",
  "invoice_status_label": "پیش‌فاکتور",
  "created_at": "1405/07/28 13:05"
}
```

## 7. Finance approve / reject a payment

`POST /admin/finance/pre-invoices/{invoice}/payments/{payment}/approve` — no body.

- Only a `pending` payment of the invoice.
- Marks it `paid` (`paid_at = now()`).
- If `customer_approved` and the paid share reaches the threshold, the invoice
  converts to `finance_approved`.

`POST /admin/finance/pre-invoices/{invoice}/payments/{payment}/reject`

```json
{ "rejection_reason_id": 12, "rejection_notes": "..." }
```

- `rejection_reason_id` must be a `payment` context reason.
- Marks the payment `rejected` and stores the reason title, notes,
  `rejected_at`, and `rejected_by`.
- **A rejected payment is dead:** it is excluded from registered/paid totals,
  cannot be approved again, and the invoice stays `pre_invoice`. The sales card
  moves to `payment_rejected` and the sale must add a **new** payment. The
  rejected row remains in `payments[]` for audit.

Both return the finance detail shape:

```json
{
  "data": {
    "invoice": {
      "order_name": "پک شب یلدا",
      "paid_amount": 50000000,
      "credited_amount": 0,
      "conversion_paid_amount": 50000000,
      "paid_percent": 29.79,
      "remaining_amount": 117860000,
      "invoice_threshold_percent": 70,
      "current_payment": null
    }
  }
}
```

## 8. Finance approve / reject the invoice as a whole

`POST /admin/finance/pre-invoices/{invoice}/approve` — no body.

- Only a `pre_invoice`.
- Requires `customer_approved = true` and paid share ≥ threshold, else `422`.
- Converts to `finance_approved`.

`POST /admin/finance/pre-invoices/{invoice}/reject`

```json
{ "rejection_reason_id": 12, "rejection_notes": "..." }
```

- `rejection_reason_id` must be a `pre_invoice` context reason.
- Records the reason; status stays `pre_invoice` so sales can fix and resubmit.

## 9. Conversion

Conversion happens automatically when a payment is approved or a credit is
consumed, if:

```
status = pre_invoice
customer_approved = true
conversionBaseAmount > 0
conversionPaidAmount / conversionBaseAmount >= invoice_conversion_threshold (0.70)
```

On conversion (`finance_approved`):

1. `ScheduleProductionAction` reserves each product's destination-warehouse
   stock for the invoice (active depot if assigned, otherwise main), creates
   supply orders **only for the stock shortfall** (into that same warehouse),
   and schedules production batches. Received supply orders stay reserved for that invoice.
2. `CreateDesignProjectsAction` creates design projects.
3. The lead stage becomes `invoiced`.

No `invoice_remaining` payment is created on conversion; the remaining amount is
tracked but not paid yet.

## 10. Operations stages

After conversion the stored status advances:

| From | To | When |
|---|---|---|
| `finance_approved` | `supply` | via the status endpoint |
| `supply` | `production` | `supply_done` (warehouse approval); `design_done` does not block |
| `production` | `ready_for_delivery` | all production batches completed |
| `ready_for_delivery` | `completed` | via the status endpoint |

`POST /admin/pre-invoices/{invoice}/status`

```json
{ "status": "supply" }
```

`finance.pre-invoices.manage` may only perform `finance_approved → supply`;
sales/invoice managers keep the full transition set. Pre-invoice detail
(`GET /admin/pre-invoices/{invoice}`) is also readable by finance
pre-invoice/credits/payments/cancellation/supply-payment permissions and sales
credits/shop permissions.

See `docs/production-warehouse.md` for supply orders, production batches, and
delivery.

## 11. Cancel

`POST /admin/pre-invoices/{invoice}/cancel`

```json
{ "rejection_reason_id": 12, "rejection_notes": "..." }
```

- `rejection_reason_id` must be a `pre_invoice` context reason.
- `pre_invoice`: cancelled immediately without finance approval (auto-approved request, lead returns to `funnel_3` and the active assignment SLA is reset for `funnel_3`, `sla_expired_at` cleared, paid amount refunded to wallet). The same auto-cancel path is used by sales SLA expiry in `funnel_4` with the system reason «انقضای مهلت SLA» (zero penalty), after which the lead is moved to the sales cold pool.
- `finance_approved` / `supply` / `production`: creates a **pending cancellation request**; the invoice is not cancelled yet.
- Allowed only in `pre_invoice`, `finance_approved`, `supply`, `production` (from `ready_for_delivery` onward it is disabled).
- Blocked with `422` while a payment is `pending`, a payment has
  `decision_required = true`, or another cancellation request is pending.
- Finance decides:
  - `POST /admin/finance/pre-invoices/cancellation-requests/{request}/approve`
    with `{ "cancellation_penalty": 300000 }` → cancels the invoice, releases
    capacity, and credits `max(0, refundable_paid - cancellation_penalty)` to
    the wallet.
  - `POST /admin/finance/pre-invoices/cancellation-requests/{request}/reject`
    → request becomes `rejected`; invoice stays unchanged and sales can request
    again.
- Only paid, non-coupon, non-credit payments are refunded to the wallet.
- Full policy: [`27-invoice-cancellation.md`](27-invoice-cancellation.md).

## Conversion math

```
total                  = items_subtotal + vip_amount + sale_method_amount + tax_amount
coupon_discount_amount = Σ paid coupon payments
conversion_base_amount = total - coupon_discount_amount
paid_amount            = Σ paid payments
credited_amount        = Σ consumed/paid credits (consumed | paid)
conversion_paid_amount = paid non-credit, non-coupon payments + credited_amount
paid_percent           = conversion_paid_amount / conversion_base_amount x 100
threshold_percent      = invoice_conversion_threshold x 100   (default 70)
remaining_amount       = conversion_base_amount - conversion_paid_amount
```

## Statuses

| Entity | Values |
|---|---|
| Invoice | `pre_invoice`, `finance_approved`, `supply`, `production`, `ready_for_delivery`, `completed`, `cancelled` |
| Payment | `pending`, `paid`, `rejected`, `bounced`, `overdue`, `cancelled` |
| Payment source | `manual`, `invoice_remaining`, `credit`, `wallet`, `coupon` |
| Payment method | `cash`, `bank_transfer`, `check`, `credit`, `wallet`, `coupon`, `undetermined` |
| Credit | `requested`, `customer_confirmed`, `signed_document_uploaded`, `approved`, `rejected`, `consumed`, `paid`, `cancelled` |

## Errors

| HTTP | When |
|---|---|
| 401 | Missing/invalid admin token |
| 403 | Missing sales/finance permission |
| 404 | Invoice/payment/credit not found |
| 422 | Invalid status transition, payment not pending, invoice not `pre_invoice`, invoice `cancelled` (add payment), customer not approved, paid share below threshold, credit not in the required status, credit due date not reached, duplicate active credit, invalid rejection reason |

## Seed data

- `ProductPricingSeeder` gives bundles approved inquiries with supply + sale
  prices.
- `LeadSeeder` / `LeadFinalizeSeeder` leave the demo leads in `funnel_3` with a
  `lead_code`.
- `CreditTest` / `FinancePreInvoiceTest` cover the credit and finance paths.

## Current code gaps

None.

## Confirmed decisions

1. Customer approval is the `customer_approved` flag set by the SLA upload.
2. Conversion requires both customer approval and the paid-share threshold.
3. `conversionPaidAmount` includes paid non-credit payments and consumed/paid
   credits; approved-only credits do not count.
4. Conversion schedules production, creates design projects, and moves the lead
   to `invoiced`. No `invoice_remaining` payment is created on conversion.
5. Cancellation requires finance approval. On approval, finance-verified paid
   payments are refunded to the wallet and capacity is released. A rejected
   cancellation request is dead; sales can request again.
