# 11 — Suppliers

- Flow ID: `supply.suppliers`
- Status: canonical
- Audience: Admin frontend
- Base path: `/admin/suppliers`
- Auth: `auth:admin-api`
- Permissions: `suppliers.view`, `suppliers.create`, `suppliers.edit`, `suppliers.delete`, `approvals.view`, `approvals.reasons.manage`, plus the supply-role permissions `supply.officer`, `supply.printed-officer`, `supply.manager`, `supply.printed-manager`, `supply.settings.view`, `supply.settings.manage`.

## Purpose

Suppliers provide product components. A supplier must be **approved** before it can be assigned to an inquiry or submit a quote. A supplier also has a **profile-completion gate** (`is_profile_completed`) that blocks manual (receipt-upload) supply-order payment requests until the completion fields are filled.

## Rules

- Supplier status: `pending_approval | approved | rejected`.
- `is_printed_only` marks a printed-only supplier. `assigned_admin_id` is the supply admin responsible for the supplier (renamed from `supplier_marketer_id`).
- Supply-role access:
  - `supply.manager` sees all suppliers; `supply.printed-manager` sees only `is_printed_only = true`.
  - `supply.officer` sees only suppliers where `assigned_admin_id = current admin`; `supply.printed-officer` sees only assigned printed suppliers.
  - Officers can create suppliers and edit their assigned suppliers; managers can edit all/printed. Delete is manager-only.
  - Only managers may change `assigned_admin_id` or `is_printed_only`.
  - Creating a supplier: `assigned_admin_id` is optional. Editing a supplier as a supply role requires `assigned_admin_id`.
  - `supply.officer` / `supply.printed-officer` (non-manager) cannot choose the assigned admin: on create and on update/completion `assigned_admin_id` is auto-derived from the acting officer (any sent value is ignored). Managers and super-admins still choose it.
  - Assigned admin validation: printed supplier → `supply.printed-officer`; non-printed supplier → `supply.officer` and **not** `supply.printed-officer`. Super-admins are excluded.
  - Picker: `GET /admin/admins?supply_permission=officer|printed_officer` (filters by permission, excludes super-admins).
- Creating a supplier sets `status = pending_approval` and `is_approved = false`.
- Updating a supplier resets approval: `status = pending_approval`, `is_approved = false`, and clears `rejection_reason_id` / `rejection_reason_title` / `rejection_notes`.
- Exception: sending `mode = completion` on update (the profile-completion form) updates the supplier **without** resetting approval or clearing rejection fields. Creation always starts `pending_approval`; profile edits (no `mode` / any other value) reset approval.
- Approval is flat (no steps):
  - `POST /admin/suppliers/{supplier}/approve` → `status = approved`, `is_approved = true`, clears rejection fields.
  - `POST /admin/suppliers/{supplier}/reject` → `status = rejected`, `is_approved = false`, saves `rejection_reason_id` + `rejection_reason_title` + `rejection_notes`.
- Only `pending_approval` suppliers can be approved/rejected.
- Only `approved` + `is_active` suppliers can be assigned to inquiries.
- `is_active` is accepted on create (default `true`) and update (nullable boolean; `null`/omitted leaves it unchanged). There is **no** dedicated activate/deactivate endpoint — toggle it via `PUT /admin/suppliers/{supplier}`. Because it is a normal update, toggling `is_active` also resets approval (`is_approved = false`, `status = pending_approval`, rejection fields cleared).
- `name` is **auto-derived** from `legal_name ?? supplier_name`; clients never send it.
- `nature` is `legal` (حقوقی) or `natural` (حقیقی).
- Work areas and categories are flat taxonomies. A supplier can have **multiple** categories and work areas.
- Phones are rows (`supplier_phones`): `type` (`phone` | `fixed`), `number`, optional `extension` (fixed only), optional `label` (e.g. «فروش», «مدیر»), `is_default`. Creation writes the first row; the profile manages the rest.
- Bank accounts are rows (`supplier_bank_accounts`): `bank_name`, `account_holder`, `account_number`, `card_number`, `sheba_number`, `is_default`. Completion records the first row; the profile manages the rest.
- Contact, identity, address and bank fields are **digits only** in fixed Iranian formats (`number` mobile/landline, `extension` 1–5 digits, `national_id` 11 digits, `national_code` 10 digits, `economic_code` up to 14 digits, `account_number` up to 16 digits, `card_number` 16 digits, `sheba_number` `IR` + 24 digits). See `docs/validation-formats.md`.
- Connected goods are **product variations**.
- Documents: `official_newspaper`, `vat_cert`, `contract`.
- Rating is stable per supplier (4.2–4.9).
- `suppliers.department_id` was removed; suppliers are grouped by their categories/work areas instead.
- **Bulk import** (`POST /admin/suppliers/import`) creates suppliers as `pending_approval` (no longer bypasses approval). It accepts only creation + completion fields and **does not accept `assigned_admin_id`**; imported suppliers start with `assigned_admin_id = null` and must have it set before approval.

