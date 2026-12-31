# Marketing Funnel Redesign — Implementation Guide

Status: **implemented (backend core); tests/seeders pending**
Audience: the implementing engineer/model. Read this file end-to-end before
writing code. Implement in the phase order in §15. Do not change locked
decisions without explicit approval.

Stack: Laravel 13, PHP 8.4, PostgreSQL, Sanctum `admin-api` guard.
All admin routes are under `/admin`, auth `auth:admin-api`, permission middleware
`dept.permission:<name>`. Responses use `App\Support\ApiResponse`
(`{ "data": ... }` / `{ "error": ... }`). Dates are Jalali on the wire.

---

## 0. File map (create / modify)

**Enums (`app/Enums/`)**
- Modify: `LeadStage.php`, `OrganizationalUnit.php`, `SalesMeetingStatus.php`.
- Create: `LeadType.php`, `InteractionType.php`.
- Keep: `PreferredInteractionType.php` (connection type), `OrderSize.php`,
  `PurchaseIntent.php`, `LeadPool.php`, `Industry.php`.

**Models (`app/Models/`)**
- Create: `LeadAssignment.php`, `LeadCategory.php`, `CustomerUserPhone.php`,
  `Note.php`, `LeadItem.php`, `LeadItemComponent.php`, `DataEntryRequest.php`.
- Modify: `Lead.php`, `Customer.php`, `CustomerUser.php`, `User.php`,
  `SalesMeeting.php`, `InputSource.php`, `PriceInquiryRequest.php`.
- Delete: `LeadNote.php`, `CustomerNote.php` (after migrating data).

**Actions (`app/Actions/`)**
- Create (`app/Actions/Crm/`): `ResolveLeadAssignmentAction.php`,
  `CheckUnitAvailabilityAction.php`, `AdvanceLeadFunnelAction.php`,
  `GenerateLeadCodeAction.php`, `ResolveEvaluationCustomerAction.php`.
- Create (`app/Actions/Lead/`): `CreateLeadItemAction.php`,
  `ProceedLeadItemsAction.php`, `SyncLeadItemPriceInquiriesAction.php`.
- Create (`app/Actions/DataEntry/`): `CreateDataEntryRequestAction.php`,
  `AssignDataEntryProductAction.php`.
- Create (`app/Actions/PriceInquiry/`): `CreatePriceInquiryForProductAction.php`.
- Modify: `SaveLeadAction`, `QualifyLeadAction`, `RequestLeadAction`,
  `RequestSalesLeadAction`, `CompleteLeadAction`, `FinalizeLeadAction`,
  `AdvanceLeadStageAction`, `InvoiceLeadAction`, `RejectLeadAction`,
  `ReviveLeadAction`, `ReturnLeadToPoolAction`, `SlaLeadAction`,
  `RecalculateLeadAction`, `AdvanceSalesMeetingStatusAction`,
  `GeneratePreInvoiceCodeAction` (rename to `GenerateLeadCodeAction`).
- Delete: `RejectCustomerAction`, `SyncLeadBundlesAction`.

**Controllers (`app/Http/Controllers/Admin/`)**
- Create: `LeadItemController.php`, `DataEntryRequestController.php`,
  `LeadCategoryController.php`, `CustomerAssignmentController.php`.
- Modify: `LeadController.php`, `CustomerController.php`,
  `SalePriceInquiryController.php`, `InputRequestController.php`,
  `PreInvoiceController.php`.

**Requests (`app/Http/Requests/`)**
- Create: `Lead/StoreLeadItemRequest.php`, `Lead/UpdateLeadItemRequest.php`,
  `Lead/ProceedLeadItemsRequest.php`, `Lead/AdvanceLeadRequest.php`,
  `Lead/StoreLeadCategoryRequest.php`, `Lead/UpdateLeadCategoryRequest.php`,
  `DataEntry/AssignDataEntryProductRequest.php`.
- Modify: `Lead/StoreLeadRequest.php`, `Lead/UpdateLeadRequest.php`,
  `Lead/CompleteLeadRequest.php`, `PreInvoice/StorePreInvoiceRequest.php`.

**Resources (`app/Http/Resources/`)**
- Create: `LeadItemResource.php`, `LeadItemComponentResource.php`,
  `DataEntryRequestResource.php`, `LeadCategoryResource.php`,
  `LeadAssignmentResource.php`, `CustomerUserPhoneResource.php`, `NoteResource.php`.
- Modify: `LeadResource.php`, `CustomerResource.php`, `SalesMeetingResource.php`.

**Config**
- Modify: `config/permissions.php`, `config/crm.php` (add
  `lead_unit_reservation_days`, `sla.marketing_hours`, `sla.sale_hours`).

**Migrations (`database/migrations/`)**
- Create: `*_create_lead_assignments_table.php`,
  `*_create_lead_categories_table.php`,
  `*_create_customer_user_phones_table.php`, `*_create_notes_table.php`,
  `*_create_lead_items_table.php`, `*_create_lead_item_components_table.php`,
  `*_create_data_entry_requests_table.php`,
  `*_alter_leads_for_funnel.php`, `*_alter_customers_for_funnel.php`,
  `*_alter_users_phone_nullable.php`, `*_alter_sales_meetings_drop_notes.php`,
  `*_alter_input_sources_add_flags.php`,
  `*_alter_price_inquiry_requests_add_lead_links.php`,
  `*_migrate_lead_stage_values.php`, `*_migrate_notes.php`,
  `*_migrate_lead_bundles_to_lead_items.php`,
  `*_migrate_organizational_units.php`, `*_backfill_lead_assignments.php`.

**Routes**
- Modify: `routes/api.php`.

---

## 1. Locked decisions (do not re-litigate)

1. 12 lead stages; 10 actions (§2).
2. Funnel advance is **manual** (`POST .../advance`); meeting status is informational.
3. Lead code generated at **3-2 → 4**; creating the pre-invoice moves **4 → 5**.
4. `prospector`/`negotiator` are **permissions**
   (`marketing.leads.prospector`, `marketing.leads.prospector-head`,
   `marketing.leads.prospector-manager`, `sales.leads.negotiate`).
5. Assignment binds admin ↔ `(customer, organization_unit)`; one active admin per
   pair; reservation window `config('crm.lead_unit_reservation_days')` (default 7)
   from **last release** (creation if never assigned); check at **evaluation**.
6. SLA is per assignment role: marketing expiry → release + marketing pool;
   sale expiry → release + `cold_pool`.
