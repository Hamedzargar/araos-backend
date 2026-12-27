# Design Operation

Reference spec for the design-operations module.

## 1. Concept

- **One design project per invoice item** (a bundle in an invoice).
- Created automatically when the invoice reaches **`finance_approved`**.
- Runs **in parallel with supply**: `design_done` is informational and does not
  block the invoice status; the invoice advances `supply → production` when
  `supply_done` (warehouse approval) is true.
- The project's rows are the invoice item's **components** (see §2), which are
  materialized when the **pre-invoice is created** — one row per effective product.

## 2. Data model

### `design_projects` (one per invoice item)
`id`, `invoice_item_id` (unique), `status` (`pending`|`in_progress`|`completed`),
`approved_at`, timestamps.

### `invoice_item_components` (one per effective product — shared with supply)
`id`, `invoice_item_id` (nullable), `supply_order_id` (nullable), `bundle_bom_item_id`,
`bundle_branding_id`, `product_id`, `quantity`, `ordered_quantity`, `delivered_quantity`,
`check_mode` (`normal`|`mandatory`, from the BOM node),
roles `is_bom`/`is_branding`/`is_custom_print`/`is_cloud`,
`supplier_design_approved` (nullable),
`supplier_approved`, `design_control_status` (`unchanged`|`substituted`|`new_file_needed`),
`substituted_product_id`, `width`, `height`, `box_dimensions`,
`box_material`, `item_type`, `has_substituted_goods`, `substitution_reason`,
`snapshots` (json), `notes`, `approved_at`, `rejection_reason_id`, `rejection_notes`,
`rejection_context`, `assigned_admin_id`, timestamps.

A product with several design roles is **one row** with several role flags
(e.g. BOM node + custom print + cloud). This is the single source of truth for
both the design workspace and the supply order line.

### `design_final_briefs` (one per project)
`id`, `design_project_id` (unique), `snapshots` (json — frozen bundle brief fields),
`notes`, `approved_at`, `assigned_admin_id`, timestamps.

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

### Product / substitution change
Changing a component's product/substitution (`design_control_status` or
`substituted_product_id`) via `PUT /admin/design-projects/{project}/items/{item}`
resets the project's final brief to pending (`approved_at = null`) so it must be
re-reviewed.

### Derived flags (not stored)

| Flag | True when |
|---|---|
| `design_sync_needed` | `is_branding` **or** `is_custom_print` **or** `is_cloud` **or** `check_mode = mandatory` |
| `design_review_needed` | `supplier_design_approved = false` **or** (`first_touch = design` and `approved_at` is null) |

**First touch:** branding/custom print → design. Mandatory → design when **any**
alternative is used in the order, else supply. Cloud → supply.

**Alternatives:** choosing an alternative does **not** itself require a file. It
selects the alternative product's files for the cloud check and flips every
mandatory component in the order to design-first.

### Snapshots (frozen per part)

Snapshots are the **frozen inputs** captured at pre-invoice creation. They are
read-only — uploaded files and design notes never mutate them.

| Part | Snapshot |
|---|---|
| `needs_file` | `snapshots.files[]` |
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