### Creation fields

| Field | Notes |
|---|---|
| `nature` | required, `legal` \| `natural` |
| `legal_name` | required when `nature = legal` |
| `supplier_name` | required when `nature = natural` |
| `contact_name` | required |
| `contact_mobile` **or** `phones[]` | at least one; `contact_mobile` is a convenience for the first phone row. `contact_mobile` must be mobile (`09xxxxxxxxx`); `phones[].number` accepts mobile or landline (`0` + 9–10 digits); `phones[].extension` is 1–5 digits |
| `head_office_address` | required |
| `category_ids[]` | optional at creation; required for `is_profile_completed` |
| `work_area_ids[]` | optional at creation; required for `is_profile_completed` |
| `is_printed_only` | optional boolean, default `false` |
| `is_active` | optional boolean, default `true` |
| `assigned_admin_id` | optional at creation; required on edit for supply roles |

### Completion fields

`is_profile_completed` is **auto-derived** on every create/update (including the phone and bank-account CRUD endpoints). It is `true` only when all of these are present:

| Field | Notes |
|---|---|
| `national_id` | required when `nature = legal`; digits only, exactly 11 digits |
| `national_code` | required when `nature = natural`; digits only, exactly 10 digits |
| `supplier_sepidar_code` | required for **all** suppliers (unique) |
| `economic_code` | required for **all** suppliers; 1–14 digits |
| `landline` | required; digits only, `0` + 9–10 digits (`02112345678`) |
| `warehouse_address` | required |
| `financial_manager_name` | required |
| `financial_manager_mobile` | required; mobile `09xxxxxxxxx` |
| ≥ 1 bank account | `bank_name`, `account_holder`, `account_number` (1–16 digits), `card_number` (16 digits), `sheba_number` (`IR` + 24 digits) |
| ≥ 1 phone | creation field |
| ≥ 1 category | creation field |
| ≥ 1 work area | creation field |

### Profile optional fields
`email`, `registration_number`, `documents[]`, extra phone rows, extra bank accounts.

### Assigned admin
`assigned_admin_id` must be an active admin with the matching supply permission:
printed supplier → `supply.printed-officer`; non-printed supplier → `supply.officer`
and not `supply.printed-officer`. Super-admins are excluded. The picker uses
`GET /admin/admins?supply_permission=officer|printed_officer`; the request
returns `422` on `assigned_admin_id` when the selected admin does not match.
It is optional on create and required on edit for supply roles.

### Removed fields

`company_name`, `phone`, `vat_status`, `second_landline`, `manager_name`, `manager_mobile`, `sales_contact_name`, `sales_contact_mobile`, `mobile`, `address`, `department_id`, `request_type` (supplier payload).

## 1. List suppliers

`GET /admin/suppliers`

Query:

| Param | Type | Description |
|---|---|---|
| `search` | string | Matches `name`, `legal_name`, `supplier_name`, `national_code`, `supplier_sepidar_code`, and phone numbers. |
| `nature` | `legal` \| `natural` | Filter by nature. |
| `status` | `pending_approval` \| `approved` \| `rejected` | Filter by approval status. |
| `supplier_sepidar_code` | string | Independent search on `supplier_sepidar_code` (partial match). |
| `name` | string | Independent search on `name` (partial match). |
| `mobile` | string | Independent search on phone numbers (`supplier_phones.number`, partial match). |
| `category_id` | int | Filter by supplier category id. |
| `category_ids[]` | int[] | Filter by one or more supplier category ids. |
| `work_area_id` | int | Filter by work area id. |
| `work_area_ids[]` | int[] | Filter by one or more work area ids. |
| `type` | `internal` \| `commercial` | Filter by supplier category slug (internal/commercial). |
| `assigned_admin_id` | int | Filter by assigned admin (کارپرداز). |
| `rating` | number | Filter by exact rating (e.g. `4.6`). |
| `rating_min` | number | Minimum rating. |
| `rating_max` | number | Maximum rating. |
| `is_active` | bool | Filter by active flag. |
| `page` | int | Page number. |
| `per_page` | int | Page size, default `15`, max `100`. |

