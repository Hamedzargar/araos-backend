# 11 — Suppliers

- Flow ID: `supply.suppliers`
- Status: draft
- Audience: Admin frontend
- Base path: `/admin/suppliers`
- Auth: `auth:admin-api`
- Permissions: `suppliers.view`, `suppliers.create`, `suppliers.edit`, `suppliers.delete`, `approvals.view`, `approvals.reasons.manage`

## Purpose

Suppliers provide product components. A supplier must be **approved** before it can be assigned to an inquiry or submit a quote.

## Rules

- Supplier status: `pending_approval | approved | rejected`.
- Creating a supplier sets `pending_approval` and creates an approval request with **3 steps**:
  1. اطلاعات هویتی
  2. اطلاعات تماس و موقع
  3. اطلاعات مالی
- Updating a supplier resets its latest approval request to `pending` and sets the supplier back to `pending_approval`.
- Approval:
  - all 3 steps approved → supplier `approved`
  - any step rejected → supplier `rejected`
- Only `approved` + `is_active` suppliers can be assigned to inquiries.
- Work areas are a flat taxonomy.
- Connected goods are **product variations**.
- Documents: `official_newspaper`, `vat_cert`, `contract`.
- Rating is stable per supplier (4.2–4.9).
- The origin department is `supply` (auto-created).

## 1. List suppliers

`GET /admin/suppliers`

Query:

| Param | Type | Description |
|---|---|---|
| `search` | string | Matches name, company_name, supplier_name, national_code. |
| `nature` | `legal` \| `natural` | Filter by nature. |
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
      "company_name": "شرکت چاپ و بسته‌بندی آرین",
      "legal_name": "شرکت چاپ و بسته‌بندی آرین",
      "email": "arian@supplier.test",
      "phone": "09120001001",
      "is_active": true,
      "status": "approved",
      "rating": 4.6,
      "specialist": { "id": 2, "full_name": "تستر ادمین" },
      "approval_request": { "id": 1, "status": "approved" },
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

## 2. Show a supplier

`GET /admin/suppliers/{supplier}`

Response `200`:

```json
{
  "data": {
    "id": 1,
    "nature": "legal",
    "name": "شرکت چاپ و بسته‌بندی آرین",
    "company_name": "شرکت چاپ و بسته‌بندی آرین",
    "registration_number": "123456",
    "national_id": "10101010101",
    "economic_code": "201010101010",
    "legal_name": "شرکت چاپ و بسته‌بندی آرین",
    "email": "arian@supplier.test",
    "phone": "09120001001",
    "head_office_address": "تهران، خیابان نمونه، پلاک ۱",
    "warehouse_address": "تهران، شهرک صنعتی نمونه",
    "landline": "021-12345678",
    "mobile": "09120001001",
    "second_landline": "021-12345679",
    "manager_name": "مدیر نمونه",
    "manager_mobile": "09120001001",
    "sales_contact_name": "کارشناس فروش",
    "sales_contact_mobile": "09120001002",
    "supplier_marketer_id": 2,
    "financial_manager_name": "مدیر مالی",
    "financial_manager_mobile": "09120001003",
    "account_holder": "شرکت چاپ و بسته‌بندی آرین",
    "account_number": "1234567890",
    "card_number": "6037991234567890",
    "sheba_number": "IR123456789012345678901234",
    "vat_status": "yes",
    "is_active": true,
    "status": "approved",
    "rating": 4.6,
    "specialist": { "id": 2, "full_name": "تستر ادمین" },
    "approval_request": {
      "id": 1,
      "request_code": "SUPPLIER-20260921103045-Ab3xYz",
      "status": "approved",
      "steps": [
        { "id": 1, "step_order": 1, "step_title": "اطلاعات هویتی", "status": "approved" },
        { "id": 2, "step_order": 2, "step_title": "اطلاعات تماس و موقع", "status": "approved" },
        { "id": 3, "step_order": 3, "step_title": "اطلاعات مالی", "status": "approved" }
      ]
    },
    "work_areas": [{ "id": 1, "name": "چاپ", "slug": "chap" }],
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
  "name": "شرکت چاپ و بسته‌بندی آرین",
  "company_name": "شرکت چاپ و بسته‌بندی آرین",
  "registration_number": "123456",
  "national_id": "10101010101",
  "economic_code": "201010101010",
  "legal_name": "شرکت چاپ و بسته‌بندی آرین",
  "email": "arian@supplier.test",
  "phone": "09120001001",
  "head_office_address": "تهران، خیابان نمونه، پلاک ۱",
  "warehouse_address": "تهران، شهرک صنعتی نمونه",
  "landline": "021-12345678",
  "mobile": "09120001001",
  "second_landline": "021-12345679",
  "manager_name": "مدیر نمونه",
  "manager_mobile": "09120001001",
  "sales_contact_name": "کارشناس فروش",
  "sales_contact_mobile": "09120001002",
  "supplier_marketer_id": 2,
  "financial_manager_name": "مدیر مالی",
  "financial_manager_mobile": "09120001003",
  "account_holder": "شرکت چاپ و بسته‌بندی آرین",
  "account_number": "1234567890",
  "card_number": "6037991234567890",
  "sheba_number": "IR123456789012345678901234",
  "vat_status": "yes",
  "is_active": true,
  "request_type": "registration",
  "work_area_ids": [1, 2],
  "connected_goods": [{ "id": 10 }, { "id": 11 }],
  "documents": [
    { "kind": "official_newspaper", "media_id": 1, "file_name": "sample.svg" },
    { "kind": "vat_cert", "media_id": 1, "file_name": "sample.svg" },
    { "kind": "contract", "media_id": 1, "file_name": "sample.svg" }
  ]
}
```