- `files[]` — product files (needs_file part). `title` is **read-only**.
- `custom_print{}` — frozen box specs (custom_print part). `box_material` and
  `box_dimensions` are taken from the effective product's **resolved** values
  (the variation's own value, falling back to its root parent) at pre-invoice
  creation — so a variation that inherits its box spec still returns them. The
  row-level `box_material` / `box_dimensions` columns mirror the same source.
- `branding{}` — frozen branding specs (branding part).
- A key is omitted (or null) when not applicable (e.g. non-custom-print rows have
  no `custom_print{}`).

The **final brief** carries its own frozen bundle-brief fields
(`design_final_briefs.snapshots`):

```json
"snapshots": {
  "brief_description": "...",
  "brief_gallery": [ { "id": 92, "url": "https://.../brief.png" } ]
}
```

## 4. Routes

Base `/admin/design-projects` · `auth:admin-api` · `design-projects.view` (read all) /
`design-projects.manage` (manage all) / `design-projects.manage.own` (manage own).
`manage` and `manage.own` also allow viewing.

| Method | Path | Purpose |
|---|---|---|
| GET | `/admin/design-projects` | Dashboard (metrics + list) |
| GET | `/admin/design-projects/{project}` | Main project view (header + items + final brief) |
| GET | `/admin/design-projects/{project}/files/{media}` | Serve a design file |
| PUT | `/admin/design-projects/{project}/items/{item}` | Update / approve a component row |
| POST | `/admin/design-projects/{project}/items/{item}/take` | Assign the current admin to a component row |
| PUT | `/admin/design-projects/{project}/items/{item}/assignee` | Change / clear the component assignee (manager only) |
| POST | `/admin/design-projects/{project}/parts/{part}/approve` | Approve a whole part |
| PUT | `/admin/design-projects/{project}/final-brief` | Update / approve the final brief |
| POST | `/admin/design-projects/{project}/final-brief/take` | Assign the current admin to the final brief |
| PUT | `/admin/design-projects/{project}/final-brief/assignee` | Change / clear the final brief assignee (manager only) |

`{item}` is an **`invoice_item_components` id**, scoped to the project's invoice item.
`{part}` ∈ `needs_file` \| `custom_print` \| `branding` \| `final_brief`.
Part-approve approves every row of a row-part or the final brief.

### Assignment & permissions

- Assignment is **per component row** (`invoice_item_components.assigned_admin_id`) and
  **per final brief** (`design_final_briefs.assigned_admin_id`). The final brief is treated
  as a component too.
- `design-projects.view` — read all: view projects/files, no edit/take/change.
- `design-projects.manage` — manage all: view all, edit any component/brief, change/clear
  assignees, approve any part.
- `design-projects.manage.own` — manage own: view all, edit only components/briefs assigned
  to the current admin, take unassigned tasks.
- Assigned admin must have at least `design-projects.manage.own` or `design-projects.manage`.
- Unassigned component/brief: only `design-projects.manage` can edit directly; `manage.own`
  must call the `take` endpoint first.
- Assigned to another admin: non-managers cannot edit/approve/upload (`403`); the response
  includes `assigned_admin` so the frontend can show “that admin is doing the task”.
- `approvePart` for `manage.own` requires every row of the part (or the final brief) to be
  assigned to the current admin; otherwise only `design-projects.manage` can approve it.
- Manager can change or clear the assignee at any time.
- Picker: `GET /admin/admins?design_permission=manage` returns active admins with either
  `design-projects.manage` or `design-projects.manage.own` (plus super-admins).

### Dashboard list row (`GET /admin/design-projects`)

Paginated `data[]` + `meta` (with `metrics`). Each row is **light**:

```json
{
  "id": 1, "invoice_item_id": 51,
  "status": "pending", "status_label": "در انتظار",
  "product_name": "پک آرامش و تندرستی", "product_type": "odm",
  "customer_name": "دیجی کالا", "order_quantity": 100,
  "delivery_date": "1405/05/17",
  "progress": { "approved": 4, "total": 5, "remaining": 1 },
  "action": { "key": "review", "label": "بررسی" },
  "approved_at": null
}
```

- `product_name` = bundle name; `product_type` = bundle_type (`odm`/`oem`);
  `bundle_id` = the bundle id (for the «جزییات بیشتر» modal).
- `progress` is **action-based** and includes the final brief as one item:
  - `total` = every component row + `1` (the final brief).
  - `remaining` = component rows where design still has to act
    (`design_review_needed`: the supplier rejected the design, **or** the row is
    design-first — `is_branding` / `is_custom_print` / `check_mode = mandatory`
    when the order uses an alternative — and is not yet approved) + `1` when the
    final brief is not approved. Supply-first rows (`is_cloud`, plain `mandatory`)
    are **not** counted until the supplier rejects them.
  - `approved` = `total − remaining` (rows with no design action count as done).
  - `approved === total` (i.e. `remaining === 0`) means **all done**; otherwise the
    row needs action. Derive the list status from this, not from `action`.
- `action` is derived from `status`: `pending` → `review` (بررسی), `in_progress` → `details` (جزییات), `completed` → `view` (مشاهده).
- Project status sync: a project becomes `in_progress` when any item has
  `approved_at`, `notes`, or `supplier_design_approved = true`, or the final
  brief has `notes` or `approved_at`; otherwise `pending`. It becomes
  `completed` when all items and the final brief are approved.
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
        { "key": "needs_file", "label": "اقلام نیازمند فایل", "description": "به‌روزرسانی اسنپ‌شات فایل اقلام",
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
      "approved_at": null
    }
  }
}
```

- `parts` rolls up progress by the **role flags** (`is_bom` / `is_cloud` / `is_branding` / `is_custom_print`).
- `items` = the component rows (see §5). Each row also carries its own
  `part_key` / `part_status` / `part_action` (and `can_act`) so the deliverables
  table does not re-derive part membership/status; `parts[]` stays the
  part-level roll-up.
- Assignment fields on each `items[]` row and `final_brief`:
  `assigned_admin_id`, `assigned_admin: { id, full_name }`, `is_assigned_to_me`,
  `can_take_task`, `can_change_admin`, `can_edit`, `can_act`.

#### Parts — mapping, status, done & action

The checklist has **4 parts** in this order:

| # | Part key | Label | Source |
|---|---|---|---|
| 1 | `needs_file` | اقلام نیازمند فایل | `(is_cloud or check_mode = mandatory) and not is_branding and not is_custom_print` |
| 2 | `custom_print` | دیزاین اختصاصی | `is_custom_print and not is_branding` |
| 3 | `branding` | برندینگ | components with `is_branding` |
| 4 | `final_brief` | بریف اجرایی | the project's `design_final_briefs` row |

The ordered BOM rows are returned in `items[]` and should be rendered **above** the
checklist; design does not approve the overall BOM.

Part 4 is **design-only** (no supplier step); its status is `design_approved` when
approved, else `not_started`.

Parts 1-3 (`row` parts) derive status **server-side** (do not re-derive on the client):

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

**Counts:** checklist header = `parts.length` (4). Top bar = `project.progress`
(component rows). They measure different things and may differ.

**IDs:** the detail route `{project}` is `design_projects.id`; `PUT .../items/{item}`
takes an `invoice_item_components.id`.

`bom_item_count` is the bundle's BOM **node** count (informational) — it can differ
from the `needs_file`/`custom_print`/`branding` part totals, which are deduped
component counts. Use the part `progress.total` for the checklist.

### Part approve (`POST .../parts/{part}/approve`)

No request body. Returns `{ "data": { "project": { ... } } }` (the refreshed project).

| `{part}` | Effect |
|---|---|
| `needs_file` / `custom_print` / `branding` | design-approves every component row of the part |
| `final_brief` | approves the final brief |

### Part files & notes

- Files attach to a **component row** via `PUT .../items/{item}` — the row's
  `design` media collection. **Upload per row**: a part can hold several rows
  that each need a different file (e.g. two custom prints). Do not attach one file to
  every row unless it genuinely applies to all.
- **Replacement mapping (one replacement per product file).** A row can have
  several frozen product files (`snapshots.files[]`); the frontend shows one slot
  per file and must tie each uploaded media to the file it replaces. Send either:
  - **Preferred — explicit mapping:**
    ```json
    "files": [
      { "snapshot_file_id": 91, "media_id": 201 },
      { "snapshot_file_id": 92, "media_id": 202 }
    ]
    ```
  - **Legacy — ordered `media_ids[]`:** defined as ordered 1:1 with
    `snapshots.files[]` (the 1st media replaces the 1st product file, etc.). Only
    the first `count(snapshots.files)` ids are mapped.
  - If a row has 3 product files, send 3 media ids (3 mappings). Each
    `snapshot_file_id` must belong to the row and may appear once; each `media_id`
    may map to only one file. Invalid/duplicate ids return `422` on
    `files.{index}.snapshot_file_id` / `files.{index}.media_id`.
  - When `files` is present it wins over `media_ids`. Sending an empty list is a
    no-op (the collection is left as-is).
- **Titles are read-only** — the API takes no title; each returned design file's
  `title` comes from the frozen `snapshots.files[].title` it maps to. Files not
  tied to a product file (`snapshot_file_id = null`) have `title = null`; fall
  back to the media `file_name`.
- The branding textarea maps to the component's **`notes`**; it never overwrites
  `snapshots.branding.description`.
- Final-brief `media_ids` are **additive** to the brief's `design` collection;
  `snapshots.brief_gallery` stays read-only. The final brief has no product-file
  mapping (`snapshot_file_id` is `null`).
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
  "bom_product": { "id": 12, "name": "ماگ سرامیکی" },
  "unit_of_measure": { "id": 1, "name": "Count", "symbol": "تعداد" },
  "check_mode": "mandatory",
  "quantity": 100, "ordered_quantity": 100, "delivered_quantity": 0,
  "is_bom": true, "is_branding": false, "is_custom_print": true, "is_cloud": true,
  "kinds": ["bom", "custom_print", "cloud"],
  "part_key": "custom_print", "part_status": "not_started", "part_status_label": "انجام نشده",
  "part_action": { "key": "review", "label": "بررسی" }, "can_act": true,
  "design_sync_needed": true, "design_review_needed": true,
  "supplier_design_approved": null, "supplier_approved": false,
  "design_control_status": "unchanged", "design_control_status_label": "بدون تغییر",
  "substituted_product_id": null, "substituted_product": null,
  "width": null, "height": null,
  "box_dimensions": "23x34x23", "box_material": "مقوای سخت", "item_type": "printed", "item_type_label": "چاپی",
  "snapshots": { "files": [ ... ], "custom_print": { ... }, "branding": { ... } },
  "notes": null, "approved": false, "approved_at": null,
  "rejection_reason_id": null, "rejection_notes": null, "rejection_context": null,
  "files": [ { "id": 201, "url": "...", "file_name": "die-cut.pdf", "snapshot_file_id": 91, "title": "قالب برش" } ]
}
```

