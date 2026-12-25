# Bundle (محصول)

Frontend integration guide.

## 1. Concept

A **bundle** is the sellable product (ODM/OEM) built from a nested **Bill of
Materials** (`bundle_bom_items`) — a tree of **product variations** — plus
**brandings**. The admin bundle builder picks variations from a select field,
then configures each BOM node (`quantity`, `check_mode`, `is_changeable`,
`change_type`, `alternatives`).

- BOM nodes and brandings always reference a **variation** (a product with a
  `parent_id`), never a root product.
- `POST/PUT /admin/bundles` **replace the whole BOM + brandings** on save.

## 2. Auth & permission

- Sanctum `admin-api` guard — send `Authorization: Bearer <admin_access_token>`.
- Base path: `/admin/bundles`.
- Read endpoints require `bundles.view`; write endpoints require the matching
  `bundles.*` permission (see the routes table).

## 3. Routes

| Method | Path | Permission | Purpose |
|---|---|---|---|
| GET | `/admin/bundles` | `bundles.view` | List bundles |
| POST | `/admin/bundles` | `bundles.manage` / `bundles.manage.own` | Create a bundle |
| GET | `/admin/bundles/product-options` | `bundles.view` | Variations-only options for the BOM product select |
| GET | `/admin/bundles/{bundle}` | `bundles.view` | Show a bundle (BOM tree + brandings) |
| PUT | `/admin/bundles/{bundle}` | `bundles.manage` / `bundles.manage.own` | Update a bundle |
| DELETE | `/admin/bundles/{bundle}` | `bundles.manage` / `bundles.manage.own` | Delete a bundle |
| POST | `/admin/bundles/{bundle}/archive` | `bundles.manage` / `bundles.manage.own` | Archive / unarchive |
| POST | `/admin/bundles/{bundle}/bundle-tags` | `bundles.settings.manage` | Attach a tag |
| DELETE | `/admin/bundles/{bundle}/bundle-tags/{tag}` | `bundles.settings.manage` | Detach a tag |
| POST | `/admin/bundles/{bundle}/bundle-badges` | `bundles.settings.manage` | Attach a badge |
| DELETE | `/admin/bundles/{bundle}/bundle-badges/{badge}` | `bundles.settings.manage` | Detach a badge |

## 4. Product options (BOM select field)

`GET /admin/bundles/product-options`

Returns **variations only** (products with a `parent_id`), paginated. Used to
populate the product select when building the BOM.

### Query params

| Param | Type | Notes |
|---|---|---|
| `search` | string | Matches variation name, SKU, or parent name |
| `parent_id` | int | Restrict to one parent's variations |
| `is_active` | bool | Filter by active flag |
| `is_customizable` | bool | `1` → customizable (self **or** parent); `0` → not customizable |
| `per_page` | int | Default `25` |

Ordering: `parent_id`, then `name`.

### Response item (`data[]`)

```json
{
  "id": 55,
  "name": "ماگ سرامیکی - قرمز",
  "parent_id": 12,
  "parent_name": "ماگ سرامیکی",
  "variation_name": "قرمز",
  "sku": "ap-12-55",
  "product_type": "general",
  "is_active": true,
  "is_customizable": true,
  "can_be_branded": true,
  "has_files": true,
  "unit_of_measure": { "id": 1, "name": "Count" },
  "color": { "id": 3, "name": "قرمز" },
  "featured_image": "https://.../featured.jpg",
  "featured_image_id": 91
}
```

| Field | Meaning |
|---|---|
| `is_customizable` | Product/variation is customizable (resolved from the root parent) |
| `can_be_branded` | Same value as `is_customizable` — branding eligibility |
| `has_files` | **New.** `true` when the variation has any `product-files` (die-cut, template, …) |

### `has_files` usage (frontend)

The **طراحی اختصاصی** (`change_type = custom_design`) option requires the
product to have files. Disable that button/option when `has_files` is `false`.

> Note: the backend does **not** yet reject `change_type = custom_design` on a
> product without files — the gate is currently frontend-only.

## 5. BOM node contract (create / update)

`POST/PUT /admin/bundles` accepts a nested `bom[]` tree (and `brandings[]`):

```json
{
  "bom": [
    {
      "product_id": 55,
      "quantity": 2,
      "check_mode": "normal",
      "is_changeable": true,
      "change_type": "custom_design",
      "alternatives": [ { "product_id": 60, "quantity": 1 } ],
      "children": []
    }
  ],
  "brandings": [
    { "product_id": 55, "width": 34, "height": 23, "mockup_media_id": 91 }
  ]
}
```

| Field | Allowed values | Notes |
|---|---|---|
| `product_id` | variation id | Must have a `parent_id` |
| `quantity` | numeric ≥ 0 | Default `1` |
| `check_mode` | `normal` \| `mandatory` | Default `normal` |
| `is_changeable` | bool | Default `true` |
| `change_type` | `alternative` \| `custom_design` \| `null` | `null` = always included |
| `alternatives[]` | `{ product_id, quantity }` | Variations only |
| `children[]` | same node shape | Nested BOM |
| `brandings[].product_id` | customizable variation id | Must be a customizable variation |

`change_type` semantics for the cart (see `pre-invoice.md`):

- `alternative` → let the user pick the node's product or one of `alternatives[]`; the selected product replaces the node.
- `custom_design` → ask **needed** yes/no (only when `has_files` is `true`); the node is always included in price, `needed` only raises MOQ.
- `null` → nothing, always included.

Brandings are optional add-ons: they are included in the order only when `needed = true` and are excluded from the base bundle price.