Response `200`:

```json
{
  "data": [
    {
      "id": 1,
      "nature": "legal",
      "name": "شرکت چاپ و بسته‌بندی آرین",
      "legal_name": "شرکت چاپ و بسته‌بندی آرین",
      "supplier_name": null,
      "supplier_sepidar_code": "SEP-1001",
      "email": "arian@supplier.test",
      "contact_name": "علی رضایی",
      "contact_mobile": "09120001001",
      "head_office_address": "تهران، خیابان نمونه، پلاک ۱",
      "is_profile_completed": true,
      "is_printed_only": false,
      "is_active": true,
      "is_approved": true,
      "status": "approved",
      "rejection_reason_id": null,
      "rejection_reason_title": null,
      "rejection_notes": null,
      "rating": 4.6,
      "assigned_admin_id": 2,
      "assigned_admin": { "id": 2, "full_name": "تستر ادمین" },
      "categories": [{ "id": 1, "name": "چاپ", "slug": "chap", "is_active": true }],
      "work_areas": [{ "id": 1, "name": "چاپ", "slug": "chap" }]
    }
  ],
  "meta": {
    "current_page": 1,
    "last_page": 1,
    "per_page": 15,
    "total": 7,
    "from": 1,
    "to": 7
  }
}
```

### 1.1 Status stats

`GET /admin/suppliers/stats`

Permission: same as the supplier listing (`suppliers.view` or the supply/approval permissions).

```json
{
  "data": {
    "pending_approval": 2,
    "approved": 5,
    "rejected": 1,
    "total": 8
  }
}
```

- Counts follow the same scope as `GET /admin/suppliers`.
- Every `SupplierStatus` value is always present (0 when none).

## 2. Show a supplier

`GET /admin/suppliers/{supplier}`

Response `200`:

```json
{
  "data": {
    "id": 1,
    "nature": "legal",
    "name": "شرکت چاپ و بسته‌بندی آرین",
    "legal_name": "شرکت چاپ و بسته‌بندی آرین",
    "supplier_name": null,
    "supplier_sepidar_code": "SEP-1001",
    "email": "arian@supplier.test",
    "contact_name": "علی رضایی",
    "contact_mobile": "09120001001",
    "head_office_address": "تهران، خیابان نمونه، پلاک ۱",
    "registration_number": "123456",
    "national_id": "10101010101",
    "national_code": null,
    "economic_code": "201010101010",
    "warehouse_address": "تهران، شهرک صنعتی نمونه",
    "landline": "02112345678",
    "financial_manager_name": "رضا کریمی",
    "financial_manager_mobile": "09120001003",
    "is_profile_completed": true,
    "is_printed_only": false,
    "is_active": true,
    "is_approved": true,
    "status": "approved",
    "rejection_reason_id": null,
    "rejection_reason_title": null,
    "rejection_notes": null,
    "rating": 4.6,
    "assigned_admin_id": 2,
    "assigned_admin": { "id": 2, "full_name": "تستر ادمین" },
    "categories": [{ "id": 1, "name": "چاپ", "slug": "chap", "is_active": true }],
    "work_areas": [{ "id": 1, "name": "چاپ", "slug": "chap" }],
    "phones": [
      { "id": 1, "type": "phone", "number": "09120001001", "extension": null, "label": "مدیر", "is_default": true },
      { "id": 2, "type": "fixed", "number": "02112345678", "extension": "101", "label": "فروش", "is_default": false }
    ],
    "bank_accounts": [
      {
        "id": 1,
        "bank_name": "بانک ملت",
        "account_holder": "شرکت چاپ و بسته‌بندی آرین",
        "account_number": "1234567890",
        "card_number": "6037991234567890",
        "sheba_number": "IR123456789012345678901234",
        "is_default": true
      }
    ],
    "connected_goods": [
      { "id": 10, "name": "جعبه مقوایی - خاکستری", "sku": "ap-9-10" }
    ],
    "documents": [
      {
        "id": 1,
        "kind": "official_newspaper",
        "media_id": 1,
        "file_name": "sample.svg",
        "url": "https://example.test/storage/1/sample.svg"
      }
    ]
  }
}
```