7. Customer: `is_active` replaces verify/reject; no deactivation reason.
8. One shared polymorphic `notes` table.
9. `users.phone_number` nullable; `customer_user_phones` for multiple numbers.
10. `trade_name` is the display name; search `trade_name` then `legal_name`.
11. Funnel 3-1: draft → preview → **proceed** (batch) → track (tabbed view).
12. `lead_items` replaces `lead_bundles`; bundle explosion is snapshotted.
13. Scoring unchanged (original 4 unit weights; new units 0).

---

## 2. Lead lifecycle — stages & actions

### 2.1 `LeadStage` enum (`app/Enums/LeadStage.php`)

```php
enum LeadStage: string
{
    case Lead = 'lead';
    case Funnel11 = 'funnel_1_1';
    case Funnel21 = 'funnel_2_1';
    case Funnel22 = 'funnel_2_2';
    case Funnel31 = 'funnel_3_1';
    case Funnel32 = 'funnel_3_2';
    case Funnel4 = 'funnel_4';
    case Funnel5 = 'funnel_5';
    case Invoiced = 'invoiced';
    case ColdPool = 'cold_pool';
    case DeathPool = 'death_pool';
    case Cancelled = 'cancelled';
}
```

- `label()`: `lead`=لید, `funnel_1_1`=Funnel 1, `funnel_2_1`=قیف ۲-۱,
  `funnel_2_2`=قیف ۲-۲, `funnel_3_1`=قیف ۳-۱, `funnel_3_2`=قیف ۳-۲,
  `funnel_4`=قیف ۴, `funnel_5`=قیف ۵, `invoiced`=فاکتور شده,
  `cold_pool`=استخر سرد, `death_pool`=استخر خاموش, `cancelled`=لغو شده.
- `completionPercent()`: lead 0, 1-1 10, 2-1 20, 2-2 30, 3-1 45, 3-2 55,
  4 75, 5 90, invoiced 100, terminals 0.
- `next()`: lead→1-1→2-1→2-2→3-1→3-2→4→5→invoiced; terminals null.
- `marketingStages()`: `lead`, `funnel_1_1`, `funnel_2_1`, `funnel_2_2`.
- `saleStages()`: `funnel_3_1`, `funnel_3_2`, `funnel_4`, `funnel_5`, `invoiced`.
- `slaStages()`: deprecated (SLA is per assignment); keep returning active stages
  for backward compatibility or remove usages.

### 2.2 Actions

| # | Action | From → To | Owner | Required data | Side effects |
|---|---|---|---|---|---|
| 1 | Lead creation | — → `lead` | Marketing (create) | creation fields | create customer + contact; auto-assign if prospector; open assignment |
| 2 | Evaluation | `lead` → `funnel_1_1` | Marketing (evaluate) | customer resolution + unit check | keep/assign customer, delete new |
| 3 | Data completion 1 | `funnel_1_1` → `funnel_2_1` | Marketing | receipt date, receiver, contact phone(s), position, industry, other industry, organization size, city, address, employees, org email, contact email | claim (open assignment) |
| 4 | Data completion 2 | `funnel_2_1` → `funnel_2_2` | Marketing | receiver 2 (reassign), order size, purchase intent, request category, request title | — |
| 5 | Data completion 3 (handoff) | `funnel_2_2` → `funnel_3_1` | Marketing | creation date, enterer, connection type, suggested date/time, description | release prospector, create meeting, lead becomes claimable by negotiator |
| 6 | Data completion 4 | `funnel_3_1` → `funnel_3_2` | Sale | receiver 3 (reassign), review info (action), product/goods completion | claim (open assignment) |
| 7 | Data completion 5 | `funnel_3_2` → `funnel_4` | Sale | purchase volume, purchase budget | generate lead code |
| 8 | Shop data completion | `funnel_4` (stay) | Sale/Shop | lead code, creation date, enterer, legal name, postal code, national id, economic code | customer data completion |
| 9 | Create pre-invoice | `funnel_4` → `funnel_5` | Sale | pre-invoice payload + lead code | create pre-invoice; move to `funnel_5` |
| 10 | Convert to invoice | `funnel_5` → `invoiced` | Sale/Finance | finance approval | `invoiced` |

- "receiver 2/3/3-1" are reassignments (assignment history), not fields.
- `POST /admin/leads/{lead}/advance` handles transitions 3–7 (data completion).
  Transition 2 = evaluation endpoint; 9 = pre-invoice creation; 10 = finance.
- **1-1 → 2-1 payload:** `phone`, `phone_type`, `phone_extension`,
  `organizational_position`, `contact_email`, `industry`, `other_industry`
  (required when `industry = other`), `organization_size`,
  `number_of_employees`, `organization_email`, `city_id`, `address_detail`
  (+ optional `address_name`, `postal_code`). The action writes the contact,
  customer and default address atomically. `order_size` is captured at 3-2 → 4,
  not here; receipt date/receiver are system-captured.

---

## 3. Enums (exact)

### 3.1 `LeadType` (`app/Enums/LeadType.php`)
```php
enum LeadType: string
{
    case Pull = 'pull';
    case Push = 'push';
    // label(): pull=دریافت, push=ارسال
}
```

### 3.2 `InteractionType` (`app/Enums/InteractionType.php`)
```php
enum InteractionType: string
{
    case Phone = 'phone';        // تلفنی
    case InPerson = 'in_person'; // حضوری
    case Direct = 'direct';      // مستقیم از طریق کانال
}
```

### 3.3 `PreferredInteractionType` (connection type, keep)
`showroom`=شوروم, `customer_site`=محل مشتری, `fast_track`=فست‌ترک.

### 3.4 `SalesMeetingStatus` (modify)
```php
enum SalesMeetingStatus: string
{
    case Scheduled = 'scheduled';
    case Completed = 'completed';
    case CustomerNoShow = 'customer_no_show';
    case ExpertNoShow = 'expert_no_show';
    case Cancelled = 'cancelled';
}
```
Remove `pending_decision` and `pre_invoice`. `next()`: scheduled→completed; others null.

