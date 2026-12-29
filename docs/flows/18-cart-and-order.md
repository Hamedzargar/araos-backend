# 18 — Cart & Order (pre-invoice)

- Flow ID: `sales.cart-and-order`
- Status: canonical
- Audience: Admin frontend
- Base path: `/admin/pre-invoices`
- Auth: `auth:admin-api`
- Permissions: `sales.pre-invoices.manage`, `sales.pre-invoices.manage.own`, `sales.shop.manage`, `sales.shop.view` (preview only)

## Purpose

The sales admin builds a cart of bundles, configures each line's options,
previews live pricing / MOQ / supplier capacity / earliest delivery, resolves the
lead from its one-time `pre_invoice_code`, and creates the pre-invoice.

Payments are **not** part of creation. The order is created first; payments and
the signed SLA are added afterwards (§5).

## Rules

- `sales.shop.manage` can use the checkout endpoints (`lead`, `bank-accounts`,
  `sale-methods`, `preview`, `store`); `sales.pre-invoices.manage.own` can also
  use them. `sales.shop.view` can use `sale-methods` and `preview` only.
- One lead ↔ one **active** pre-invoice. A pre-invoice cancelled before
  conversion frees the code for reuse.
- `pre_invoice_code` is the only way to create a pre-invoice. It is entered at
  checkout and locked afterwards.
- The customer and person (`customer_user`) are **snapshotted** from the lead and
  are readonly on the document.
- A cart line = one bundle + `quantity` + `delivery_timing` + `selections`.
- Selections:
  - `alternatives[]` — chosen product for a `change_type = alternative` BOM node.
  - `custom_design[]` — `needed` yes/no for a `change_type = custom_design` node.
  - `branding[]` — `needed` yes/no for every `bundle_brandings` row.
- `custom_design` never changes the price; it only raises the required MOQ.
- Branding **does** change the price (only `needed = true` rows count).
- Preview is live and non-persistent.
- `coupon_codes[]` (optional) are validated at preview and applied at creation;
  the discount is applied **before tax** and reduces `total`.
- `wallet_amount` (optional) is applied **after the total**; creation debits the
  wallet and creates a `paid` wallet payment in the same transaction.
- Creation does **not** create a cash/bank/check payment or receipt.
  `payment_mode` is no longer sent; the server stores `full` for backward
  compatibility and `advance_amount` / `remaining_amount` are `0`.
- Cash/bank/check payments are added after creation. `method = wallet` on
  add-payment also debits the wallet immediately and records a `paid` payment
  (it reduces the remaining amount, not `total`).
- `delivery_date` must be **≥** `earliest_date`.
- Block checkout when any line has `below_moq`, `missing_pricing`,
  `exceeds_capacity`, `missing_lead_time`, `missing_process_time`, or
  `over_horizon`.

## 1. Read the bundle for cart options

`GET /admin/bundles/{bundle}`

The response includes `bundle.bom` (nested tree) and `bundle.brandings`. Walk the
tree recursively (`bom[].children[]`) and read each node's `change_type`:

| Node | Frontend must |
|---|---|
| `change_type = "alternative"` | Let the user pick the node's `product_id` (default) **or** one of `alternatives[].product_id` |
| `change_type = "custom_design"` | Ask **needed** yes/no |
| `change_type = null` | Nothing — always included |

Plus: for **every** row in `brandings`, ask **needed** yes/no.

The same choices are sent in each cart item under `selections` (§2 / §4).

## 2. Preview the cart

### Sale methods

`GET /admin/pre-invoices/sale-methods`

Returns the configured sale methods for the checkout select. The list is
editable in app settings (`pricing.sale_method_rates`, flow 29 §6); rows can be
added, removed, renamed, and re-rated.

```json
{
  "data": {
    "sale_methods": [
      { "key": "online", "label": "اینترنتی", "rate": 0.04 },
      { "key": "broker", "label": "واسطه", "rate": 0.08 },
      { "key": "internal", "label": "داخلی", "rate": 0.10 }
    ]
  }
}
```