## 3. Create a supplier

`POST /admin/suppliers`

Payload:

```json
{
  "nature": "legal",
  "legal_name": "شرکت چاپ و بسته‌بندی آرین",
  "supplier_sepidar_code": "SEP-1001",
  "contact_name": "علی رضایی",
  "contact_mobile": "09120001001",
  "head_office_address": "تهران، خیابان نمونه، پلاک ۱",
  "category_ids": [1, 2],
  "work_area_ids": [1, 2],
  "email": "arian@supplier.test",
  "registration_number": "123456",
  "is_printed_only": false,
  "is_active": true,
  "assigned_admin_id": 2,
  "connected_goods": [{ "id": 10 }, { "id": 11 }],
  "documents": [
    { "kind": "official_newspaper", "media_id": 1, "file_name": "sample.svg" },
    { "kind": "vat_cert", "media_id": 1, "file_name": "sample.svg" },
    { "kind": "contract", "media_id": 1, "file_name": "sample.svg" }
  ]
}
```

- `legal_name` is required when `nature = legal`; `supplier_name` when `nature = natural`.
- `supplier_sepidar_code` is unique and required for `is_profile_completed`.
- `contact_mobile` is a convenience for the first phone row. To send several phones, use `phones[]` instead:
  ```json
  "phones": [
    { "type": "phone", "number": "09120001001", "label": "مدیر", "is_default": true },
    { "type": "fixed", "number": "02112345678", "extension": "101", "label": "فروش" }
  ]
  ```
- `category_ids` / `work_area_ids` are optional at creation but required for `is_profile_completed`.
- `assigned_admin_id` is optional at creation; it must match the printed permission rule when sent. For `supply.officer` / `supply.printed-officer` actors it is auto-derived from the acting admin and any sent value is ignored.
- `is_active` is optional and defaults to `true` when omitted or `null`.
- Completion fields (`national_id`, `economic_code`, `landline`, `warehouse_address`, `financial_manager_name`, `financial_manager_mobile`, `bank_accounts[]`) may be sent on create; they are optional and only affect `is_profile_completed`.

Response `201`:

```json
{ "data": { "id": 1, "status": "pending_approval", "is_approved": false, "is_profile_completed": false } }
```

## 4. Update a supplier

`PUT /admin/suppliers/{supplier}`

Payload: same as create, all optional. `phones[]` / `bank_accounts[]` replace the set when present. `contact_mobile` updates the default phone.

`mode` (optional string, `completion`): marks the request as coming from the profile-completion form. When `mode = completion`, the update does **not** reset approval (`status`, `is_approved`, and rejection fields are left untouched). Omitted or any other value is treated as a profile edit and resets approval. `mode` is not persisted.

`is_active` (nullable boolean): a boolean sets the active flag; `null` or omitted leaves the current value unchanged. There is no dedicated activate/deactivate endpoint.

Supply-role edit rules:
- `assigned_admin_id` is required when the acting admin has a supply-role permission, except for `supply.officer` / `supply.printed-officer` (non-manager) actors, where it is auto-derived from the acting admin and any sent value is ignored (applies to completion mode too).
- Officers can edit only their assigned suppliers; managers can edit all/printed.
- Only managers may change `assigned_admin_id` or `is_printed_only`.
- `is_printed_only` changes must keep `assigned_admin_id` compatible with the printed permission rule.

Side effects:
- approval resets (unless `mode = completion`): `is_approved = false`, `status = pending_approval`, rejection fields cleared
- `is_profile_completed` is recomputed
- toggling `is_active` via this endpoint also triggers the reset above (unless `mode = completion`)

Response `200`:

```json
{ "data": { "id": 1, "status": "pending_approval", "is_approved": false, "is_profile_completed": true } }
```

## 5. Delete a supplier

`DELETE /admin/suppliers/{supplier}`