### 3.5 `OrganizationalUnit` (30 values)
`hr` منابع انسانی, `public_relations` روابط عمومی, `marketing` مارکتینگ,
`sales` فروش, `procurement` تدارکات, `ceo_office` دفتر مدیرعامل, `finance` مالی,
`accounting` حسابداری, `legal` حقوقی, `it` فناوری اطلاعات, `operations` عملیات,
`planning` برنامه‌ریزی, `rnd` تحقیق و توسعه, `support` پشتیبانی,
`quality_control` کنترل کیفیت, `project_management` مدیریت پروژه,
`business_development` توسعه کسب‌وکار, `customer_affairs` امور مشتریان,
`security` حراست, `hse` HSE, `training` آموزش, `documentation` مستندسازی,
`administrative` اداری, `commercial` بازرگانی, `logistics` لجستیک,
`warehousing` انبارداری, `strategy` استراتژی, `supervision` نظارت,
`international_relations` روابط بین‌الملل, `protocol` تشریفات.

### 3.6 `OrderSize` (keep) — `large`/`medium`/`small`.
### 3.7 `PurchaseIntent` (keep) — the 5 values (Funnel 2-2 goal).
### 3.8 `LeadPool` (keep) — `first_pool`…`fifth_pool`.
### 3.9 `Industry` (keep) — 7 values.

---

## 4. Database schema (exact)

> Create order matters: `lead_categories` → `lead_items` → `lead_item_components`
> → `data_entry_requests`; `notes`, `lead_assignments`, `customer_user_phones`
> independent. `lead_items` has **no** `data_entry_request_id`; the link lives on
> `data_entry_requests.lead_item_id` (unique) to avoid a circular FK.

### 4.1 `lead_assignments`
```php
Schema::create('lead_assignments', function (Blueprint $table) {
    $table->id();
    $table->foreignId('lead_id')->constrained('leads')->cascadeOnDelete();
    $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
    $table->foreignId('customer_user_id')->nullable()->constrained('customer_user')->nullOnDelete();
    $table->string('organization_unit')->nullable();
    $table->foreignId('admin_id')->constrained('admins')->cascadeOnDelete();
    $table->string('role');            // prospector | negotiator
    $table->string('stage')->nullable();
    $table->timestamp('assigned_at');
    $table->timestamp('released_at')->nullable();
    $table->string('released_reason')->nullable(); // sla | handoff | manual | terminal
    $table->timestamp('deadline')->nullable();
    $table->integer('sla_minutes')->nullable();
    $table->timestamps();
    $table->index(['lead_id', 'released_at']);
    $table->index(['customer_id', 'organization_unit', 'released_at']);
});
// PostgreSQL partial unique index (active assignment per customer+unit):
DB::statement("CREATE UNIQUE INDEX lead_assignments_active_unit_unique
    ON lead_assignments (customer_id, organization_unit)
    WHERE released_at IS NULL");
```

### 4.2 `lead_categories`
```php
Schema::create('lead_categories', function (Blueprint $table) {
    $table->id();
    $table->string('name');
    $table->string('slug')->unique();
    $table->boolean('is_active')->default(true);
    $table->timestamps();
});
```

### 4.3 `customer_user_phones`
```php
Schema::create('customer_user_phones', function (Blueprint $table) {
    $table->id();
    $table->foreignId('customer_user_id')->constrained('customer_user')->cascadeOnDelete();
    $table->string('type');            // fixed | phone
    $table->string('number');
    $table->string('extension')->nullable(); // fixed only
    $table->boolean('is_default')->default(false);
    $table->timestamps();
    $table->index(['customer_user_id', 'is_default']);
});
```

### 4.4 `notes` (shared polymorphic)
```php
Schema::create('notes', function (Blueprint $table) {
    $table->id();
    $table->morphs('notable');          // notable_type, notable_id
    $table->string('title')->nullable();
    $table->text('body');
    $table->string('context')->nullable(); // stage/status at creation
    $table->foreignId('noted_by')->nullable()->constrained('admins')->nullOnDelete();
    $table->timestamps();
    $table->index(['notable_type', 'notable_id', 'created_at']);
});
```

### 4.5 `lead_items`
```php
Schema::create('lead_items', function (Blueprint $table) {
    $table->id();
    $table->foreignId('lead_id')->constrained('leads')->cascadeOnDelete();
    $table->string('type');            // product | bundle | custom_product | blueroom
    $table->foreignId('product_id')->nullable()->constrained('products')->nullOnDelete();
    $table->foreignId('bundle_id')->nullable()->constrained('bundles')->nullOnDelete();
    $table->string('custom_name')->nullable();
    $table->foreignId('custom_photo_media_id')->nullable()->constrained('media')->nullOnDelete();
    $table->decimal('quantity', 12, 2)->default(1);
    $table->string('status')->default('draft');
    $table->timestamps();
    $table->index(['lead_id', 'type']);
});
```

### 4.6 `lead_item_components`
```php
Schema::create('lead_item_components', function (Blueprint $table) {
    $table->id();
    $table->foreignId('lead_item_id')->constrained('lead_items')->cascadeOnDelete();
    $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
    $table->decimal('quantity', 12, 2)->default(1);
    $table->string('status')->default('pending_price'); // pending_price | priced | expired
    $table->timestamps();
    $table->unique(['lead_item_id', 'product_id']);
});
```

### 4.7 `data_entry_requests`
```php
Schema::create('data_entry_requests', function (Blueprint $table) {
    $table->id();
    $table->foreignId('lead_id')->constrained('leads')->cascadeOnDelete();
    $table->foreignId('lead_item_id')->unique()->constrained('lead_items')->cascadeOnDelete();
    $table->string('name');
    $table->foreignId('photo_media_id')->nullable()->constrained('media')->nullOnDelete();
    $table->decimal('quantity', 12, 2)->default(1);
    $table->string('status')->default('pending'); // pending | in_progress | done | cancelled
    $table->foreignId('assigned_to')->nullable()->constrained('admins')->nullOnDelete();
    $table->foreignId('product_id')->nullable()->constrained('products')->nullOnDelete();
    $table->foreignId('created_by')->nullable()->constrained('admins')->nullOnDelete();
    $table->timestamps();
    $table->index(['status']);
});
```

### 4.8 `leads` changes
- **Rename:** `preferred_interaction_type` → `connection_type`;
  `pre_invoice_code` → `lead_code`.
- **Add:** `created_by` (FK admins nullable), `lead_type` (string nullable),
  `interaction_type` (string nullable), `request_category_id`
  (FK `lead_categories` nullable), `request_title` (text nullable),
  `referrer_name` (string nullable), `referrer_phone` (string nullable),
  `other_channel_name` (string nullable).
- **Drop:** `is_outbound`, `interaction_status`, `deadline`, `sla_minutes`,
  `lead_goal`, `occasion`, `time_lead_needs_to_order`.