- `kinds` is the component's roles (`bom` / `branding` / `custom_print` / `cloud`).
- `part_key` is the checklist part this row belongs to: `needs_file` |
  `custom_print` | `branding`, or `null` for a plain BOM row with no design action.
  Server-derived from the role flags; membership is mutually exclusive with
  precedence `branding` → `custom_print` → `needs_file`.
- `part_status` / `part_status_label` is the **row-level** status, the same enum as
  `parts[].status` (single-row derivation): `not_started`, `awaiting_supplier`,
  `supplier_approved`, `supplier_rejected`, or `not_applicable` when `part_key` is
  `null`. Do not re-derive it on the client.
- `part_action` is `{ key, label }`, the same shape/mapping as `parts[].action`.
- `can_act` is `true` when the row belongs to a part and is not yet
  supplier-approved (so `not_started`, `awaiting_supplier`, and `supplier_rejected`
  rows are actionable; plain BOM and supplier-approved rows are not).
- `items[]` is the **dense** deliverable list: one row per effective product
  (BOM node — main or substituted alternative — plus each needed branding),
  materialized at pre-invoice creation. The final brief is **not** in `items[]`;
  it is rendered from `final_brief` + `parts[final_brief]`.
- `files` = design media attached to the row. Each entry also carries
  `snapshot_file_id` (the frozen product file `snapshots.files[].id` it replaces,
  or `null`) and `title` (that product file's read-only title, `null` when
  unmapped). See «Part files & notes» below for how the replacement is recorded.
