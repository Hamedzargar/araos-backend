# Design Operation

Reference spec for the design-operations module.

## 1. Concept

- **One design project per invoice item** (a bundle in an invoice).
- Created automatically when the invoice reaches **`finance_approved`**.
- Runs **in parallel with supply**: the invoice advances `supply → production` only
  when **both** `supply_done` **and** `design_done` are true.
- The project's rows are the invoice item's **components** (see §2), which are
  materialized when the **pre-invoice is created** — one row per effective product.

## 2. Data model

### `design_projects` (one per invoice item)
`id`, `invoice_item_id` (unique), `status` (`pending`|`in_progress`|`completed`),
`bom_approved_at` (design logged the ordered list), `approved_at`, timestamps.

### `invoice_item_components` (one per effective product — shared with supply)
`id`, `invoice_item_id` (nullable), `supply_order_id` (nullable), `bundle_bom_item_id`,
`bundle_branding_id`, `product_id`, `quantity`, `ordered_quantity`, `delivered_quantity`,
`check_mode` (`normal`|`mandatory`, from the BOM node),
roles `is_bom`/`is_branding`/`is_custom_print`/`is_cloud`,
`design_sync_needed`, `design_review_needed`, `supplier_design_approved` (nullable),
`supplier_approved`, `design_control_status` (`unchanged`|`substituted`|`new_file_needed`),
`substituted_product_id`, `width`, `height`, `box_dimensions`,
`box_material`, `item_type`, `has_substituted_goods`, `substitution_reason`,
`snapshots` (json), `notes`, `approved_at`, `rejection_reason_id`, `rejection_notes`,
`rejection_context`, timestamps.

A product with several design roles is **one row** with several role flags
(e.g. BOM node + custom print + cloud). This is the single source of truth for
both the design workspace and the supply order line.

### `design_final_briefs` (one per project)
`id`, `design_project_id` (unique), `snapshots` (json — frozen bundle brief fields),
`notes`, `approved_at`, timestamps.

Design files are stored via the media library in a **`design`** collection on the
component / final brief.

## 3. Materialization & seeding

### On pre-invoice create
Each cart line's bundle is exploded **selection-aware** (the chosen alternative or
its main product, the needed brandings) and one `invoice_item_component` is stored
per product. The main product is recorded when no alternative is chosen, so the
component list is always dense.

### On `finance_approved`
- `design_projects` + `design_final_briefs` are created (one per invoice item).
- Supply order lines are assigned (see `production-warehouse.md`).

### Derived flags

| Flag | True when |
|---|---|
| `design_sync_needed` | `has_files` **or** `is_branding` **or** `is_custom_print` **or** substituted |
| `design_review_needed` | `is_branding` **or** `is_custom_print` **or** substituted |

**Alternatives require a new file:** choosing an alternative makes the component
`substituted`, which sets `design_review_needed` — it goes to design first, then
to supply, exactly like a custom design.

### Snapshots (frozen per part)

Snapshots are the **frozen inputs** captured at pre-invoice creation. They are
read-only — uploaded files and design notes never mutate them.

| Part | Snapshot |
|---|---|
| `bom_review` | none (the ordered list is the live `items[]`) |
| `mandatory` | `snapshots.files[]` |
| `custom_print` | `snapshots.custom_print{}` |
| `branding` | `snapshots.branding{}` |
| `final_brief` | the brief's `snapshots{}` |

Component `snapshots`:

```json
"snapshots": {
  "files": [
    { "id": 91, "file_name": "die-cut.pdf", "url": "https://.../die-cut.pdf",
      "title": "قالب برش", "reupload_on_replacement": false }
  ],
  "custom_print": { "box_dimensions": "23x34x23", "box_material": "مقوای سخت", "item_type": "printed" },
  "branding": { "mockup_url": "https://.../mockup.png", "width": 34, "height": 23, "description": "لوگو روی بدنه" }
}
```

- `files[]` — product files (mandatory part). `title` is **read-only**.
- `custom_print{}` — frozen box specs (custom_print part).
- `branding{}` — frozen branding specs (branding part).
- A key is omitted (or null) when not applicable.