Success: `204 No Content`.

## 6. Work areas

- `GET /admin/suppliers/work-areas` — `supply.settings.view`
- `POST /admin/suppliers/work-areas` — `supply.settings.manage` → `{ "name": "چاپ" }`
- `PUT /admin/suppliers/work-areas/{workArea}` — `supply.settings.manage` → `{ "name": "چاپ دیجیتال" }`
- `DELETE /admin/suppliers/work-areas/{workArea}` — `supply.settings.manage`

## 7. Categories

- `GET /admin/suppliers/categories` — `supply.settings.view`
- `POST /admin/suppliers/categories` — `supply.settings.manage` → `{ "name": "بسته‌بندی", "is_active": true }`
- `PUT /admin/suppliers/categories/{category}` — `supply.settings.manage` → `{ "name": "بسته‌بندی چاپی", "is_active": false }`
- `DELETE /admin/suppliers/categories/{category}` — `supply.settings.manage`

`supply.settings.manage` does not imply `supply.settings.view`; grant both for read + write.

Response item: `{ "id", "name", "slug", "is_active" }`.

## 8. Phones

- `GET /admin/suppliers/{supplier}/phones`
- `POST /admin/suppliers/{supplier}/phones` → `{ "type": "fixed", "number": "02112345678", "extension": "101", "label": "فروش", "is_default": false }`
- `PUT /admin/suppliers/{supplier}/phones/{phone}`
- `DELETE /admin/suppliers/{supplier}/phones/{phone}`

`number` must be digits only: mobile (`09xxxxxxxxx`) or landline (`0` + 9–10 digits); `extension` is 1–5 digits. Exactly one phone is `is_default = true`; deleting the default promotes the next row. These endpoints recompute `is_profile_completed`.

## 9. Bank accounts

- `GET /admin/suppliers/{supplier}/bank-accounts`
- `POST /admin/suppliers/{supplier}/bank-accounts` → `{ "bank_name": "بانک ملت", "account_holder": "...", "account_number": "1234567890", "card_number": "6037991234567890", "sheba_number": "IR123456789012345678901234", "is_default": true }`
- `PUT /admin/suppliers/{supplier}/bank-accounts/{account}`
- `DELETE /admin/suppliers/{supplier}/bank-accounts/{account}`

Digits only: `account_number` 1–16 digits, `card_number` exactly 16 digits, `sheba_number` uppercase `IR` + 24 digits. Exactly one account is `is_default = true`; deleting the default promotes the next row. These endpoints recompute `is_profile_completed`.

## 10. Profile completion gate

`is_profile_completed` gates the **manual receipt-upload** payment-request paths:

- `POST /admin/supply-orders/{order}/payment-requests`
- `POST /admin/supply-orders/{order}/delayed-receipt`
- legacy `POST /admin/supply-orders/{order}/requests`

When the supplier profile is incomplete the API returns `422` with `errors.supplier` («پروفایل تامین‌کننده تکمیل نشده است.»). The automatic `not_required` payment request (credit/no-gate path) is **not** gated.

## 11. Payment request bank selection

When creating a payment request, the frontend can choose an existing supplier bank account or enter a new one as plain text:

```json
{
  "receipt_media_id": 91,
  "document_amount": 1200000,
  "requested_amount": 1000000,
  "supplier_bank_account_id": 3
}
```

or:

```json
{
  "receipt_media_id": 91,
  "document_amount": 1200000,
  "requested_amount": 1000000,
  "bank_name": "بانک ملت",
  "bank_account_holder": "شرکت نمونه",
  "bank_account_number": "1234567890",
  "bank_card_number": "6037991234567890",
  "bank_sheba_number": "IR123456789012345678901234"
}
```

- `supplier_bank_account_id` must belong to the order's supplier.
- Plain-text values are snapshotted on the payment request (`bank_snapshot`) and are **not** saved to the supplier. The supplier's accounts are managed only via §9.
- If neither is sent, the supplier's default account is snapshotted.

## 12. Connected goods

- `GET /admin/suppliers/{supplier}/goods`
- `POST /admin/suppliers/{supplier}/goods` → `{ "goods_ids": [10, 11] }`
- `DELETE /admin/suppliers/{supplier}/goods/{product}` → `{ "reason": "...", "notes": "..." }` (optional / unused by FE)