- **Keep:** `customer_id`, `customer_user_id`, `input_source_id`, `stage`, `pool`,
  `score`, `entered_stage_at`, `admin_id`, `order_size`, `total_budget`,
  `purchase_volume`, `purchase_intent`,
  `connection_type`, `showroom_slot_id`, `customer_site_suggested_date`,
  `customer_site_suggested_time`, `customer_site_address`,
  `customer_site_address_id`, `lead_code`, `final_info_submitted_at`,
  `follow_up_at`, `is_duplicate`, `is_correctable`, `rejection_*`, timestamps,
  softDeletes.

### 4.9 `customers` changes
- **Add:** `is_active` (bool default true), `other_industry` (string nullable),
  `organization_size` (string default `'small'`), `email` (string nullable).
- **Drop:** `is_verified`, `rejection_reason_id`, `rejection_reason_title`,
  `rejection_notes`, `organization_work_area`.
- **Keep:** `legal_name`, `trade_name`, `organization_type`, `website`,
  `national_id`, `economic_code`, `sepidar_code`, `industry`,
  `number_of_employees`, timestamps, softDeletes.

### 4.10 `users`
- `phone_number` → nullable (keep unique).

### 4.11 `sales_meetings`
- Drop `notes` (moved to `notes`). `status` values change (data only).

### 4.12 `input_sources`
- Add `requires_referrer` (bool default false), `requires_other_name` (bool default false).

### 4.13 `price_inquiry_requests`
- Add `lead_item_id` (FK `lead_items` nullable),
  `lead_item_component_id` (FK `lead_item_components` nullable).

---

## 5. Models

### New
- `LeadAssignment` — fillable all columns; casts `assigned_at`/`released_at`/
  `deadline` JalaliDateTime; relations `lead`, `customer`, `customerUser`, `admin`.
  Scopes: `active()` (`whereNull('released_at')`).
- `LeadCategory` — fillable `name`,`slug`,`is_active`; casts bool.
- `CustomerUserPhone` — fillable `customer_user_id`,`type`,`number`,`extension`,`is_default`.
- `Note` — fillable `notable_type`,`notable_id`,`title`,`body`,`context`,`noted_by`;
  relations `notable()` (morphTo), `author()` (Admin via `noted_by`).
- `LeadItem` — fillable `lead_id`,`type`,`product_id`,`bundle_id`,`custom_name`,
  `custom_photo_media_id`,`quantity`,`status`; relations `lead`, `product`,
  `bundle`, `components` (hasMany LeadItemComponent), `dataEntryRequest` (hasOne).
- `LeadItemComponent` — fillable `lead_item_id`,`product_id`,`quantity`,`status`;
  relations `leadItem`, `product`, `priceInquiryRequests`.
- `DataEntryRequest` — fillable all; relations `lead`, `leadItem`, `product`,
  `assignee` (Admin via `assigned_to`), `creator`.

### Modified
- `Lead` — update `#[Fillable]` (add new, remove dropped); casts: `stage`
  `LeadStage`, `lead_type` `LeadType`, `interaction_type` `InteractionType`,
  `connection_type` `PreferredInteractionType`, `order_size` `OrderSize`,
  `purchase_intent` `PurchaseIntent`; relations `assignments()` (hasMany),
  `items()` (hasMany LeadItem), `notes()` (morphMany Note), `leadCategory()`.
  Remove `deadline`/`sla_minutes` casts.
- `Customer` — fillable add `is_active`,`other_industry`,`organization_size`,
  `email`; remove `is_verified`,`rejection_*`,`organization_work_area`; casts
  `other_industry` `Industry`, `organization_size` `OrderSize`, `is_active` bool;
  relations `assignments()`, `notes()` (morphMany).
- `CustomerUser` — add `phones()` (hasMany CustomerUserPhone).
- `User` — `phone_number` nullable (no cast change).
- `SalesMeeting` — remove `notes` from fillable; `notes()` morphMany Note.
- `InputSource` — fillable add flags; casts bool.
- `PriceInquiryRequest` — fillable add `lead_item_id`,`lead_item_component_id`;
  relations `leadItem`, `leadItemComponent`.

---

## 6. Actions (behavior spec)

### 6.1 `CheckUnitAvailabilityAction`
`execute(int $customerId, ?string $organizationUnit, ?int $ignoreLeadId = null): bool`
- If `organizationUnit` is null → return false (unit required).
- If an **active** `lead_assignments` row exists for `(customer_id, organization_unit)`
  (and `lead_id != ignoreLeadId`) → false.
- Else, if any lead for `(customer_id, organization_unit)` has **no active
  assignment** and its `entered_stage_at` (or `created_at` if never assigned) is
  within `config('crm.lead_unit_reservation_days')` days → false.
- Else true.

### 6.2 `ResolveLeadAssignmentAction`
- `assign(Lead $lead, Admin $admin, string $role, string $stage): LeadAssignment`
  - `unit = $lead->customerUser?->organizational_unit?->value`; if null → throw
    `ValidationException` on `organization_unit`.
  - If `!CheckUnitAvailabilityAction->execute($lead->customer_id, $unit, $lead->id)`
    → throw `ValidationException` `organization_unit`:
    «this organization_unit has already an admin assigned».
  - Create `lead_assignments` (`assigned_at=now()`, `deadline=now()+sla_hours(role)`,
    `sla_minutes`), set `lead.admin_id = $admin->id`.
- `release(Lead $lead, string $reason): void`
  - Active assignment → `released_at=now()`, `released_reason=$reason`.
  - `lead.admin_id = null`.
- `slaHours(string $role): int` → `config("crm.sla.{$role}_hours", 24)`.

### 6.3 `AdvanceLeadFunnelAction`
`execute(Lead $lead, array $data): Lead`
- Determine `from = $lead->stage`, `to = $from->next()`; if null → no-op.
- Validate required data for `from` (see §2.2). Throw `ValidationException` on
  missing fields.
- Apply `$data` to the lead (only allowed fields per stage).
- Side effects:
  - `funnel_2_2 → funnel_3_1`: `ResolveLeadAssignmentAction->release($lead,'handoff')`;
    create `sales_meetings` (`route=connection_type`, `date`, `time`,
    `notes`→ a `Note` row, `status=scheduled`, `expert_id=null`).
  - `funnel_3_2 → funnel_4`: `GenerateLeadCodeAction->execute($lead)`.