The **final brief** carries its own frozen bundle-brief fields
(`design_final_briefs.snapshots`):

```json
"snapshots": {
  "brief_description": "...",
  "brief_gallery": [ { "id": 92, "url": "https://.../brief.png" } ]
}
```

## 4. Routes

Base `/admin/design-projects` · `auth:admin-api` · `design.projects.view` (read) /
`design.projects.manage` (write).

| Method | Path | Purpose |
|---|---|---|
| GET | `/admin/design-projects` | Dashboard (metrics + list) |
| GET | `/admin/design-projects/{project}` | Main project view (header + items + final brief) |
| GET | `/admin/design-projects/{project}/files/{media}` | Serve a design file |
| PUT | `/admin/design-projects/{project}/items/{item}` | Update / approve a component row |
| POST | `/admin/design-projects/{project}/parts/{part}/approve` | Approve a whole part |
| PUT | `/admin/design-projects/{project}/final-brief` | Update / approve the final brief |

`{item}` is an **`invoice_item_components` id**, scoped to the project's invoice item.
`{part}` ∈ `bom_review` \| `mandatory` \| `custom_print` \| `branding` \| `final_brief`.
Part-approve sets `bom_approved_at` (BOM check), approves every row of a row-part, or
approves the final brief.

### Dashboard list row (`GET /admin/design-projects`)

Paginated `data[]` + `links` + `meta` (with `metrics`). Each row is **light**:

```json
{
  "id": 1, "invoice_item_id": 51,
  "status": "pending", "status_label": "در انتظار",
  "product_name": "پک آرامش و تندرستی", "product_type": "odm",
  "customer_name": "دیجی کالا", "order_quantity": 100,
  "delivery_date": "1405/05/17",
  "progress": { "approved": 1, "total": 5 },
  "action": { "key": "review", "label": "بررسی" },
  "approved_at": null
}
```

- `product_name` = bundle name; `product_type` = bundle_type (`odm`/`oem`).
- `action` is derived from `status`: `pending` → `review` (بررسی), `in_progress` → `details` (جزییات), `completed` → `view` (مشاهده).
- Query: `status`, `search` (bundle name), `per_page`, `page`.

### Detail (`GET /admin/design-projects/{project}`)

```json
{
  "data": {
    "project": {
      "id": 1, "invoice_item_id": 51,
      "status": "pending", "status_label": "در انتظار",
      "product_name": "پک آرامش و تندرستی", "product_type": "odm",
      "description": "...", "image": "https://...",
      "customer_name": "دیجی کالا", "order_quantity": 100,
      "bom_item_count": 5, "delivery_date": "1405/05/17",
      "progress": { "approved": 1, "total": 5 },
      "parts": [
        { "key": "bom_review", "label": "بررسی BOM", "description": "کنترل لیست اقلام سفارش‌شده",
          "progress": { "approved": 0, "total": 1 },
          "status": "not_started", "status_label": "انجام نشده",
          "action": { "key": "review", "label": "بررسی" }, "done": false },
        { "key": "mandatory", "label": "اقلام اجباری", "description": "بررسی اقلام اجباری و فایل جدید",
          "progress": { "approved": 0, "total": 0 },
          "status": "not_started", "status_label": "انجام نشده",
          "action": { "key": "review", "label": "بررسی" }, "done": false },
        { "key": "custom_print", "label": "دیزاین اختصاصی", "description": "بررسی دیزاین اختصاصی و ابعاد جعبه",
          "progress": { "approved": 0, "total": 0 },
          "status": "not_started", "status_label": "انجام نشده",
          "action": { "key": "review", "label": "بررسی" }, "done": false },
        { "key": "branding", "label": "برندینگ", "description": "بررسی برندینگ و ماکاپ",
          "progress": { "approved": 0, "total": 1 },
          "status": "not_started", "status_label": "انجام نشده",
          "action": { "key": "review", "label": "بررسی" }, "done": false },
        { "key": "final_brief", "label": "بریف اجرایی", "description": "بررسی و تغییر بریف اجرایی",
          "progress": { "approved": 0, "total": 1 },
          "status": "not_started", "status_label": "انجام نشده",
          "action": { "key": "review", "label": "بررسی" }, "done": false }
      ],
      "items": [ ... ],
      "final_brief": { ... },
      "bom_approved_at": null,
      "approved_at": null
    }
  }
}
```