### Preview

`POST /admin/pre-invoices/preview`

Request (one entry per cart line, same shape as create `items`). `sale_method` is
**optional** — send it once the user has chosen it at checkout to get the full
totals breakdown. It must be one of the keys returned by
`GET /admin/pre-invoices/sale-methods`:

```json
{
  "sale_method": "online",
  "coupon_codes": ["CP-1"],
  "wallet_amount": 30000000,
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

`coupon_codes` is optional; each code must be an `unused` coupon with an
`active` budget. The preview validates them but does not consume them.

Response `200`:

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
        "extra_fees_percent": 10,
        "extra_fees_amount": 127272.73,
        "required_moq": 100,
        "below_moq": false,
        "missing_pricing": false,
        "exceeds_capacity": false,
        "capacity_shortfalls": [],
        "missing_lead_time": false,
        "normal_days": 7,
        "vip_days": 3,
        "missing_process_time": false,
        "material_ready_date": "1405/08/01",
        "production_ready_date": "1405/08/05",
        "earliest_date": "1405/08/05",
        "over_horizon": false,
        "unavailable_reason": []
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
      "extra_fees_amount": 12727273,
      "total": 167860000,
      "remaining_after_coupons": 162860000,
      "wallet_amount": 30000000,
      "remaining_after_wallet": 132860000,
      "advance_amount": 0,
      "remaining_amount": 0,
      "complete": true
    }
  }
}
```

### Per-line flags