- Update `stage`, `entered_stage_at=now()`.
- Return fresh lead.

### 6.4 `GenerateLeadCodeAction` (rename of `GeneratePreInvoiceCodeAction`)
- Idempotent: if `lead_code` set, return.
- Generate unique 5-digit numeric code into `leads.lead_code`.

### 6.5 `ResolveEvaluationCustomerAction`
`execute(Lead $lead, ?int $existingCustomerId): Lead`
- If `existingCustomerId` null → keep the auto-created customer.
- Else:
  - Load existing customer; `unit = $lead->customerUser?->organizational_unit`.
  - `CheckUnitAvailabilityAction->execute($existingCustomerId, $unit, $lead->id)`
    must be true, else `422 organization_unit`.
  - Re-link `customer_user` to the existing customer (update `customer_id` on the
    pivot; create if missing).
  - Set `lead.customer_id = $existingCustomerId`.
  - Soft-delete the auto-created customer if it has no other leads.
- Return lead.

### 6.6 `SaveLeadAction` (modify)
- On create: `stage=lead`, `entered_stage_at=now()`, `created_by=auth id`.
- Remove `is_outbound`, `lead_goal` from columns.
- After create: if the acting admin is a regular prospector
  (`LeadAccess::shouldAutoAssignOnCreate`) →
  `ResolveLeadAssignmentAction->assign($lead, $admin, 'prospector', 'lead')`.
  Head/manager create unassigned.
- Keep customer/contact resolution (create customer + contact). Do **not** call
  `SyncLeadBundlesAction` (removed).

### 6.7 `QualifyLeadAction` (modify)
- `approve(Lead $lead, LeadPool $pool, ?int $existingCustomerId = null)`:
  - `ResolveEvaluationCustomerAction->execute($lead, $existingCustomerId)`.
  - `stage=funnel_1_1`, `pool`, `entered_stage_at=now()`.
- `reject(...)`: `stage=death_pool` (unchanged).

### 6.8 `RequestLeadAction` / `RequestSalesLeadAction` (modify)
- Claim an unassigned lead in the appropriate marketing/sale stage:
  - marketing: any `marketingStages()` lead with `admin_id=null`.
  - sale: any `saleStages()` lead with `admin_id=null`.
- `ResolveLeadAssignmentAction->assign($lead, $admin, role, $lead->stage->value)`.
- No stage change on claim.

### 6.9 `CompleteLeadAction` (modify, handoff 2-2→3-1)
- Save final info; `stage=funnel_3_1`, `entered_stage_at=now()`,
  `final_info_submitted_at=now()`.
- `ResolveLeadAssignmentAction->release($lead,'handoff')`; `admin_id=null`.
- Create the sales meeting (route/date/time/notes) as in §6.3.
- Sync showroom slot (keep existing behavior).

### 6.10 `SlaLeadAction` (modify)
- Find active assignments with `deadline < now()`.
- prospector → release (`sla`), `admin_id=null`, lead stays in its marketing stage
  (claimable).
- negotiator → release (`sla`), `admin_id=null`, `stage=cold_pool`.
- Recompute score only (no lead deadline columns).

### 6.11 `RecalculateLeadAction` (modify)
- Recompute `score` only. Do not write `deadline`/`sla_minutes` (removed).

### 6.12 `TransitionInvoiceStatusAction` (modify)
- On `FinanceApproved`: set lead `stage=invoiced` (keep existing scheduling/design).

### 6.13 `CreatePreInvoiceAction` (modify)
- `resolveLead` by `lead_code`; guard `stage === funnel_4` (not `pre_invoice`).
- On success: set lead `stage=funnel_5`, `entered_stage_at=now()`,
  `pre_invoice_created_at=now()`; copy `lead_code` to `invoices.pre_invoice_code`.

### 6.14 `CancelPreInvoiceAction` (modify)
- Before conversion: set lead `stage=funnel_4`, clear `pre_invoice_created_at`
  (keep `lead_code` reusable).
- After conversion: `stage=cancelled` (unchanged).

### 6.15 `AdvanceSalesMeetingStatusAction` (modify)
- `scheduled → completed` only (via `CompleteSalesMeetingAction`). Remove
  `pre_invoice` step and lead-code generation.

### 6.16 `RejectLeadAction` / `ReviveLeadAction` / `ReturnLeadToPoolAction`
- Reject: `cold_pool` (sale) / `death_pool` (evaluation); release assignment.
- Revive / return-to-pool: `stage=funnel_1_1`, `admin_id=null`, release assignment.

### 6.17 Funnel 3-1 actions
- `CreateLeadItemAction->execute(Lead $lead, array $data): LeadItem`
  - Validate type + type-specific fields.
  - For `bundle`: explode via `BundleMaterialExplosion` with a default
    `BundleSelectionResolver` (no selections) → create `lead_item_components`
    (snapshot).
  - `status=draft`.
- `ProceedLeadItemsAction->execute(Lead $lead): array`
  - For each `draft` item:
    - product: if no valid systematic price → `CreatePriceInquiryForProductAction`
      (link `lead_item_id`).
    - bundle: for each component without valid price → create inquiry (link
      `lead_item_component_id`).
    - custom_product: create `data_entry_requests` (status `pending`).
    - blueroom: skip.
  - Set item `status` accordingly (`pending_price` / `awaiting_data_entry`).
  - Idempotent: skip items that already have an active inquiry/request.
- `SyncLeadItemPriceInquiriesAction->execute(LeadItem $item): void`
  - Re-run the proceed logic for one item (retry).
- `CreatePriceInquiryForProductAction->execute(Product $product, int $quantity,
  ?int $leadItemId, ?int $componentId, ?int $adminId): PriceInquiryRequest`
  - Extract `hasValidSystematicPrice` from `CreatePriceInquiryRequestAction`.
  - If valid price → no-op (return null).
  - If active request exists → no-op.
  - Else create `price_inquiry_requests` (24h) with the lead links.

### 6.18 Data entry actions
- `CreateDataEntryRequestAction->execute(LeadItem $item, ?int $adminId): DataEntryRequest`
  - Create `data_entry_requests` (`status=pending`, `name=custom_name`,
    `photo_media_id`, `quantity`, `lead_id`, `lead_item_id`, `created_by`).
- `AssignDataEntryProductAction->execute(DataEntryRequest $request, int $productId,
  int $adminId): DataEntryRequest`
  - Set `product_id`, `assigned_to`, `status=done`.
  - Create a price inquiry for the product (link `lead_item_id`).
  - Update the lead item `status` (`awaiting_supply_price` / `priced`).