- `parts` rolls up progress by the **role flags** (`is_bom` / `is_cloud` / `is_branding` / `is_custom_print`).
- `items` = the component rows (see §5).

#### Parts — mapping, status, done & action

The checklist has **5 parts** in this order:

| # | Part key | Label | Source |
|---|---|---|---|
| 1 | `bom_review` | بررسی BOM | project-level flag `bom_approved_at` (design logs the ordered list) |
| 2 | `mandatory` | اقلام اجباری | components with `check_mode = mandatory` **or** `is_cloud` **or** substituted |
| 3 | `custom_print` | دیزاین اختصاصی | components with `is_custom_print` |
| 4 | `branding` | برندینگ | components with `is_branding` |
| 5 | `final_brief` | بریف اجرایی | the project's `design_final_briefs` row |

Parts 1 and 5 are **design-only** (no supplier step); their status is
`design_approved` when approved, else `not_started`.

Parts 2–4 (`row` parts) derive status **server-side** (do not re-derive on the client):

| `status` | `status_label` | When |
|---|---|---|
| `supplier_rejected` | رد شده تامین | any row rejected by the supplier (`supplier_design_approved === false` or `rejection_context === "supply_order"`) |
| `supplier_approved` | تایید شده تامین | all rows `supplier_approved = true` |
| `awaiting_supplier` | در انتظار تایید تامین | all rows design-approved (`approved_at` set) |
| `design_approved` | تایید شده دیزاین | some rows design-approved |
| `not_started` | انجام نشده | no rows design-approved |

Precedence is top-to-bottom.

`done` is a boolean per part (terminal only) — the checklist header sums
`parts.filter(p => p.done).length`:
- row parts → `done = status === "supplier_approved"`
- `bom_review` → `done = bom_approved_at != null`
- `final_brief` → `done = approved_at != null`

`action` is a **closed set** derived from `status`:

| `status` | `action.key` | `action.label` |
|---|---|---|
| `not_started` | `review` | بررسی |
| `design_approved`, `awaiting_supplier` | `details` | جزییات |
| `supplier_approved`, `supplier_rejected` | `view` | مشاهده |

`status`, `status_label`, `done` and `action` are **always present**.

**Substituted summary:** to render the «کالای جایگزینشده وجود دارد» alert, filter
`project.items[]` for rows with `design_control_status !== "unchanged"` and show
`substitution_reason`.

**Counts:** checklist header = `parts.length` (5). Top bar = `project.progress`
(component rows). They measure different things and may differ.

**IDs:** the detail route `{project}` is `design_projects.id`; `PUT .../items/{item}`
takes an `invoice_item_components.id`.

`bom_item_count` is the bundle's BOM **node** count (informational) — it can differ
from the `mandatory`/`custom_print`/`branding` part totals, which are deduped
component counts. Use the part `progress.total` for the checklist.

### Part approve (`POST .../parts/{part}/approve`)

No request body. Returns `{ "data": { "project": { ... } } }` (the refreshed project).

| `{part}` | Effect |
|---|---|
| `bom_review` | sets the project-level `bom_approved_at` (logs the ordered list) |
| `mandatory` / `custom_print` / `branding` | design-approves every component row of the part |
| `final_brief` | approves the final brief |

### Part files & notes

- Files attach to a **component row** (`PUT .../items/{item}` with `media_ids`) — the
  row's `design` media collection. **Upload per row**: a part can hold several rows
  that each need a different file (e.g. two custom prints). Do not attach one file to
  every row unless it genuinely applies to all.
- **Titles are read-only** — the API takes no title; titles come from the frozen
  `snapshots.files[].title`. Newly uploaded design files have no title — fall back to
  the media `file_name`.
- The branding textarea maps to the component's **`notes`**; it never overwrites
  `snapshots.branding.description`.
- Final-brief `media_ids` are **additive** to the brief's `design` collection;
  `snapshots.brief_gallery` stays read-only.