| Field | Meaning |
|---|---|
| `unit_price` / `line_total` | Selection-aware price (rial). |
| `extra_fees_percent` | The bundle's `extra_fees` percentage. |
| `extra_fees_amount` | Service-cost portion of `unit_price` (per unit); already included in `unit_price`. |
| `required_moq` | MOQ after selections (`level_one` → `level_two` for an alternative → `level_three` for custom design). |
| `below_moq` | `quantity < required_moq`. |
| `missing_pricing` | At least one included product has no sale price. |
| `exceeds_capacity` | A supplier capacity shortfall **or** no lead-time tier covers the quantity. |
| `capacity_shortfalls[]` | `{ product_id, product_name, required, available }` per short product. |
| `missing_lead_time` | No supplier tier supports the quantity. |
| `missing_process_time` | The bundle has no `assemble_time`. |
| `material_ready_date` | `today + supply lead time` (today when the product's destination warehouse covers it); `null` when `exceeds_capacity`. |
| `production_ready_date` | When production capacity is available; `null` when unschedulable. |
| `earliest_date` | `production_ready_date`; `null` when unschedulable. |
| `over_horizon` | Production cannot finish within `production.horizon_days`. |
| `unavailable_reason[]` | Human-readable reasons, one per issue: missing pricing, missing process time, MOQ, supplier capacity shortfall, supplier max tier, missing quote/supplier, missing lead time, production slots/capacity. Capacity and supply reasons name the product. Empty when a date was produced. |

Example:

```json
[
  "ظرفیت تامین کالای ایکس 260 عدد باقی مانده است.",
  "ظرفیت تامین کالای ایگرگ 400 عدد باقی مانده است.",
  "حداکثر تامین کالای زد 200 عدد است.",
  "قیمت تامین کالای واو مشخص نیست.",
  "تامین‌کننده‌ای برای کالای ه انتخاب نشده است.",
  "زمان تامین کالای ح مشخص نیست.",
  "شیفت تولید در تاریخ 1405/08/26 باز نیست.",
  "ظرفیت تولید در بازه 1405/08/26 برای این سفارش کافی نیست."
]
```

### Totals

- **Cart page** (no `sale_method`): `items_subtotal`, `vip_amount` and
  `discount_amount` are filled; `sale_method_amount`, `tax_amount`, `total`,
  `remaining_after_coupons`, `wallet_amount`, `remaining_after_wallet`,
  `advance_amount`, `remaining_amount` are `null` and `complete = false`.
- **Checkout** (with `sale_method`): full breakdown, `complete = true`.
- `discount_amount` is the sum of the valid `coupon_codes`. Coupons are
  **payments**, not a discount on `total`: `total` stays gross and
  `remaining_after_coupons = total - discount_amount`.
- `wallet_amount` is applied after the coupons:
  `remaining_after_wallet = remaining_after_coupons - wallet_amount`.
- `extra_fees_amount` is the service-cost portion of the items (already included
  in `items_subtotal`); it is informational.
- `advance_amount` / `remaining_amount` are always `0`; payments are added after
  creation (§5).

### Frontend rules

Block checkout (and show a message) when any of these is set:

| Flag | Message |
|---|---|
| `below_moq` | quantity is below the required MOQ |
| `missing_pricing` | a product has no sale price |
| `exceeds_capacity` | supplier capacity exceeded (see `capacity_shortfalls`) |
| `missing_lead_time` | no supplier tier supports the quantity |
| `missing_process_time` | the bundle has no `assemble_time` |
| `over_horizon` | production slots/capacity are unavailable (see `unavailable_reason`) |

`unavailable_reason` is an array of specific reasons. When `over_horizon` is
true, `production_ready_date` / `earliest_date` are `null`.

Production slot/capacity reasons are appended even when the line already has
`exceeds_capacity` (supply failure), so the array can contain both supplier and
production reasons.

## 3. Resolve the lead

`GET /admin/pre-invoices/lead?pre_invoice_code=12345`

```json
{
  "data": {
    "lead": {
      "id": 88,
      "pre_invoice_code": "12345",
      "stage": "pre_invoice",
      "stage_label": "پیش‌فاکتور"
    },
    "customer": { "id": 4, "legal_name": "شرکت درجی کالا" },
    "customer_user": { "id": 9, "full_name": "مدیر منابع انسانی" },
    "wallet": { "balance": 0 },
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
- `wallet.balance` is the customer's current wallet balance; use it to offer
  "pay with wallet" at checkout.

## 4. Create the pre-invoice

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
  "wallet_amount": 30000000,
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

Validation:

| Field | Rules |
|---|---|
| `pre_invoice_code` | required, string, exists `leads.pre_invoice_code` |
| `legal_name` | nullable; required when the customer's `legal_name` is empty |
| `national_id` | nullable; digits only, exactly 11 digits; required when the customer's `national_id` is empty |
| `economic_code` | nullable; digits only, 1–14 digits; required when the customer's `economic_code` is empty |
| `postal_code` | nullable; digits only, exactly 10 digits; required when the customer's default address has no `postal_code` |
| `delivery_method` | required, `ship_to_address` \| `customer_pickup` |
| `delivery_address_id` | nullable, required when `delivery_method = ship_to_address`, exists `customer_addresses.id` |
| `delivery_mode` | required, `consolidated` \| `split` |
| `sale_method` | required, one of the configured sale method keys (`GET /admin/pre-invoices/sale-methods`) |
| `coupon_codes` | nullable, array of strings (max 100 each) |
| `wallet_amount` | nullable, numeric, `>= 0` |
| `notes` | nullable, string |
| `items` | required, array, min 1 |
| `items.*.bundle_id` | required, exists `bundles.id` |
| `items.*.quantity` | required, numeric, min 1 |
| `items.*.delivery_timing` | required, `normal` \| `vip` |
| `items.*.delivery_date` | nullable, Jalali date |
| `items.*.selections.*` | see §1; each id must exist |

**Funnel 3 shop data:** `legal_name`, `national_id`, `economic_code` are
persisted on the customer; `postal_code` is persisted on the customer's
**default** address (created if missing). Once set, the lead's
`shop_data_complete` becomes `true`.

Business rules (`422`):

- the code is unknown;
- the lead is not at `pre_invoice` stage;
- the lead already has an invoice;
- the lead is not linked to a customer;
- a required shop-data field is missing (`legal_name`, `national_id`,
  `economic_code`, `postal_code`) when the stored value is empty;
- a bundle is missing;
- a product has no sale price;
- `quantity < required_moq`;
- `delivery_date < earliest_date`;
- a coupon code is unknown, already used, or its budget is not active;
- `wallet_amount` exceeds the wallet balance or the invoice total.

Response `200`:

```json
{
  "data": {
    "invoice": {
      "id": 31,
      "pre_invoice_code": "12345",
      "status": "pre_invoice",
      "status_label": "پیش‌فاکتور",
      "is_invoice": false,
      "customer_approved": false,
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
      "extra_fees_amount": 12727273,
      "total": 167860000,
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
          "extra_fees_percent": 10,
          "extra_fees_amount": 127272.73,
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
      "payments": [
        { "id": 60, "role": "settlement", "role_label": "تسویه", "method": "coupon", "method_label": "کد تخفیف", "amount": 5000000, "status": "paid", "status_label": "پرداخت شده", "source": "coupon", "source_label": "کد تخفیف", "receipt_media_id": null, "receipt_url": null, "notes": "کد تخفیف: CP-1" },
        { "id": 61, "role": "settlement", "role_label": "تسویه", "method": "wallet", "method_label": "کیف پول", "amount": 30000000, "status": "paid", "status_label": "پرداخت شده", "source": "wallet", "source_label": "کیف پول", "receipt_media_id": null, "receipt_url": null }
      ],
      "tracking": {
        "sla_uploaded": false,
        "customer_approved": false,
        "paid_amount": 35000000,
        "credited_amount": 0,
        "conversion_paid_amount": 35000000,
        "paid_percent": 20.85,
        "threshold_percent": 70,
        "finance_approved": false
      }
    }
  }
}
```

- `valid_until` = `issued_at + config('pricing.pre_invoice_validity_hours')`
  (default `72` hours).
- The lead's `pre_invoice_created_at` is stamped.
- Each `coupon_codes[]` creates a `paid` coupon payment (`method = coupon`,
  `source = coupon`, `amount = coupon.amount`, `notes` = code) in the same
  transaction. The coupon is marked `used` and linked to the invoice. `total`
  stays gross.
- When `wallet_amount > 0`, a `paid` wallet payment is created in the same
  transaction (wallet debited, `source = wallet`, no receipt). Cash / bank /
  check payments are added after creation (§5).

## 5. After creation (payments live elsewhere)

Payments and the signed SLA are added to the created order:

| Method | Path | Purpose |
|---|---|---|
| POST | `/admin/pre-invoices/{invoice}/payments` | Add a payment (starts `pending`) |
| POST | `/admin/coupons/{coupon}/use` | Apply a coupon to the order |
| GET | `/admin/pre-invoices/{invoice}/commitment-form` | Commitment form PDF (print) |
| GET | `/admin/pre-invoices/{invoice}/pdf` | Download pre-invoice/invoice PDF |
| POST | `/admin/pre-invoices/{invoice}/sla` | Upload the signed SLA (`customer_approved = true`) |
| POST | `/admin/pre-invoices/{invoice}/cancel` | Request cancellation (finance approval required) |
| GET | `/admin/pre-invoices/{invoice}` | Show the order |
| GET | `/admin/pre-invoices` | Control-center list |

Add-payment payload:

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

- `amount` required, `> 0`.
- `method` required (`cash` | `bank_transfer` | `check` | `wallet`).
- `receipt_media_id` required for `cash` / `bank_transfer` / `check` (upload via
  `POST /admin/media/upload`); **not** required for `wallet`.
- `role` optional (`advance` | `settlement`); defaults to `settlement`.
- Cash / bank-transfer / check payments start `pending` and are approved/rejected
  by finance.
- `wallet` payments are **paid immediately**: the customer's wallet is debited
  and the payment reduces the remaining amount (not `total`).

### 5.1 Coupons

Coupons can be applied **at checkout** via `coupon_codes[]` (§2 / §4). A coupon
is a **payment**, not a discount on `total`: creation creates a `paid` coupon
payment (`method = coupon`, `source = coupon`, `amount = coupon.amount`,
`notes` = code) and marks the coupon `used`. `total` stays gross; the coupon
reduces the remaining amount (`remaining_after_coupons = total - discount_amount`).
A coupon can also be linked to an existing order via
`POST /admin/coupons/{coupon}/use`; that path creates a `paid` coupon payment
and leaves `invoices.total` unchanged.

1. Create the coupon (if needed):

   `POST /admin/coupons`

   ```json
   { "amount": 200000, "coupon_budget_id": 1 }
   ```

   - `code` is **system-generated** in the format `[a-z]{2}-[0-9]{5}` (e.g. `ab-12345`). It is not sent by the client.
   - `amount` required, `>= 1`; reserved from the seasonal budget.
   - `coupon_budget_id` optional; defaults to the active budget for the current
     Jalali season.

2. Apply at checkout: send the generated `coupon_codes: ["ab-12345"]` on preview/create. The
   preview validates the codes; creation marks them `used` and links them to the
   invoice.

3. Apply after creation:

   `POST /admin/coupons/{coupon}/use`

   ```json
   { "invoice_id": 31, "customer_id": 4 }
   ```

   - Only `unused` coupons can be used; the budget must still be active.
   - `customer_id` optional; defaults to the invoice customer.
   - Multiple coupons may be applied to the same order.

4. Remove an unused coupon: `DELETE /admin/coupons/{coupon}` - returns the amount
   to the seasonal budget and makes the code reusable.

See `docs/flows/17-coupons.md` for the full coupon flow and `docs/coupons.md` for
the API contract (budgets, ledger, finance views).

### 5.2 Pay with the customer wallet

Wallet can be applied **at checkout** or **after creation**.

At checkout, send `wallet_amount` on preview/create:

```json
{ "wallet_amount": 30000000 }
```

- The preview returns `wallet_amount` and `remaining_after_wallet`
  (`remaining_after_coupons - wallet_amount`).
- Creation debits the wallet and creates a `paid` wallet payment in the same
  transaction (`source = wallet`, no receipt).
- `wallet_amount` must be `<=` the wallet balance and `<=` the invoice total.

After creation, use the add-payment endpoint:

`POST /admin/pre-invoices/{invoice}/payments`

```json
{ "amount": 30000000, "method": "wallet" }
```

- The customer must have a wallet with `balance >= amount`.
- `amount` must be `<=` the invoice's remaining payable amount.
- The wallet is debited immediately and a `wallet_transactions` row of type
  `debit` is written (referencing the invoice).
- The payment is stored as `status = paid`, `source = wallet`, `method = wallet`.
- No receipt is required.
- The invoice `total` is unchanged; `paid_amount` increases and the remaining
  amount decreases.

The customer's current balance is returned by the resolve-lead endpoint
(`data.wallet.balance`). The full wallet ledger is available at
`GET /admin/customers/{customer}/wallet/transactions` (flow 14 §8).

See `docs/flows/19-pre-invoice-to-invoice.md` for the full lifecycle (SLA,
payments, finance approval, conversion, status transitions).

## Totals formula (server, rial)

```
line_total          = unit_price x quantity
items_subtotal      = Σ line_total
extra_fees_amount   = Σ(service-cost portion of unit_price x quantity)  (informational)
vip_amount          = Σ(line_total of VIP lines) x vip_delivery_rate     (5%)
sale_method_amount  = items_subtotal x sale_method_rate
pre_tax_total       = items_subtotal + vip_amount + sale_method_amount
tax_amount          = pre_tax_total x pre_invoice_tax_rate                (10%)
total               = pre_tax_total + tax_amount
discount_amount     = Σ coupon payments (does NOT change total)
remaining_after_coupons = total - discount_amount
wallet_amount       = amount paid from the wallet (after coupons)
remaining_after_wallet = remaining_after_coupons - wallet_amount
advance_amount      = 0   (payments are added after creation)
remaining_amount    = 0
```

Rates live in `config/pricing.php` (`pre_invoice_tax_rate`, `vip_delivery_rate`,
`sale_method_rates`). `sale_method_rates` is editable in app settings (flow 29
§6) as a list of `{ key, label, rate }` rows.

## Enums

| Field | Values |
|---|---|
| `delivery_method` | `ship_to_address`, `customer_pickup` |
| `delivery_mode` | `consolidated`, `split` |
| `delivery_timing` | `normal`, `vip` |
| `sale_method` | configured keys from `pricing.sale_method_rates` (default: `online` 4%, `broker` 8%, `internal` 10%) |
| `payment_mode` (read) | always `full` on create; kept for backward compatibility |
| `payments[].method` | `cash`, `bank_transfer`, `check`, `wallet`, `coupon` |
| `payments[].role` | `advance`, `settlement` (optional on add-payment; defaults to `settlement`) |
| `status` (read) | `pre_invoice`, `finance_approved`, `supply`, `production`, `ready_for_delivery`, `completed`, `cancelled` |

## Errors

| HTTP | When |
|---|---|
| 401 | Missing/invalid admin token |
| 403 | Missing `sales.pre-invoices.manage` / `sales.pre-invoices.manage.own` / `sales.shop.manage` (or `sales.shop.view` for `sale-methods` and preview) |
| 404 | `pre_invoice_code` not found (resolve lead) |
| 422 | Validation, plus the business rules in §4, invalid/inactive coupon codes, insufficient wallet balance, or wallet amount above the remaining payable amount |

## Seed data

- `ProductPricingSeeder` gives every bundle BOM/branding variation an approved
  inquiry with supply + sale prices, so seeded bundles are previewable and
  sellable.
- `DemoCatalogSeeder` creates the demo bundles (مهنا، چله نشین، آراما، شب آواز،
  پکیج ساده) with `assemble_time` and BOM/branding rules.
- `LeadSeeder` / `LeadFinalizeSeeder` leave the demo leads in `funnel_3` with
  a `lead_code` ready to create a pre-invoice.

## Current code gaps

None.

## Confirmed decisions

1. Creation does **not** create a cash/bank/check payment or receipt. Coupons
   and wallet are the only payments created at checkout: each coupon creates a
   `paid` coupon payment, and `wallet_amount > 0` debits the wallet and creates a
   `paid` wallet payment, all in the same transaction.
2. `payment_mode` is no longer sent on create; the server stores `full` and
   `advance_amount` / `remaining_amount` are `0`.
3. Preview is live and non-persistent; `sale_method` is optional.
4. `unavailable_reason` is an array of specific reasons and is empty when a date
   was produced.
5. Checkout is blocked on `below_moq`, `missing_pricing`, `exceeds_capacity`,
   `missing_lead_time`, `missing_process_time`, or `over_horizon`.
6. Coupons are applied at checkout via `coupon_codes[]`; each coupon creates a
   `paid` coupon payment and `total` stays gross. The post-create
   `POST /admin/coupons/{coupon}/use` path remains for late coupons and records
   the discount without changing `total`.
7. Wallet can be applied at checkout via `wallet_amount` (after coupons) or
   after creation via `method = wallet` on add-payment. The wallet is debited
   immediately and the payment is `paid` (it reduces the remaining amount, not
   `total`).
8. The resolve-lead response exposes `wallet.balance` so the frontend can offer
   "pay with wallet".
9. `extra_fees` stays a percentage inside `unit_price`; `extra_fees_percent` and
   `extra_fees_amount` are exposed for display only (no pricing change).