---

## 7. Controllers & requests

### 7.1 `LeadController` (modify)
- `advance(AdvanceLeadRequest, Lead)` → `AdvanceLeadFunnelAction`.
- Remove `invoice`/`finalizeSalesLead`/`complete` duplication where superseded;
  keep `complete` mapped to the handoff action.

### 7.2 `LeadItemController` (new)
- `index(Lead)` → items grouped by type + `summary`.
- `show(Lead, LeadItem)` → single row (bundle: components + statuses).
- `store(StoreLeadItemRequest, Lead)` → `CreateLeadItemAction`.
- `update(UpdateLeadItemRequest, Lead, LeadItem)`.
- `destroy(Lead, LeadItem)` → delete + cancel linked inquiries.
- `proceed(ProceedLeadItemsRequest, Lead)` → `ProceedLeadItemsAction`.
- `sync(Lead, LeadItem)` → `SyncLeadItemPriceInquiriesAction`.

### 7.3 `DataEntryRequestController` (new)
- `index`, `show`, `assign(AssignDataEntryProductRequest)`, `cancel`.

### 7.4 `LeadCategoryController` (new)
- CRUD (`index`, `store`, `update`, `destroy`).

### 7.5 `CustomerAssignmentController` (new)
- `index(Customer)` → assignment history with filters `role`,
  `organization_unit`, `released_reason`.

### 7.6 `SalePriceInquiryController` (modify)
- Add `index(Request)` → list `price_inquiry_requests` with filters `lead_id`,
  `lead_item_id`, `product_id`, `status`; eager-load product, requester, quotes.

### 7.7 `CustomerController` (modify)
- Add `activate` / `deactivate` (set `is_active`).
- Remove reject/verify behavior.

### 7.8 Requests
- `StoreLeadItemRequest`: `type` in `product|bundle|custom_product|blueroom`;
  `product_id` required_if product; `bundle_id` required_if bundle;
  `custom_name` + `custom_photo_media_id` required_if custom_product; `quantity`
  numeric min 1.
- `UpdateLeadItemRequest`: `quantity` sometimes; type-specific fields sometimes.
- `ProceedLeadItemsRequest`: no body (or `item_ids[]` optional).
- `AdvanceLeadRequest`: stage-specific fields (validate in the action).
- `AssignDataEntryProductRequest`: `product_id` required exists products.
- `StoreLeadCategoryRequest`: `name` required; `is_active` bool.
- `StorePreInvoiceRequest`: `pre_invoice_code` → `exists:leads,lead_code`.

---

## 8. Resources

### `LeadResource` (modify)
- Add: `lead_type`, `lead_type_label`, `interaction_type`,
  `interaction_type_label`, `connection_type`, `connection_type_label`,
  `request_category` (`{id,name}`), `request_title`, `referrer_name`,
  `referrer_phone`, `other_channel_name`, `lead_code`, `created_by`,
  `next_action` (`{key,label,can_act}`), `shop_data_complete`,
  `can_create_pre_invoice`, `assignments` (when loaded).
- Remove: `is_outbound`, `interaction_status`, `lead_goal`, `deadline`,
  `sla_minutes` (or expose from active assignment).
- `organization_name` = `customer.trade_name ?? customer.legal_name`.

### `CustomerResource` (modify)
- Add `is_active`, `other_industry`, `organization_size`, `email`.
- Remove `is_verified`, `rejection_*`, `organization_work_area`.

### `SalesMeetingResource` (modify)
- Status new enum; remove `notes` (expose `notes` relation if loaded).

### New resources
- `LeadItemResource`: id, type, product/bundle/custom fields, quantity, status,
  `components` (when loaded), `data_entry_request`, `price_status`, `price`.
- `LeadItemComponentResource`: product, quantity, status, `price`, `badge`.
- `DataEntryRequestResource`: id, name, photo, quantity, status, product, assignee.
- `LeadCategoryResource`, `LeadAssignmentResource`, `CustomerUserPhoneResource`,
  `NoteResource`.

---

## 9. Routes (exact)

Add to `routes/api.php` inside the admin group.

### Leads
| Method | Path | Permission | Controller@action |
|---|---|---|---|
| PUT | `/admin/leads/{lead}` | `marketing.leads.edit` | `LeadController@update` |
| POST | `/admin/leads/{lead}/advance` | stage-based (`marketing.leads.edit` / `sales.leads.negotiate`) | `LeadController@advance` |
| GET | `/admin/leads/{lead}/items` | `sales.leads.negotiate` | `LeadItemController@index` |
| GET | `/admin/leads/{lead}/items/{item}` | `sales.leads.negotiate` | `LeadItemController@show` |
| POST | `/admin/leads/{lead}/items` | `sales.leads.negotiate` | `LeadItemController@store` |
| PUT | `/admin/leads/{lead}/items/{item}` | `sales.leads.negotiate` | `LeadItemController@update` |
| DELETE | `/admin/leads/{lead}/items/{item}` | `sales.leads.negotiate` | `LeadItemController@destroy` |
| POST | `/admin/leads/{lead}/items/proceed` | `sales.leads.negotiate` | `LeadItemController@proceed` |
| POST | `/admin/leads/{lead}/items/{item}/sync-price-inquiries` | `sales.leads.negotiate` | `LeadItemController@sync` |

### Selects / price inquiries
| Method | Path | Permission | Controller@action |
|---|---|---|---|
| GET | `/admin/sales/products` | `price-inquiries.view` | exists |
| GET | `/admin/sales/bundles` | `sales.leads.negotiate` | `SalePriceInquiryController@bundles` (new) |
| GET | `/admin/sales/price-inquiries` | `price-inquiries.view` | `SalePriceInquiryController@index` (new) |
| GET | `/admin/sales/price-inquiries/{id}` | `price-inquiries.view` | exists |

### Data entry
| Method | Path | Permission | Controller@action |
|---|---|---|---|
| GET | `/admin/data-entry-requests` | `data-entry-requests.view` | `DataEntryRequestController@index` |
| GET | `/admin/data-entry-requests/{request}` | `data-entry-requests.view` | `DataEntryRequestController@show` |
| POST | `/admin/data-entry-requests/{request}/assign` | `data-entry-requests.manage` | `DataEntryRequestController@assign` |
| POST | `/admin/data-entry-requests/{request}/cancel` | `data-entry-requests.manage` | `DataEntryRequestController@cancel` |