- Preview/download via the row `files[].url` (`GET .../files/{media}` is the
  authenticated proxy if a direct URL is not usable).
- `snapshots.files[]` is present on **any** row with product files (not only the
  `mandatory` part) — show it wherever the row has it (e.g. custom_print).
- `check_mode` is **always returned** (nullable) — the `mandatory` filter relies on it.
- `item_type` is the raw `ProductType` value; use `item_type_label` for display.

### Product preview

The BOM «لینک کالا» preview uses `GET /admin/products/{id}` (`products.view`). The
design roles (`manager`/`specialist`) already hold `products.view`.

### Upload limits

`POST /admin/media/upload` accepts any file up to **100 MB** (`max:102400` KB). The
mockup's «فقط PDF؛ حداکثر ۵۰ مگابایت» is enforced **client-side**; the backend does
not reject PDF-exceeding or >50 MB files (only >100 MB).

### Dashboard metrics (`meta.metrics`)
`total_incoming_projects` (pending), `projects_in_design` (in progress),
`projects_due_soon` (delivery within 7 days, not completed),
`projects_completed_this_week` (approved this week).

## 5. Component row (design workspace)

The shape of each row inside `project.items[]` (also returned by
`PUT .../items/{item}`, whose body is `{ "data": { "project": { ... } } }`):

```json
{
  "id": 9,
  "product_id": 55,
  "product": { "id": 55, "name": "ماگ چاپی - مشکی" },
  "unit_of_measure": { "id": 1, "name": "Count", "symbol": "تعداد" },
  "check_mode": "mandatory",
  "quantity": 100, "ordered_quantity": 100, "delivered_quantity": 0,
  "is_bom": true, "is_branding": false, "is_custom_print": true, "is_cloud": true,
  "kinds": ["bom", "custom_print", "cloud"],
  "design_sync_needed": true, "design_review_needed": true,
  "supplier_design_approved": null, "supplier_approved": false,
  "design_control_status": "unchanged", "design_control_status_label": "بدون تغییر",
  "substituted_product_id": null, "substituted_product": null,
  "width": null, "height": null,
  "box_dimensions": "23x34x23", "box_material": "مقوای سخت", "item_type": "printed", "item_type_label": "چاپی",
  "snapshots": { "files": [ ... ], "custom_print": { ... }, "branding": { ... } },
  "notes": null, "approved": false, "approved_at": null,
  "rejection_reason_id": null, "rejection_notes": null, "rejection_context": null,
  "files": [ { "id": 91, "url": "...", "file_name": "die-cut.pdf" } ]
}
```

- `kinds` is the component's roles (`bom` / `branding` / `custom_print` / `cloud`).
- `files` = design media attached to the row.
- `substituted_product` is `{id, name}` when a substitution happened (else null).
- `quantity` is the total for the invoice line; `unit_of_measure` is the product's UOM.

## 6. Approval & `design_done`

- Each component row has `approved_at`; the final brief has `approved_at`.
- Approving a component (`approved = true`) sets `approved_at` and clears
  `design_review_needed` (design has re-checked / replaced the files).
- A project is **`completed`** when **all** its rows + the final brief are approved.
- When **every** project of the invoice is completed → `invoices.design_done = true`
  → `SyncInvoiceStageAction` advances `supply → production` (with `supply_done`).

## 7. Update payloads

`PUT .../items/{item}`:
```json
{
  "design_control_status": "substituted",
  "substituted_product_id": 55,
  "branding_type": "logo",
  "width": 34, "height": 23,
  "box_dimensions": "23x34x23", "box_material": "مقوای سخت", "item_type": "printed",
  "has_substituted_goods": true, "substitution_reason": "تغییر رنگ زعفران",
  "notes": "...",
  "approved": true,
  "media_ids": [91, 92]
}
```

`PUT .../final-brief`:
```json
{ "notes": "...", "approved": true, "media_ids": [93] }
```

`approved = true` sets `approved_at`; `approved = false` clears it.

## 8. Supplier approval (two steps)

The supplier approves each **supply order component** in two steps (see
`production-warehouse.md` §16). A design-level rejection flips
`design_review_needed` back to `true`, sending the row back to the design team.
