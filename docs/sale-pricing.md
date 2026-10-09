# Sale-side Pricing (قیمت‌گذاری از سمت فروش)

Frontend integration guide.

## 1. Concept

Every bundle has **two pricing layers**:

| Layer | Source | Who fills it |
|---|---|---|
| Supply price | Supplier quotes on the product's inquiry | Supply team |
| Sale price | Sale price set on the product's inquiry | Sale team |

**Dollar is the calculation source.** Toman is only a snapshot of the last price a human entered. When the dollar-to-toman rate changes, all calculations follow the dollar values; toman is re-derived for display.

Exchange rate lives in `config/pricing.php`:

```php
'dollar_to_toman' => 100000, // hardcoded for now; a future scheduled job will refresh it
```

## 2. Flow

1. Bundle is created → an inquiry is generated for every product in the BOM.
2. Supply fills the inquiry (supplier quotes) → product supply price (toman + dollar).
3. Sale opens the product's inquiry, enters a sale price in **toman** → backend derives the dollar value and saves both on the inquiry.
4. Every bundle that uses the product is recalculated (supply price, sale price, profit margin).

## 3. Calculation rules

- **Product cost (dollar)** = the chosen (primary) supplier's `last_quoted_price_dollar`. No lowest-valid fallback.
- **Product sale price (dollar)** = inquiry `sale_price_dollar`; null until the sale team sets it.
- **Bundle cost** = Σ(chosen supplier price × BOM quantity) over BOM rows (any depth) + brandings.
- **Bundle price** = Σ(sale price × BOM quantity) + the operations `extra_fees` percentage (applied on top).
- **Profit margin** = `(sale_total − cost_total) / sale_total × 100` (on sale; extra fees excluded).
- **Toman display** = `dollar × current rate`.
- **Sellable** = every BOM node + branding has a chosen supplier and a sale price, margin ≥ 30%, and `/operations/bundles` `assemble_time` + `extra_fees` are set. Alternatives are ignored.

## 4. Data model (what changed)

| Table | New columns |
|---|---|
| `inquiries` | `sale_price_toman`, `sale_price_dollar`, `sale_price_set_at`, `sale_price_set_by` |
| `supplier_quotes` | `offered_price_dollar` |
| `product_supplier` | `last_quoted_price_dollar` |
| `bundles` | `supply_price_dollar`, `sale_price` (toman), `sale_price_dollar`, `profit_margin`, `is_sellable` |

`bundles.price` keeps its old meaning: the **supply** price in toman.

## 5. Routes

### New

| Method | Path | Permission | Purpose |
|---|---|---|---|
| GET | `/admin/sale-pricing/products` | `sale-pricing.view` | Products tab (inquiries + supply/sale prices) |
| GET | `/admin/sale-pricing/bundles` | `sale-pricing.view` | Bundles tab |
| GET | `/admin/sale-pricing/bundles/{bundle}` | `sale-pricing.view` | Bundle sale-pricing page |
| POST | `/admin/inquiries/{inquiry}/sale-price/preview` | `sale-pricing.view` | Live preview (no write) |
| PUT | `/admin/inquiries/{inquiry}/sale-price` | `sale-pricing.edit` | Save sale price |

### Changed response fields

- `SupplierQuoteResource`: added `offered_price_dollar`.
- `InquiryResource`: added `sale_price_toman`, `sale_price_dollar`, `sale_price_set_at`.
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
      "product": { "id": 12, "name": "ماگ سرامیکی", "sku": "MUG-01" },
      "supply_price": { "dollar": 1.5, "toman": 150000 },
      "sale_price": { "dollar": 2, "toman": 200000 },
      "profit_margin": 33.33,
      "sale_price_set_at": "2026-10-02T10:00:00.000000Z"
    }
  ],
  "links": { "...": "..." },
  "meta": { "...": "..." }
}
```

### 6.2 Bundles tab

`GET /admin/sale-pricing/bundles?search=&per_page=15`

Returns the standard `BundleResource` collection, now including:

```json
{
  "id": 7,
  "name": "Bundle A",
  "price": "200000.00",
  "supply_price_dollar": 2,
  "sale_price": "300000.00",
  "sale_price_dollar": 3,
  "profit_margin": 50
}
```

### 6.3 Live preview (modal, as the user types)

`POST /admin/inquiries/4/sale-price/preview`

Request:

```json
{ "price_toman": 150000 }
```

Response:

```json
{
  "inquiry_id": 4,
  "product_id": 12,
  "price_toman": 150000,
  "price_dollar": 1.5,
  "bundles": [
    {
      "bundle_id": 7,
      "bundle_name": "Bundle A",
      "current": {
        "supply_price_dollar": 2,
        "sale_price_dollar": 2,
        "profit_margin": 0,
        "supply_price_toman": 200000,
        "sale_price_toman": 200000
      },
      "after": {
        "supply_price_dollar": 2,
        "sale_price_dollar": 3,
        "profit_margin": 50,
        "supply_price_toman": 200000,
        "sale_price_toman": 300000
      }
    }
  ]
}
```

`current` = bundle pricing before the change, `after` = with the proposed sale price applied. Nothing is persisted.

### 6.4 Save sale price

`PUT /admin/inquiries/4/sale-price`

Request:

```json
{ "price_toman": 150000 }
```

Response:

```json
{
  "message": "قیمت فروش ثبت شد",
  "inquiry": {
    "id": 4,
    "product_id": 12,
    "sale_price_toman": 150000,
    "sale_price_dollar": 1.5,
    "sale_price_set_at": "2026-10-02T10:00:00.000000Z"
  },
  "bundles": [
    {
      "id": 7,
      "name": "Bundle A",
      "price": "200000.00",
      "supply_price_dollar": 2,
      "sale_price": "300000.00",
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
    "supply_price": { "dollar": 2, "toman": 200000 },
    "sale_price": { "dollar": 3, "toman": 300000 },
    "profit_margin": 50,
    "price_computed_at": "2026-10-02T10:00:00.000000Z",
    "products": [
      {
        "bom_item_id": 21,
        "product_id": 12,
        "product": { "id": 12, "name": "ماگ سرامیکی", "sku": "MUG-01" },
        "quantity": 2,
        "supply_price": { "dollar": 1, "toman": 100000 },
        "sale_price": { "dollar": 1.5, "toman": 150000 },
        "profit_margin": 50
      }
    ]
  }
}
```

## 7. Notes for the frontend

- The modal should call **preview** on input change (debounced) and render `current` vs `after` per affected bundle; call **save** on confirm.
- Always display both currencies. Toman is derived from dollar at the current rate, so it can change without any write.
- A product with no sale price yet shows `sale_price.dollar = null`; the bundle calculation falls back to its supply price (so `after`/`current` still resolve).
- `profit_margin` is `null` when supply is 0 or missing.
- `sale-pricing.view` / `sale-pricing.edit` are new permissions (seeded for manager/specialist; viewer gets `view`).
