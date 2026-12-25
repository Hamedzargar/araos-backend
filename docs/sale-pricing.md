# Sale-side Pricing (قیمت‌گذاری فروش)

Frontend integration guide.

## 1. Concept

Every bundle has **two pricing layers**:

| Layer | Source | Who fills it |
|---|---|---|
| Supply price | Supplier quotes on the product's inquiry | Supply team |
| Sale price | Sale price set on the product's inquiry | Sale team |

**Dollar is the calculation source.** Rial is only a snapshot of the last price a human entered. When the dollar-to-rial rate changes, all calculations follow the dollar values; rial is re-derived for display.

Exchange rate lives in `config/pricing.php`:

```php
'dollar_to_rial' => 2800000, // hardcoded for now; a future scheduled job will refresh it
```

## 2. Flow

1. Bundle is created → an inquiry is generated for every product in the BOM.
2. Supply fills the inquiry (supplier quotes) → product supply price (rial + dollar).
3. Sale opens the product's inquiry, enters a sale price in **rial** → backend derives the dollar value and saves both on the inquiry.
4. Every bundle that uses the product is recalculated (supply price, sale price, profit margin).

## 3. Calculation rules

- **Product cost (dollar)** = the chosen (primary) supplier's `last_quoted_price_dollar`. No lowest-valid fallback.
- **Product sale price (dollar)** = inquiry `sale_price_dollar`; null until the sale team sets it.
- **Base bundle cost** = Σ(chosen supplier price × BOM quantity) over BOM rows (any depth), default products only. Optional brandings and alternatives are excluded.
- **Base bundle price** = Σ(sale price × BOM quantity) + the operations `extra_fees` percentage (applied on top). `custom_design` nodes are always included; the choice only raises MOQ.
- **Optional parts**:
  - `brandings` are optional add-ons; they are included only when selected and are not part of the base price.
  - `alternatives` replace the BOM node's default product when selected; they are not part of the base price.
- **Configured/order price** = selection-aware: selected alternative replaces the node, `custom_design` is always included, brandings are included only when `needed = true`, then `extra_fees` is applied.
- **Profit margin** = `(sale_total − cost_total) / sale_total × 100` (on sale; extra fees excluded).
- **Rial display** = `dollar × current rate`.
- **Sellable** = every base BOM node has a chosen supplier and a sale price, margin ≥ 30%, and `/operations/bundles` `assemble_time` + `extra_fees` are set. Optional brandings and alternatives do not block sellability.

## 4. Data model (what changed)

| Table | New columns |
|---|---|
| `inquiries` | `sale_price_rial`, `sale_price_dollar`, `sale_price_set_at`, `sale_price_set_by` |
| `supplier_quotes` | `offered_price_dollar` |
| `product_supplier` | `last_quoted_price_dollar` |
| `bundles` | `supply_price_dollar`, `sale_price` (rial), `sale_price_dollar`, `profit_margin`, `is_sellable` |

`bundles.price` keeps its old meaning: the **supply** price in rial.

## 5. Routes

### New

| Method | Path | Permission | Purpose |
|---|---|---|---|
| GET | `/admin/sale-pricing/stats` | `sale-pricing.view` | Status counts for the products and bundles tabs |
| GET | `/admin/sale-pricing/products` | `sale-pricing.view` | Products tab (inquiries + supply/sale prices) |
| GET | `/admin/sale-pricing/bundles` | `sale-pricing.view` | Bundles tab |
| GET | `/admin/sale-pricing/bundles/{bundle}` | `sale-pricing.view` | Bundle sale-pricing page |
| POST | `/admin/sale-pricing/bundles/{bundle}/simulate` | `sale-pricing.view` | Simulate price with selected alternatives/brandings/custom design |
| POST | `/admin/inquiries/{inquiry}/sale-price/preview` | `sale-pricing.view` | Live preview (no write) |
| PUT | `/admin/inquiries/{inquiry}/sale-price` | `sale-pricing.manage` | Save sale price |

### Changed response fields

- `SupplierQuoteResource`: added `offered_price_dollar`.
- `InquiryResource`: added `sale_price_rial`, `sale_price_dollar`, `sale_price_set_at`.
- `BundleResource`: added `supply_price_dollar`, `sale_price`, `sale_price_dollar`, `profit_margin`.

## 6. Request / response examples

### 6.1 Products tab

`GET /admin/sale-pricing/products?search=mug&priced_only=0&per_page=15`

```json
{
  "data": [
    {
      "inquiry_id": 4,
      "product_id": 12,
      "name": "ماگ سرامیکی",
      "product": { "id": 12, "name": "ماگ سرامیکی", "sku": "MUG-01" },
      "supply_price": { "dollar": 1.5, "rial": 4200000 },
      "sale_price": { "dollar": 2, "rial": 5600000 },
      "has_sale_price": true,
      "profit_margin": 33.33,
      "bundles_count": 3,
      "need_sale_review": false,
      "updated_at": "1405/07/28 13:05"
    }
  ],
  "links": { "...": "..." },
  "meta": { "...": "..." }
}
```