`legal_name`, `email`, `phone`, and `is_active` are optional. `is_active` defaults to `true`; the supplier is created as `pending_approval` with an approval request.

Validation:

| Field | Rules |
|---|---|
| `nature` | required, `legal` or `natural` |
| `name` | required, string, max 255 |
| `company_name`, `registration_number`, `national_id`, `economic_code` | required when `nature = legal` |
| `supplier_name`, `national_code` | required when `nature = natural` |
| `legal_name` | nullable, string |
| `email` | nullable, email |
| `phone` | nullable, string |
| `is_active` | nullable, boolean (default `true`) |
| `supplier_marketer_id` | nullable, exists `admins.id` |
| `vat_status` | nullable, `yes` or `no` |
| `work_area_ids` | nullable array of `work_areas.id` |
| `connected_goods.*.id` | required, product variation |
| `documents.*.kind` | `official_newspaper`, `vat_cert`, `contract` |
| `documents.*.media_id` | required, exists `media.id` |

Response `201`:

```json
{ "data": { "id": 1, "status": "pending_approval" } }
```

## 4. Update a supplier

`PUT /admin/suppliers/{supplier}`

Payload: same as create, all optional.

Side effects:
- latest approval request resets to `pending`
- supplier status returns to `pending_approval`

Response `200`:

```json
{ "data": { "id": 1, "status": "pending_approval" } }
```

## 5. Delete a supplier

`DELETE /admin/suppliers/{supplier}`

Success: `204 No Content`.

## 6. Work areas

- `GET /admin/suppliers/work-areas`
- `POST /admin/suppliers/work-areas` → `{ "name": "چاپ" }`
- `PUT /admin/suppliers/work-areas/{workArea}` → `{ "name": "چاپ دیجیتال" }`
- `DELETE /admin/suppliers/work-areas/{workArea}`

## 7. Connected goods

- `GET /admin/suppliers/{supplier}/goods`
- `POST /admin/suppliers/{supplier}/goods` → `{ "goods_ids": [10, 11] }`
- `DELETE /admin/suppliers/{supplier}/goods/{product}` → `{ "reason": "...", "notes": "..." }` (optional / unused by FE)

### 7.1 Product quote history

`GET /admin/suppliers/{supplier}/products/{product}?per_page=30`

Returns the full `supplier_quote_histories` snapshots for that supplier + product,
newest first. The product must be connected to the supplier (`404` otherwise).

Response `200`:

```json
{
  "data": [
    {
      "id": 12,
      "inquiry_id": 16,
      "inquiry": { "id": 16, "request_code": "INQ-20260926103045-Ab3xYz" },
      "product_id": 5,
      "supplier_id": 7,
      "supplier": { "id": 7, "name": "شرکت چاپ و بسته‌بندی آرین" },
      "can_supply": true,
      "offered_price": 1200000,
      "offered_price_dollar": 0.43,
      "unit_of_measure_id": 1,
      "unit_of_measure": { "id": 1, "name": "تعداد", "symbol": "عدد" },
      "lead_time_ranges": [
        { "max_quantity": 100, "normal_days": 7, "vip_days": 3 }
      ],
      "price_ttl": "1405/09/15",
      "notes": null,
      "not_suppliable_reason": null,
      "submitted_at": "1405/09/05 10:30",
      "created_by": { "id": 2, "name": "تستر ادمین" },
      "created_at": "1405/09/05 10:30"
    }
  ],
  "meta": {
    "current_page": 1,
    "last_page": 1,
    "per_page": 30,
    "total": 1,
    "from": 1,
    "to": 1,
    "supplier": { "id": 7, "name": "شرکت چاپ و بسته‌بندی آرین" },
    "product": { "id": 5, "name": "ماگ سرامیکی" }
  }
}
```

## 8. Approval requests

- `GET /admin/approval-requests?status=pending&context=supplier`
- `GET /admin/approval-requests/{approvalRequest}`
- `POST /admin/approval-requests/{approvalRequest}/decide`

Decide payload:

```json
{
  "decisions": [
    { "step_id": 1, "action": "approve" },
    { "step_id": 2, "action": "approve" },
    { "step_id": 3, "action": "approve" }
  ]
}
```

Reject one step:

```json
{
  "decisions": [
    {
      "step_id": 1,
      "action": "reject",
      "rejection_reason_id": 1,
      "rejection_notes": "مدارک هویتی ناقص است."
    }
  ]
}
```

## 9. Rejection reasons

- `GET /admin/rejection-reasons?context=supplier`
- `POST /admin/rejection-reasons`
- `PUT /admin/rejection-reasons/{rejectionReason}`
- `DELETE /admin/rejection-reasons/{rejectionReason}`

## Seed data

Seven suppliers:

| # | Name | Nature | Work areas | Connected goods | Result |
|---|---|---|---|---|---|
| 1 | شرکت چاپ و بسته‌بندی آرین | legal | چاپ، بسته‌بندی | cardboard-box, fluke, hardbox, envelope | approved |
| 2 | کارخانه بسته‌بندی پارس | legal | بسته‌بندی، کارتن | cardboard-box, fluke, hardbox, envelope | approved |
| 3 | تولیدکننده برندینگ نوین | natural | برندینگ | plaque, keychain, medal, banderole, label, business-card, postcard | approved |
| 4 | صنایع دستی آرا | legal | صنایع دستی | photo-frame, ceramic-pot, decorative-statue, fabric-bracelet | approved |
| 5 | چاپخانه دیجیتال مهر | legal | چاپ | banderole, label, business-card, postcard | approved |
| 6 | تأمین‌کننده آجیل و مغز | natural | آجیل و مغز | paper-cup, paper-plate, paper-napkin | approved |
| 7 | بسته‌بندی سبز | legal | بسته‌بندی | cardboard-box | rejected |

Each supplier gets:
- complete identity/contact/financial data
- 3 documents (`official_newspaper`, `vat_cert`, `contract`)
- a stable rating
- a pending approval request

Then:
- 6 suppliers approved
- 1 supplier rejected (step 1, with a supplier rejection reason)

## Current code gaps

Fixed:
- `SupplierSeeder` creates 7 suppliers as `pending_approval` with approval requests.
- Seeder data is complete (marketer, department, documents, connected goods, rating).
- `SupplierApprovalSeeder` approves 6 and rejects 1.
- `SupplierController` uses the standard `{ data }` envelope.
- `SupplierResource.rating()` is stable per supplier.
- `SupplierResource.documents` includes `url`.
- `SupplierController::index` loads `marketer` / `approvalRequests`.
- `SupplierController::show` loads `documents.media`.

Remaining:
- None.

## Confirmed decisions

1. Seven suppliers: 6 approved, 1 rejected.
2. Suppliers are created as `pending_approval` with approval requests.
3. Approval requests are decided in a separate seeder step.
4. Connected goods are product variations.
5. Documents use the shared sample image.
6. Rating is stable per supplier.