Connecting a supplier to a product also makes it available to that product's open inquiries. The backend records a `supplier_added` activity on each open inquiry and re-derives the inquiry status **only when the inquiry has no chosen (primary) supplier**; adding a supplier while one is already chosen leaves the chosen supplier and status untouched.

### 12.1 Product quote history

`GET /admin/suppliers/{supplier}/products/{product}?per_page=30`

Returns the full `supplier_quote_histories` snapshots for that supplier + product, newest first. The product must be connected to the supplier (`404` otherwise).

## 13. Approval (flat)

Approval state lives on the supplier row: `is_approved` (boolean), `status`
(`pending_approval | approved | rejected`), and the rejection fields
(`rejection_reason_id`, `rejection_reason_title`, `rejection_notes`). There is
no separate approval-request resource or step workflow.

- `POST /admin/suppliers/{supplier}/approve` — approve a `pending_approval` supplier.
- `POST /admin/suppliers/{supplier}/reject` — reject a `pending_approval` supplier.

Permissions: `approvals.view` or a supply manager permission (`supply.manager` /
`supply.printed-manager`). Supply managers can decide all suppliers;
`supply.printed-manager` only printed suppliers. Officers cannot decide.

Pending queue: `GET /admin/suppliers?status=pending_approval` (same filters as §1).

Approve payload (optional `assigned_admin_id`):

```json
{ "assigned_admin_id": 2 }
```

- `assigned_admin_id` is required when the supplier has none; it must match the
  printed permission rule (printed supplier → `supply.printed-officer`;
  non-printed → `supply.officer` and not `supply.printed-officer`).
- Approve sets `is_approved = true`, `status = approved`, and clears the
  rejection fields.

Reject payload:

```json
{
  "rejection_reason_id": 1,
  "rejection_notes": "مدارک هویتی ناقص است."
}
```

- `rejection_reason_id` is required and must be an active `supplier` rejection
  reason (`GET /admin/rejection-reasons?context=supplier`).
- `rejection_notes` is optional (max 2000 chars).
- Reject sets `is_approved = false`, `status = rejected`, and snapshots
  `rejection_reason_title`.

Both endpoints return the updated `SupplierResource`. Approving/rejecting a
supplier that is not `pending_approval` returns `422` on `status`.

## 14. Rejection reasons

- `GET /admin/rejection-reasons?context=supplier`
- `POST /admin/rejection-reasons`
- `PUT /admin/rejection-reasons/{rejectionReason}`
- `DELETE /admin/rejection-reasons/{rejectionReason}`

See flow 31 (`docs/flows/31-rejection-reasons.md`) for sorting, soft delete,
and title-snapshot behavior.

## 15. Bulk import (Excel)

Bulk-create suppliers from an Excel sheet. Imported suppliers are created as
`pending_approval` (no longer bypasses approval).
The import accepts **creation + completion fields only**; profile-only fields
are not part of the sheet. `assigned_admin_id` is not accepted; imported
suppliers start with `assigned_admin_id = null` and must have it set before
approval.

- Permission: `suppliers.create` or any supply-role permission (`supply.officer`, `supply.printed-officer`, `supply.manager`, `supply.printed-manager`).
- File: `.xlsx` only, max `5 MB`
- Taxonomies are referenced **by name**, comma-separated (`,` or `،`).
- `nature` accepts `legal` / `natural` or `حقوقی` / `حقیقی`.
- Each row creates one phone (from `contact_mobile`) and at most one bank account.
- `is_profile_completed` is auto-derived per row.
- Duplicates are **skipped** (same derived `name`, `national_code`, or `national_id`).
- Rows are independent: one bad row does not abort the file (partial success).
- **Human-mistake guard:** `national_id` belongs to `legal` and `national_code` to
  `natural`. Filling the wrong one (e.g. `nature = legal` with `national_code`
  set) fails that row with a field error instead of saving bad data.

### 15.1 Download the template

`GET /admin/suppliers/import/template`

Returns `supplier-import-template.xlsx` with two sheets:

| Sheet | Purpose |
|---|---|
| `تامین‌کنندگان` | Header row + **two sample rows** (legal + natural, yellow) — replace them with real data |
| `راهنما` | Field guide (English key, Persian label, required, description) + notes |