- `name` / `product.name` = the variation's display name (`parent - variation`).
- `has_sale_price` = `sale_price.dollar !== null`.
- `bundles_count` = how many bundles use this product.
- `need_sale_review` = the chosen supplier's price changed after the sale price was set.
- `updated_at` = Jalali datetime (there is **no** `sale_price_set_at` on this row).
- Filter `need_sale_review=1` returns only inquiries flagged for sale review.

### 6.2 Bundles tab

`GET /admin/sale-pricing/bundles?search=&per_page=15`

Returns the standard `BundleResource` collection, now including:

```json
{
  "id": 7,
  "name": "Bundle A",
  "price": "5600000.00",
  "supply_price_dollar": 2,
  "sale_price": "8400000.00",
  "sale_price_dollar": 3,
  "profit_margin": 50
}
```

Filters:
- `status=active` — `profit_margin >= pricing.bundle_min_profit_margin` (default `30`).
- `status=inactive` — `profit_margin` is `null` or below the minimum.
- `need_sale_review=1` — bundles using any product whose inquiry has `need_sale_review = true`.

### 6.3 Live preview (modal, as the user types)

`POST /admin/inquiries/4/sale-price/preview`

Request:

```json
{ "price_rial": 4200000 }
```

Response:

```json
{
  "inquiry_id": 4,
  "product_id": 12,
  "price_rial": 4200000,
  "price_dollar": 1.5,
  "bundles": [
    {
      "bundle_id": 7,
      "bundle_name": "Bundle A",
      "role": "main",
      "usage_id": 21,
      "included_in_base_price": true,
      "current": { "profit_margin": 0, "bundle_price_rial": 0 },
      "after": { "profit_margin": 33.33, "bundle_price_rial": 8400000 }
    }
  ]
}
```

`current` = bundle pricing before the change, `after` = with the proposed sale price applied. Each is just `{ profit_margin, bundle_price_rial }`. The preview bypasses the completeness gate (unpriced nodes are ignored), so the numbers are never null. Nothing is persisted.

- `role` is `main` | `branding` | `alternative`; `usage_id` is the BOM item id (main/alternative) or branding id.
- `included_in_base_price` is `true` only for `main`.
- For `branding` and `alternative`, the simulation includes that option (branding added / alternative selected) so `current`/`after` show the configured price if the option is used.
- A product used in multiple roles/bundles returns one row per usage.

### 6.4 Save sale price

`PUT /admin/inquiries/4/sale-price`

Request:

```json
{ "price_rial": 4200000 }
```

Response:

```json
{
  "message": "قیمت فروش ثبت شد",
  "inquiry": {
    "id": 4,
    "product_id": 12,
    "sale_price_rial": 4200000,
    "sale_price_dollar": 1.5,
    "sale_price_set_at": "1405/07/28 13:05"
  },
  "bundles": [
    {
      "id": 7,
      "name": "Bundle A",
      "price": "5600000.00",
      "supply_price_dollar": 2,
      "sale_price": "8400000.00",
      "sale_price_dollar": 3,
      "profit_margin": 50
    }
  ]
}
```

### 6.5 Bundle sale-pricing page

`GET /admin/sale-pricing/bundles/7`

```json
{
  "bundle": {
    "id": 7,
    "name": "Bundle A",
    "slug": "bundle-a",
    "bundle_type": "odm",
    "bundle_type_label": "ODM",
    "is_active": true,
    "is_archived": false,
    "is_sellable": true,
    "featured_image": null,
    "description": "توضیح فروش",
    "site_description": "توضیح سایت",
    "extra_fees": 10,
    "supply_price": { "dollar": 2, "rial": 5600000 },
    "sale_price": { "dollar": 3, "rial": 8400000 },
    "bundle_price": { "dollar": 3.3, "rial": 9240000 },
    "profit_margin": 50,
    "price_computed_at": "1405/07/28 13:05",
    "nodes": [
      {
        "key": "bom:21",
        "type": "bom",
        "id": 21,
        "parent_id": null,
        "bom_item_id": null,
        "product_id": 12,
        "inquiry_id": 4,
        "name": "ماگ سرامیکی",
        "quantity": 2,
        "change_type": null,
        "is_custom_design": false,
        "included_in_base_price": true,
        "optional": false,
        "badge": null,
        "bundles_count": 3,
        "supply_price": { "dollar": 1, "rial": 2800000 },
        "sale_price": { "dollar": 1.5, "rial": 4200000 },
        "profit_margin": 33.33,
        "price_delta": null
      }
    ],
    "brandings": [
      {
        "key": "branding:9",
        "type": "branding",
        "id": 9,
        "product_id": 15,
        "inquiry_id": 8,
        "name": "پلاک زرد",
        "quantity": 1,
        "included_in_base_price": false,
        "optional": true,
        "badge": "برندینگ",
        "supply_price": { "dollar": 1, "rial": 2800000 },
        "sale_price": { "dollar": 1.5, "rial": 4200000 },
        "profit_margin": 33.33,
        "price_delta": null
      }
    ],
    "alternatives": [
      {
        "key": "alternative:21:55",
        "type": "alternative",
        "id": 21,
        "bom_item_id": 21,
        "product_id": 55,
        "inquiry_id": 12,
        "name": "ماگ سرامیکی - آبی",
        "quantity": 2,
        "included_in_base_price": false,
        "optional": true,
        "badge": "جایگزین",
        "supply_price": { "dollar": 1.2, "rial": 3360000 },
        "sale_price": { "dollar": 1.8, "rial": 5040000 },
        "profit_margin": 33.33,
        "price_delta": { "dollar": 0.6, "rial": 1680000 }
      }
    ]
  }
}
```