- `bom_product` is the **original BOM product** (`{id, name}`) from
  `bundle_bom_item.product`. `product` is the **effective/chosen** product (it
  may be the alternative), so use `bom_product` vs `product` to render
  «کالای اصلی» vs «کالای جایگزین شده».
- `substituted_product` is `{id, name}` when a substitution happened (else null).
- `quantity` is the total for the invoice line; `unit_of_measure` is the product's UOM.

## 6. Approval & `design_done`

- Each component row has `approved_at`; the final brief has `approved_at`.
- Approving a component (`approved = true`) sets `approved_at` and clears any
  prior supplier rejection (design has re-checked / replaced the files).
- A project is **`completed`** when **all** its rows + the final brief are approved.
- When **every** project of the invoice is completed → `invoices.design_done = true`
  (informational; it does not block the invoice status).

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
  "files": [
    { "snapshot_file_id": 91, "media_id": 201 },
    { "snapshot_file_id": 92, "media_id": 202 }
  ]
}
```

- `files` is the preferred replacement mapping (one entry per frozen product
  file). The legacy `media_ids: [201, 202]` is still accepted and treated as
  ordered 1:1 with `snapshots.files[]`. See «Part files & notes» (§5).

`PUT .../final-brief`:
```json
{ "notes": "...", "approved": true, "media_ids": [93] }
```

`approved = true` sets `approved_at`; `approved = false` clears it.

## 8. Supplier approval (two steps)

The supplier approves each **supply order component** in two steps (see
`production-warehouse.md` §16). A design-level rejection sets
`supplier_design_approved = false`, sending the row back to the design team.