> The two sample rows are for reference only. **Delete them before uploading**;
> otherwise they are imported like any other row.

### 15.2 Import a file

`POST /admin/suppliers/import`

`multipart/form-data`:

| Field | Type | Notes |
|---|---|---|
| `file` | file | required, `.xlsx`, max `5 MB` |

The first sheet is read. The header row is detected by matching either the
English keys or the Persian labels below; data starts on the next row.

Accepted columns (creation + completion):

| English key | Persian label | Notes |
|---|---|---|
| `nature` | نوع تامین‌کننده | `legal` \| `natural` (or `حقوقی` \| `حقیقی`) |
| `legal_name` | نام حقوقی | required when `nature = legal` |
| `supplier_name` | نام حقیقی | required when `nature = natural` |
| `supplier_sepidar_code` | کد سپیدار | required for completion; unique |
| `contact_name` | نام رابط | required |
| `contact_mobile` | موبایل رابط | required; becomes the default phone |
| `head_office_address` | آدرس دفتر مرکزی | required |
| `category_names` | دسته‌بندی‌ها | comma-separated names |
| `work_area_names` | حوزه‌های کاری | comma-separated names |
| `national_id` | شناسه ملی | legal only; must be empty for `natural` |
| `national_code` | کد ملی | natural only; must be empty for `legal` |
| `economic_code` | کد اقتصادی | required for completion |
| `landline` | تلفن ثابت | required for completion |
| `warehouse_address` | آدرس انبار | required for completion |
| `financial_manager_name` | نام مدیر مالی | required for completion |
| `financial_manager_mobile` | موبایل مدیر مالی | required for completion |
| `bank_name` | نام بانک | bank account (all five required together) |
| `account_holder` | صاحب حساب | bank account |
| `account_number` | شماره حساب | bank account |
| `card_number` | شماره کارت | bank account |
| `sheba_number` | شماره شبا | bank account |

Excluded (profile-only): `email`, `registration_number`, `assigned_admin_id`,
`documents[]`, extra phone rows, extra bank accounts.

Response `200`:

```json
{
  "data": {
    "total_rows": 4,
    "created": 2,
    "skipped": 1,
    "failed": 1,
    "rows": [
      { "row": 2, "status": "created", "supplier_id": 12, "name": "شرکت آزمون الف" },
      { "row": 3, "status": "created", "supplier_id": 13, "name": "زهرا آزمون" },
      { "row": 4, "status": "skipped", "reason": "duplicate", "name": "شرکت آزمون الف" },
      { "row": 5, "status": "failed", "name": "شرکت ناقص", "errors": { "contact_name": ["The contact name field is required."] } }
    ]
  }
}
```

- `status` per row: `created` \| `skipped` \| `failed`.
- `skipped.reason` is `duplicate`.
- `failed.errors` is keyed by field (or `row` for unexpected errors).
- Mismatch example: `nature = legal` with `national_code` filled → `failed` with
  `errors.national_code = ["برای شخص حقوقی، کد ملی معتبر نیست؛ شناسه ملی را وارد کنید."]`.
- A missing header row returns `422` with `errors.file`.

## Seed data

`SupplierCategorySeeder` creates the 2 supplier categories:

| # | Name | Slug |
|---|---|---|
| 1 | داخلی | `internal` |
| 2 | بازرگانی | `commercial` |

`SupplierWorkAreaSeeder` creates the 17 work areas:

| # | Name | Slug |
|---|---|---|
| 1 | چوب و مصنوعات چوبی | `wood-and-wood-products` |
| 2 | جعبه و بسته‌بندی | `boxes-and-packaging` |
| 3 | چاپ و شخصی‌سازی | `printing-and-personalization` |
| 4 | مواد غذایی و نوشیدنی | `food-and-beverage` |
| 5 | محصولات دیجیتال، گجت و اکسسوری دیجیتال | `digital-products-gadgets-and-accessories` |
| 6 | چرم و مصنوعات چرمی | `leather-and-leather-products` |
| 7 | پارچه، پوشاک و منسوجات | `fabric-clothing-and-textiles` |
| 8 | صنایع‌دستی و محصولات هنری | `handicrafts-and-artistic-products` |
| 9 | ظروف، لوازم خانه و پذیرایی | `tableware-homeware-and-catering` |
| 10 | نوشت‌افزار و لوازم اداری | `stationery-and-office-supplies` |
| 11 | محصولات آرایشی، بهداشتی و مراقبتی | `cosmetics-health-and-care-products` |
| 12 | مواد اولیه، قطعات و یراق‌آلات | `raw-materials-parts-and-hardware` |
| 13 | پرینت سه‌بعدی و نمونه‌سازی | `3d-printing-and-prototyping` |
| 14 | فلز و مصنوعات فلزی | `metal-and-metal-products` |
| 15 | پلاستیک، پلکسی و مصنوعات پلیمری | `plastic-plexiglass-and-polymer-products` |
| 16 | گل، گیاه و محصولات طبیعی | `flowers-plants-and-natural-products` |
| 17 | سرامیک، سفال و شیشه دکوری | `ceramics-pottery-and-decorative-glass` |