- Top-level `supply_price` / `sale_price` / `bundle_price` / `profit_margin` are the **base** price (default BOM products, `custom_design` included, no optional brandings, no alternatives).
- `nodes` = base BOM rows (any depth), with `change_type` (`null` | `alternative` | `custom_design`), `is_custom_design`, `included_in_base_price = true`.
- `brandings` = optional add-ons (`optional = true`, `included_in_base_price = false`).
- `alternatives` = options for `change_type = alternative` BOM rows, with `bom_item_id` (the node it replaces), `quantity`, `price_delta` vs the default product, `included_in_base_price = false`.
- `key` is unique across all rows (`bom:{id}`, `branding:{id}`, `alternative:{bom_item_id}:{product_id}`); use it as the list key.
- `id` is the BOM item id (or branding id); for alternatives `bom_item_id` + `product_id` identify the option.
- `inquiry_id` is the product's latest inquiry (for the sale-price modal); `bundles_count` is how many bundles use the product.
- `price_computed_at` is a Jalali datetime.

### 6.6 Simulate the bundle price

`POST /admin/sale-pricing/bundles/7/simulate`

Request (all optional; send the selections to simulate):

```json
{
  "alternatives": [{ "bundle_bom_item_id": 21, "product_id": 55 }],
  "custom_design": [{ "bundle_bom_item_id": 22, "needed": true }],
  "branding": [{ "bundle_branding_id": 9, "needed": true }]
}
```

Response `200`:

```json
{
  "data": {
    "supply_price": { "dollar": 2.2, "rial": 6160000 },
    "sale_price": { "dollar": 3.3, "rial": 9240000 },
    "bundle_price": { "dollar": 3.63, "rial": 10164000 },
    "extra_fees": 10,
    "extra_fees_amount": { "dollar": 0.33, "rial": 924000 },
    "profit_margin": 33.33,
    "required_moq": 100,
    "missing_product_ids": [],
    "lines": [
      {
        "type": "alternative",
        "product_id": 55,
        "name": "ماگ سرامیکی - آبی",
        "quantity": 2,
        "supply_price": { "dollar": 1.2, "rial": 3360000 },
        "sale_price": { "dollar": 1.8, "rial": 5040000 },
        "profit_margin": 33.33
      }
    ]
  }
}
```

- `alternatives` replaces the BOM node's default product; `branding` includes the branding only when `needed = true`; `custom_design` only affects `required_moq` (the node is always priced).
- `required_moq` follows the same rules as the cart: `level_one` base, raised to `level_two` when an alternative is used and `level_three` when custom design is requested.
- `missing_product_ids` lists products without a sale price; `supply_price` / `sale_price` / `bundle_price` are `null` when a required price is missing.

### 6.7 Status stats

`GET /admin/sale-pricing/stats`

```json
{
  "data": {
    "products": { "total": 12, "priced": 9, "unpriced": 3, "need_review": 2 },
    "bundles": { "total": 5, "active": 3, "inactive": 2, "need_review": 1 }
  }
}
```

- Products counts only inquiries whose product is not archived.
- Bundles counts only non-archived bundles.
- `active` / `inactive` use the same minimum profit margin as the bundles tab filter.
- `need_review` uses the same rule as the `need_sale_review=1` filters.

## 7. Notes for the frontend

- The modal should call **preview** on input change (debounced) and render `current` vs `after` per affected bundle; call **save** on confirm.
- The preview returns one row per usage (`role` = `main` | `branding` | `alternative`). For `branding`/`alternative` the simulation includes that option, so the modal shows the configured price if the option is used.
- The bundle page should render the base price from the top-level fields and use `nodes` / `brandings` / `alternatives` to build the switcher; call **simulate** with the selected options to show the configured price.
- Always display both currencies. Rial is derived from dollar at the current rate, so it can change without any write.
- A product with no sale price yet shows `sale_price.dollar = null`; the bundle calculation falls back to its supply price (so `after`/`current` still resolve).
- `profit_margin` is `null` when supply is 0 or missing.
- `sale-pricing.view` / `sale-pricing.manage` are the sale-pricing permissions (`manage` replaces the old `sale-pricing.edit`).