### Lead categories
| Method | Path | Permission |
|---|---|---|
| GET | `/admin/lead-categories` | `marketing.settings.view` |
| POST/PUT/DELETE | `/admin/lead-categories` | `marketing.settings.manage` |

### Customer
| Method | Path | Permission |
|---|---|---|
| GET | `/admin/customers/{customer}/assignments` | `crm.customers.view` |
| POST | `/admin/customers/{customer}/activate` | `crm.customers.edit` |
| POST | `/admin/customers/{customer}/deactivate` | `crm.customers.edit` |

---

## 10. Permissions (`config/permissions.php`)

Add under `marketing`:
- `marketing.settings.view` / `marketing.settings.manage` — input sources and lead categories.
- `marketing.leads.pools.view` / `marketing.leads.pools.manage` — lead/cold/death pools.
- `marketing.leads.prospector` — «پیش‌برنده»
- `marketing.leads.prospector-head` — «سرپرست پیش‌برندگان»
- `marketing.leads.prospector-manager` — «مدیر پیش‌برندگان»
- `marketing.showroom-slots.view` / `marketing.showroom-slots.manage` — showroom slots.

Add under `sales`:
- `sales.leads.negotiate` — «مذاکره‌کننده»

Keep `marketing.leads.evaluate`, `crm.customers.*`, `price-inquiries.*`,
`products.view`, `products.manage`, `products.manage.own`, `data-entry-requests.view`, `data-entry-requests.manage`.

**Assignment:** `marketing.leads.prospector-manager` is not assignable to a lead.
Prospector pickers list `marketing.leads.prospector` and
`marketing.leads.prospector-head` only.

---

## 11. Data migrations (exact)

1. `leads.stage`:
   `lead→lead`, `base_pool→funnel_1_1`, `assigned_to_admin→funnel_2_1`,
   `reached_to_sale→funnel_2_2`, `sale_assigned→funnel_3_1`,
   `sale_manager→funnel_3_2`, `pre_invoice→funnel_5`, `invoiced→invoiced`,
   `cold_pool`/`death_pool`/`cancelled` unchanged.
2. `lead_notes` + `customer_notes` → `notes`:
   - lead note: `notable_type=App\Models\Lead`, `notable_id=lead_id`,
     `title`, `body`, `context=lead_stage`, `noted_by`, `created_at`.
   - customer note: `notable_type=App\Models\Customer`, `notable_id=customer_id`,
     `body`, `context=null`, `noted_by=created_by`, `created_at`.
   - Drop `lead_notes`, `customer_notes`.
3. `customer_user.organizational_unit`: `marketing_pr→marketing`,
   `procurement_other→procurement`.
4. `customers.is_verified` → drop; `is_active` default true.
5. `leads.pre_invoice_code` → `lead_code` (rename).
6. `lead_bundles` → `lead_items` (`type=bundle`, `bundle_id`, `quantity`,
   `status=draft`); drop `lead_bundles`.
7. Backfill `lead_assignments` from existing `leads.admin_id` (best-effort:
   role = marketing if stage in marketingStages else negotiator; `assigned_at =
   entered_stage_at ?? created_at`; `released_at=null`).

---

## 12. Funnel 3-1 — detailed

### 12.1 Flow
1. **Draft:** `POST /admin/leads/{lead}/items` creates `lead_items` (`status=draft`).
   Bundle rows explode immediately into `lead_item_components` (snapshot).
2. **Preview:** `GET /admin/leads/{lead}/items` returns rows grouped by type +
   `summary` (`products_pending_price`, `custom_products_pending_data_entry`,
   `bundles_count`, etc.).
3. **Proceed:** `POST /admin/leads/{lead}/items/proceed` batch-creates the needed
   `price_inquiry_requests` and `data_entry_requests` (idempotent).
4. **Track:** tabbed view (Products / Bundles / Custom products).

### 12.2 Statuses
| Entity | Statuses |
|---|---|
| `lead_items` | `draft`, `pending_price`, `priced`, `awaiting_data_entry`, `awaiting_supply_price`, `ready`, `cancelled` |
| `lead_item_components` | `pending_price`, `priced`, `expired` |
| `data_entry_requests` | `pending`, `in_progress`, `done`, `cancelled` |

### 12.3 Price inquiry creation
- Valid-price check = `CreatePriceInquiryRequestAction::hasValidSystematicPrice`
  (extract to `CreatePriceInquiryForProductAction`).
- Product row: one inquiry linked to `lead_item_id`.
- Bundle row: one inquiry per component without valid price, linked to
  `lead_item_component_id`.
- Custom product: inquiry created after data entry is `done`.

### 12.4 Data entry
- Created on proceed for `custom_product` rows.
- Data-entry admin creates the product normally (`products.manage` / `products.manage.own`), then
  `POST /admin/data-entry-requests/{request}/assign` (`data-entry-requests.manage`) with `product_id` →
  `status=done` + create inquiry.

### 12.5 Tracking contract
- `GET /admin/leads/{lead}/items?type=product|bundle|custom_product` → tabbed.
- `GET /admin/leads/{lead}/items/{item}` → bundle single page: components with
  `status` (`pending_price`/`priced`/`expired`), `price`, and a `priced` badge.
- Custom product row exposes `data_entry_status` + `price_status`.

---

## 13. Edge cases & rules

- **Unit required:** `customer_user.organizational_unit` must be set at creation;
  assignment without it → `422`.
- **Multiple contacts, same unit:** blocked (per customer+unit).
- **Admin bound to many units:** allowed.
- **Concurrency:** partial unique index + `lockForUpdate` on claim/assign.
- **Auto-created customer at creation:** if a prospector is auto-assigned, the
  binding is on the new customer's unit; evaluation may move it to an existing
  customer (re-check unit availability).
- **Prospector released on handoff**; negotiator claims separately.
- **SLA:** per assignment; marketing→pool, sale→cold.
- **Blueroom:** accepted, no processing.
- **`trade_name`** is the display name; search `trade_name` then `legal_name`.
- **Scoring:** unchanged (original 4 unit weights; new units 0).

---

## 14. Scoring (`app/Support/LeadScoreCalculator.php`)

No change. Keep weights for `industry`, `organizational_unit`
(`marketing_pr=10`, `hr=9`, `ceo=8`, `procurement_other=4`), `organizational_position`,
`order_size`, `purchase_intent`. New units contribute 0.