Seven suppliers:

| # | Name | Nature | Categories | Work areas | Connected goods | Result |
|---|---|---|---|---|---|---|
| 1 | شرکت چاپ و بسته‌بندی آرین | legal | بازرگانی | چاپ و شخصی‌سازی، جعبه و بسته‌بندی | cardboard-box, fluke, hardbox, envelope | approved |
| 2 | کارخانه بسته‌بندی پارس | legal | بازرگانی | جعبه و بسته‌بندی | cardboard-box, fluke, hardbox, envelope | approved |
| 3 | زهرا موسوی | natural | بازرگانی | چاپ و شخصی‌سازی | plaque, keychain, medal, banderole, label, business-card, postcard | approved |
| 4 | صنایع دستی آرا | legal | بازرگانی | صنایع‌دستی و محصولات هنری | photo-frame, ceramic-pot, decorative-statue, fabric-bracelet | approved |
| 5 | چاپخانه دیجیتال مهر | legal | بازرگانی | چاپ و شخصی‌سازی | banderole, label, business-card, postcard | approved |
| 6 | مهدی کاظمی | natural | بازرگانی | مواد غذایی و نوشیدنی | paper-cup, paper-plate, paper-napkin | approved |
| 7 | بسته‌بندی سبز | legal | بازرگانی | جعبه و بسته‌بندی | cardboard-box | rejected |

Each supplier gets:
- complete creation + completion data
- one default phone row (plus extras where seeded)
- one default bank account
- 3 documents (`official_newspaper`, `vat_cert`, `contract`)
- a stable rating
- `is_profile_completed = true`
- `is_approved = false` and `status = pending_approval`

Then:
- 6 suppliers approved
- 1 supplier rejected (with a supplier rejection reason)

## Current code gaps

None.

## Confirmed decisions

1. `name` is auto-derived from `legal_name ?? supplier_name`; clients never send it.
2. `legal_name` replaces `company_name`; `supplier_name` is used for natural suppliers.
3. `contact_name` replaces `manager_name` / `sales_contact_name`.
4. Phones are rows (`supplier_phones`); no dedicated `contact_mobile` column.
5. Categories are a flat taxonomy with CRUD, multiple per supplier.
6. Bank accounts are rows (`supplier_bank_accounts`) with `bank_name`; completion records the first row.
7. `is_profile_completed` is auto-derived and gates manual receipt-upload payment requests.
8. `economic_code` is required for all suppliers in completion.
9. `department_id` was removed from suppliers; suppliers are grouped by their categories/work areas instead.
10. `supplier_marketer_id` was renamed to `assigned_admin_id`; `is_printed_only` was added.
11. Supply-role visibility and actions follow the printed/assignment rules above.
12. Bulk import no longer bypasses approval; imported suppliers need an assigned admin before approval.
13. `is_active` is accepted on create/update (nullable boolean); there is no dedicated activate/deactivate endpoint.
14. Approval is flat on the supplier row (`is_approved` + rejection fields); the approval-request/step workflow was removed.
15. `supplier_sepidar_code` is a nullable unique supplier field and a completion field (required for `is_profile_completed`); the listing exposes independent filters for `supplier_sepidar_code`, `name`, `mobile`, `category_id`/`category_ids`, `work_area_id`/`work_area_ids`, `type` (`internal`/`commercial`), `is_active`, `assigned_admin_id`, and `rating`/`rating_min`/`rating_max`.