---

## 15. Implementation order (phases)

1. **Enums + base migrations**: `LeadStage`, `OrganizationalUnit`,
   `LeadType`, `InteractionType`, `SalesMeetingStatus`; `leads`/`customers`/
   `users`/`sales_meetings`/`input_sources` alters.
2. **Shared notes + phones**: `notes`, `customer_user_phones`,
   `users.phone_number` nullable; migrate notes.
3. **Assignments**: `lead_assignments`, `CheckUnitAvailabilityAction`,
   `ResolveLeadAssignmentAction`, SLA, mutual-exclusivity check.
4. **Customer**: `is_active`, `other_industry`, `organization_size`, `email`;
   remove verify/reject; activate/deactivate routes.
5. **Lead fields**: `created_by`, `lead_type`, `interaction_type`,
   `request_category_id`, `request_title`, `lead_code`, referrer/other channel,
   `connection_type` rename, removals; `lead_categories`; `input_sources` flags.
6. **Funnel 3-1**: `lead_items`, `lead_item_components`, `data_entry_requests`,
   price-inquiry links, `proceed`, tabbed tracking resources.
7. **Routes / controllers / requests / resources**.
8. **Data migrations + backfill**.
9. **Tests** (see §16).
10. **Update `docs/` + FE brief** (see §17).

Each phase must pass its tests before the next.

---

## 16. Testing

- **Lead lifecycle**: create → evaluate → advance through 1-1…4 → pre-invoice →
  invoiced; each transition validates required data and side effects.
- **Assignment binding**: one active admin per (customer, unit); reservation
  window; evaluation check; concurrency (two claims).
- **SLA**: marketing expiry → pool; sale expiry → cold.
- **Mutual exclusivity**: assigning both permissions → 422.
- **Customer**: activate/deactivate; no verify/reject; `trade_name` display.
- **Notes**: create/list for lead, customer, meeting; `context` captured.
- **Phones**: nullable `users.phone_number`; multiple `customer_user_phones`.
- **Funnel 3-1**: draft rows; bundle explosion snapshot; proceed creates the
  right inquiries/data entry; idempotency; tracking statuses; bundle single page.
- **Pre-invoice**: guard `funnel_4`; moves to `funnel_5`; `lead_code` copied.
- **Data migrations**: old stages/notes/units/bundles map correctly.

---

## 17. Docs & FE brief

- Update `docs/flows/13-crm-leads.md`, `14-crm-customers.md`,
  `16-sales-meetings.md`, `19-pre-invoice-to-invoice.md`,
  `25-price-inquiries.md`, `27-invoice-cancellation.md`,
  `roles-permissions.md`, and the top-level docs touched by the changes.
- Produce a **text-only FE brief** covering: new stage values, `next_action`,
  `lead_code`, tabbed Funnel 3-1 view, statuses/badges, meeting statuses,
  customer activate/deactivate, removed filters (`is_outbound`, `is_verified`),
  `pre_invoice_code` → `lead_code` on leads.

---

## 18. Open / parked

- `blueroom` processing (coming soon) — accepted as a row type, no processing yet.
- Scoring intentionally unchanged (original 4 unit weights; new units 0).

---

## 19. Response contracts (v2)

### `LeadResource` (list/show)
```
id, full_name, organization_name (trade_name ?? legal_name),
customer_id, customer_user_id,
customer {id, legal_name, trade_name} | null,
organizational_unit, organizational_unit_label,
organizational_position, organizational_position_label,
phone, phone_type, phone_type_label, phone_extension,
phones[] {id, type, type_label, number, extension, is_default}, email,
input_source {id,name} | null,
industry, industry_label,
admin_id, admin {id, full_name, email} | null,
stage, stage_label, pool, pool_label, score, level, level_label,
completion_percent,
lead_type, lead_type_label,
interaction_type, interaction_type_label,
connection_type, connection_type_label,
request_category {id,name} | null,
request_title, referrer_name, referrer_phone, other_channel_name,
lead_code, created_by,
total_budget, purchase_volume, purchase_intent, purchase_intent_label,
order_size, order_size_label,
showroom_slot_id, customer_site_suggested_date, customer_site_suggested_time,
customer_site_address, customer_site_address_id,
next_action {key, label, can_act},
shop_data_complete, can_create_pre_invoice,
items [LeadItemResource] (when loaded),
rejection_reason_id, rejection_reason_title, rejection_notes,
created_at, updated_at
```
`next_action.key`: `evaluate` (lead), `complete_data` (1-1…3-2),
`complete_shop_data` / `copy_lead_code` (funnel_4), `create_pre_invoice`
(funnel_5), `view` (terminal).
`shop_data_complete` = customer `legal_name` + `national_id` + `economic_code`
all set. `can_create_pre_invoice` = `stage === funnel_4`.

### `GET /admin/leads/{lead}/items?type=`
```
{ items: [LeadItemResource], summary: {
    products, bundles, custom_products, pending_price, awaiting_data_entry
} }
```
`type` optional (`product|bundle|custom_product`); omitted = all.

### `LeadItemResource`
```
id, type, product {id,name}|null, bundle {id,name}|null,
custom_name, custom_photo_media_id, quantity, status, price_status,
components [LeadItemComponentResource] (when loaded),
data_entry_request DataEntryRequestResource|null (when loaded)
```

### `LeadItemComponentResource`
```
id, product {id,name}|null, quantity, status, price_status
```

### `DataEntryRequestResource`
```
id, name, photo_media_id, quantity, status, product {id,name}|null, assigned_to
```

### `LeadCategoryResource`
```
id, name, slug, is_active
```

### `LeadAssignmentResource`
```
id, lead_id, customer_id, organization_unit, admin_id,
admin {id, full_name}|null, role, stage,
assigned_at, released_at, released_reason
```

### `NoteResource` (lead notes)
```
id, title, body, context, side, stage, lead_code, noted_by,
author {id, full_name}|null, created_at
```

### `CustomerResource`
```
id, legal_name, trade_name, organization_type, website, national_id,
sepidar_code, industry, industry_label, other_industry, other_industry_label,
organization_size, organization_size_label, economic_code, number_of_employees,
email, is_active, addresses[], relations[], wallet {balance}, created_at, updated_at
```

### `SalesMeetingResource`
```
id, lead_id, lead {id, full_name, organization_name, lead_code}|null,
expert {id, full_name}|null, route, date, time, status, status_label,
completion_percent, result, no_show_reason
```
