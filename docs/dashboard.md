# Dashboard & widgets - API contract

- Flow ID: `admin.dashboard`
- Status: canonical
- Audience: Admin frontend (`/dashboard`, `/dashboard/settings`)
- Base path: `/admin`
- Auth: `auth:admin-api`
- Related docs: `docs/roles-permissions.md`, `docs/flows/00-README.md`

## Purpose

Per-role dashboard layout storage, a widget catalog, a resolved viewer dashboard,
and date-bucketed chart aggregate endpoints. The permission model is
**permission-based**, not module-based. Widget keys are stable immutable slugs;
the frontend owns labels, icons and chart rendering by key.

## Data model

`role_dashboard_layouts` (migration
`2026_12_28_000005_create_role_dashboard_layouts_table`):

- `id`
- `role_id` (unique FK -> `roles.id`, cascade delete)
- `widgets` (`jsonb`, default `[]`) - ordered array of `{ "key": string, "size": string }`
- `timestamps`

Rules:

- A row that exists means the role layout is **configured**. `widgets = []` is a
  **saved-empty** layout and is distinct from an unconfigured role (no row).
- A role layout can be read with `configured = false` (never saved) or
  `configured = true` with `widgets = []` (saved empty).
- Layout resolution for a viewer recurses over the admin's global roles in
  ascending `roles.id` order. Roles without a layout row contribute nothing.
- `size` is a span token against a 12-column grid:

| Span | Columns |
|---|---|
| `sm` | 3 |
| `md` | 4 |
| `lg` | 6 |
| `xl` | 12 |

The catalog is defined in `config/dashboard_widgets.php` and exposed through
`App\Support\DashboardWidgetCatalog`. Save validation and read-time filtering use
the same catalog.

### Permission matching

- `required_permissions` is an **anyOf** list. A role/viewer satisfies a widget
  when it holds any listed permission **or that permission's `.own` variant**
  (e.g. `suppliers.view.own` satisfies `suppliers.view`).
- Save validation uses the **target role's own permissions**. A role named
  `super-admin` bypasses permission matching.
- `excluded_roles` (optional, additive in the catalog) lists role slugs that
  never satisfy the widget even when they hold `required_permissions`.
  `super-admin` bypasses the exclusion. Validation and read-time filtering both
  reject/omit the widget for an excluded role.
- Read-time filtering uses the **viewer's effective permissions**: role
  permissions + direct permissions + derived permissions (`sales.leads.super-negotiator`
  grants `marketing.leads.view`). Super-admin bypasses this filter and sees the
  stored layout as-is.
- If a viewer loses a permission after a layout was saved, the widget is
  silently omitted on read; the stored layout is not modified.

## 1. Widget catalog

`GET /admin/widgets/dashboard` - any authenticated admin (`auth:admin-api`).

Response `200`:

```json
{
  "data": {
    "widgets": [
      {
        "key": "leads.stats",
        "label": "آمار لیدها",
        "type": "metric",
        "required_permissions": ["marketing.leads.view", "marketing.leads.manage"],
        "default_span": "md",
        "allowed_spans": ["sm", "md", "lg", "xl"],
        "data_endpoint": "GET /admin/leads/stats",
        "notes": "..."
      }
    ]
  },
  "meta": {
    "spans": { "sm": 3, "md": 4, "lg": 6, "xl": 12 }
  }
}
```

Fields:

- `key` - stable immutable slug. Never rename; add a new key instead.
- `label` - fallback display label (frontend may override by key).
- `type` - one of `metric`, `chart`, `table`, `list`.
- `required_permissions` - anyOf list (see permission matching above).
- `excluded_roles` - optional list of role slugs that never satisfy the widget
  (e.g. `crm.cartable.*` excludes `crm-manager`, `sales_meetings.stats` excludes
  `sales-manager`). Present in the catalog response for those widgets.
- `default_span`, `allowed_spans` - span tokens `sm|md|lg|xl`.
- `data_endpoint` - endpoint the widget calls (path; query hints included in
  the catalog notes/table below).
- `notes` - human-readable data/scope notes.

Any authenticated admin may call this endpoint so the frontend can build the
configurator's widget picker and label map.

## 2. Resolved viewer dashboard

`GET /admin/dashboard` - any authenticated admin (`auth:admin-api`).

Response `200`:

```json
{
  "data": {
    "configured": true,
    "widgets": [
      { "key": "leads.stats", "size": "md" },
      { "key": "leads.trend", "size": "lg" }
    ]
  }
}
```

Resolution order (numbered):

1. Load the acting admin's global `admin-api` roles ordered by `roles.id`
   ascending.
2. Skip roles without a saved layout row (unconfigured).
3. For each layout that exists (including a saved-empty layout), set
   `configured = true`. Iterate stored widgets in saved order. Append a widget
   only if its key has not been seen yet (first occurrence wins for both
   position and `size`). Duplicate keys across roles are dropped.
4. Drop keys that are no longer in the catalog.
5. Drop widgets the viewer's effective permissions do not satisfy (anyOf +
   `.own`, derived permissions included). Super-admin bypasses this filter.
6. Return `{ configured, widgets }`. `configured` is `false` only when none of
   the admin's roles has a layout row (no roles or all unconfigured). It stays
   `true` for a saved-empty layout even if permission filtering removes every
   widget. For a viewer with only unconfigured roles (or no roles), `widgets`
   is `[]`; saved-empty also returns `widgets: []` with `configured: true`.
   For a super-admin, the stored layout is used as-is - there is no fallback to
   the full catalog (`configured` reflects whether the super-admin role has a
   saved layout, e.g. `true` after seeding, including when saved-empty).

## 3. Read a role layout (configurator)

`GET /admin/roles/{role}/dashboard` - permission `admins.roles.view` or
`admins.roles.assign` (also enforced by `RolePolicy::view`).

- `{role}` is a global `admin-api` role id. Unknown role -> `404`.
- `403` when the acting admin has neither permission.

Response `200`:

```json
{
  "data": {
    "role_id": 4,
    "role_name": "marketing-viewer",
    "configured": false,
    "widgets": []
  }
}
```

- `configured = false` when the role has never saved a layout.
- Saved order is returned as-is, **including** keys whose permission the role
  currently does not hold (so the UI can show them for removal).
- Keys no longer present in the catalog are omitted from `widgets`.
- A saved-empty layout returns `configured = true` and `widgets = []`.

## 4. Save a role layout (configurator)

`PUT /admin/roles/{role}/dashboard` - permission `admins.roles.assign`
(also `RolePolicy::update`).

Request:

```json
{
  "widgets": [
    { "key": "leads.stats" },
    { "key": "leads.trend", "size": "xl" }
  ]
}
```

- `widgets` is required and must be an array (an empty array is valid and saves a
  configured-empty layout).
- Every item is `{ "key": string, "size"?: string|null }`.
- `size` is optional/null and defaults to the widget's `default_span`.
- Validation (`422`) keys:
  - `widgets.i.key` - unknown key, duplicate key, target role is in the widget's
    `excluded_roles`, or target role does not satisfy the widget's
    `required_permissions` (`.own` counts; target role named `super-admin`
    bypasses both checks).
  - `widgets.i.size` - size not in that widget's `allowed_spans` (allowed values
    are a subset of `sm|md|lg|xl`).
- Unknown role -> `404`. Missing `admins.roles.assign` -> `403`.
- State change: upserts the `role_dashboard_layouts` row for the role with the
  normalized ordered widgets (`configured = true`).

Response `200`: same role-layout payload as step 3, with `configured = true` and
the saved `widgets` in request order.

## 5. Reset a role layout (configurator)

`DELETE /admin/roles/{role}/dashboard` - permission `admins.roles.assign`.

- Deletes the role's `role_dashboard_layouts` row (idempotent when already
  unconfigured). Unknown role -> `404`.
- Response `200`:

```json
{
  "data": {
    "role_id": 4,
    "role_name": "marketing-viewer",
    "configured": false,
    "widgets": []
  }
}
```

Note: unlike most delete endpoints that return `204`, this endpoint returns
`200` with the reset role layout payload.

## 6. Dashboard settings screen («تنظیمات داشبورد»)

- Screen: tab inside `/dashboard/settings`.
- Read access: `admins.roles.view` or `admins.roles.assign`.
- Edit access: `admins.roles.assign`.
- The picker builds its widget list from `GET /admin/widgets/dashboard`. A widget
  the target role does not satisfy can be displayed disabled; the backend
  rejects it with `422` if submitted.
- Saving an empty selection creates a saved-empty layout (`configured = true`).
  Deleting/resetting returns the role to `configured = false`.
- Unconfigured roles show an empty dashboard for viewers (not all widgets).

## 7. Chart aggregate endpoints

Shared contract for date-bucketed trends (UTC):

- `GET /admin/leads/trend`
- `GET /admin/production-batches/trend`
- `GET /admin/pre-invoices/trend` (requires `type=pre_invoice|invoice`)

Query parameters:

| Param | Rules | Default |
|---|---|---|
| `from` | `Y-m-d` date | `to - 29 days` |
| `to` | `Y-m-d` date, >= `from` | today (UTC) |
| `bucket` | `day` \| `week` \| `month` | `day` |
| `type` | required for `/pre-invoices/trend`: `pre_invoice` \| `invoice` | - |

Bucket semantics:

- All date math and grouping use UTC.
- `day`: label is `YYYY-MM-DD`.
- `week`: aligned outward to Monday-Sunday; label is the Monday date
  (`YYYY-MM-DD`).
- `month`: aligned outward to full calendar months; label is the first day of
  the month (`YYYY-MM-DD`).
- For `week`/`month` the aligned range can extend beyond the requested
  `from`/`to`; the response `from`/`to` reflect the widened range.
- Every bucket in the range is returned, zero-filled when no rows exist.
- `total` is the sum across all buckets.

Response `200`:

```json
{
  "data": {
    "from": "2026-01-10",
    "to": "2026-01-12",
    "bucket": "day",
    "series": [
      { "bucket": "2026-01-10", "total": 1 },
      { "bucket": "2026-01-11", "total": 1 },
      { "bucket": "2026-01-12", "total": 0 }
    ],
    "total": 2
  }
}
```

`GET /admin/pre-invoices/trend` adds `"type": "pre_invoice" | "invoice"` to the
`data` object and filters rows by the pre-invoice/invoice base query.

Gates and scope:

- `GET /admin/leads/trend`: same route permission gate as
  `GET /admin/leads/stats` (`marketing.leads.view|manage|pools.view|prospector|prospector-head|prospector-manager|sales.leads.super-negotiator|crm.leads.cartable.view|manage|manage.own`), scoped
  by `LeadAccess::scopeLeadsForView`.
- `GET /admin/production-batches/trend`: `production.batches.view` or
  `production.batches.manage`.
- `GET /admin/pre-invoices/trend`:
  - `type=pre_invoice` requires `SaleAccess::canViewPreInvoicesAll` or
    `SaleAccess::canManagePreInvoicesOwn`, scoped by
    `SaleAccess::scopeInvoiceList(..., 'pre_invoice')`.
  - `type=invoice` requires `SaleAccess::canViewInvoicesAll` or
    `SaleAccess::canManageInvoicesOwn`, scoped by
    `SaleAccess::scopeInvoiceList(..., 'invoice')`.
  - `403` when the viewer lacks the requested type's access.

Validation errors (`422`):

- `from`/`to` not `Y-m-d` -> `from` / `to`.
- `to` before `from` -> `to`.
- `bucket` not `day|week|month` -> `bucket`.
- missing/invalid `type` on pre-invoice trend -> `type`.

Frontend must use these aggregate endpoints for trend charts and must not compute
trends by fetching full lists.

## Widget catalog (final)

All keys below are part of the catalog in `config/dashboard_widgets.php`.
`required_permissions` is anyOf (an `.own` variant also satisfies the listed
permission). `excluded_roles` (when present) blocks the listed roles; see the
notes column for the excluded widgets.

| Key | Label | Type | Spans (default / allowed) | Required permissions | Data endpoint |
|---|---|---|---|---|---|
| `leads.stats` | آمار لیدها | `metric` | `md` / `sm,md,lg,xl` | `marketing.leads.view`, `marketing.leads.manage`, `marketing.leads.pools.view`, `marketing.leads.prospector`, `marketing.leads.prospector-head`, `marketing.leads.prospector-manager`, `sales.leads.super-negotiator`, `crm.leads.cartable.view`, `crm.leads.cartable.manage`, `crm.leads.cartable.manage.own` | `GET /admin/leads/stats` |
| `leads.by_stage` | لیدها بر اساس مرحله | `chart` | `lg` / `md,lg,xl` | same as `leads.stats` | `GET /admin/leads/stats` |
| `leads.trend` | روند ثبت لیدها | `chart` | `lg` / `md,lg,xl` | same as `leads.stats` | `GET /admin/leads/trend?from=&to=&bucket=day\|week\|month` |
| `leads.table` | آخرین لیدها | `table` | `xl` / `md,lg,xl` | same as `leads.stats` | `GET /admin/leads?per_page=` |
| `input_requests.table` | صف ارزیابی ورودی | `table` | `xl` / `md,lg,xl` | `marketing.input-requests.view`, `marketing.input-requests.manage` | `GET /admin/input-requests?per_page=` |
| `crm.cartable.stats` | آمار کارتابل CRM | `metric` | `md` / `sm,md,lg,xl` | `crm.leads.cartable.view`, `crm.leads.cartable.manage`, `crm.leads.cartable.manage.own` (excluded: `crm-manager`) | `GET /admin/crm/leads/stats` |
| `crm.cartable.table` | کارتابل لیدهای CRM | `table` | `xl` / `md,lg,xl` | same as `crm.cartable.stats` (excluded: `crm-manager`) | `GET /admin/crm/leads/my?per_page=` |
| `suppliers.stats` | وضعیت تامین‌کنندگان | `chart` | `md` / `md,lg,xl` | `suppliers.view`, `supply.manager`, `supply.printed-manager`, `supply.officer`, `supply.printed-officer`, `approvals.view` | `GET /admin/suppliers/stats` |
| `suppliers.table` | تامین‌کنندگان | `table` | `xl` / `md,lg,xl` | same as `suppliers.stats` | `GET /admin/suppliers?per_page=` |
| `inquiries.stats` | وضعیت استعلام‌ها | `chart` | `md` / `md,lg,xl` | `supply.manager`, `supply.printed-manager`, `supply.officer`, `supply.printed-officer`, `sales.price-inquiries.view`, `sales.price-inquiries.manage`, `price-inquiries.view`, `price-inquiries.manage`, `suppliers.view`, `suppliers.create`, `suppliers.edit`, `suppliers.delete` | `GET /admin/inquiries/stats` |
| `pre_invoices.table` | پیش‌فاکتورها | `table` | `xl` / `md,lg,xl` | `sales.pre-invoices.view`, `sales.pre-invoices.manage`, `sales.pre-invoices.manage.own` | `GET /admin/pre-invoices?type=pre_invoice&per_page=` |
| `pre_invoices.trend` | روند پیش‌فاکتورها | `chart` | `lg` / `md,lg,xl` | same as `pre_invoices.table` | `GET /admin/pre-invoices/trend?type=pre_invoice&from=&to=&bucket=day\|week\|month` |
| `invoices.table` | فاکتورها | `table` | `xl` / `md,lg,xl` | `sales.invoices.view`, `sales.invoices.manage`, `sales.invoices.manage.own` | `GET /admin/pre-invoices?type=invoice&per_page=` |
| `invoices.trend` | روند فاکتورها | `chart` | `lg` / `md,lg,xl` | same as `invoices.table` | `GET /admin/pre-invoices/trend?type=invoice&from=&to=&bucket=day\|week\|month` |
| `sales_meetings.stats` | آمار جلسات فروش | `metric` | `md` / `sm,md,lg,xl` | `sales.leads.negotiate`, `sales.leads.super-negotiator` (excluded: `sales-manager`) | `GET /admin/sales-meetings/stats` |
| `production_batches.stats` | وضعیت بچ‌های تولید | `chart` | `md` / `md,lg,xl` | `production.batches.view`, `production.batches.manage` | `GET /admin/production-batches/stats` |
| `production_batches.trend` | روند تولید بچ‌ها | `chart` | `lg` / `md,lg,xl` | same as `production_batches.stats` | `GET /admin/production-batches/trend?from=&to=&bucket=day\|week\|month` |
| `deliveries.qualification_stats` | آمار ارزیابی تحویل | `metric` | `md` / `sm,md,lg,xl` | `production.deliveries.view`, `production.deliveries.manage`, `crm.happy-calls.view`, `crm.happy-calls.evaluate` | `GET /admin/deliveries/qualification-stats` |
| `happy_calls.manager.table` | هپی‌کال‌های در انتظار تخصیص | `table` | `xl` / `md,lg,xl` | `crm.happy-calls.manage` | `GET /admin/happy-calls/manager?per_page=` |
| `operation_decisions.stats` | تصمیم‌های عملیات | `metric` | `md` / `sm,md,lg,xl` | `operation-decisions.view` | `GET /admin/operation-decisions/stats` |
| `sale_pricing.stats` | آمار قیمت‌گذاری فروش | `metric` | `md` / `md,lg,xl` | `sale-pricing.view` | `GET /admin/sale-pricing/stats` |
| `finance.approval_queue.table` | صف تایید مالی | `table` | `xl` / `md,lg,xl` | `finance.pre-invoices.view`, `finance.pre-invoices.manage` | `GET /admin/finance/pre-invoices?per_page=` |
| `data_entry_requests.table` | درخواست‌های ورود داده | `table` | `xl` / `md,lg,xl` | `data-entry-requests.view` | `GET /admin/data-entry-requests?per_page=` |
| `design_projects.table` | پروژه‌های طراحی | `table` | `xl` / `md,lg,xl` | `design-projects.view`, `design-projects.manage`, `design-projects.manage.own` | `GET /admin/design-projects?per_page=` |
| `finance.payments.stats` | آمار پرداخت‌ها | `metric` | `md` / `sm,md,lg,xl` | `finance.payments.view`, `finance.payments.manage` | `GET /admin/finance/payments?per_page=5` |
| `finance.payments.table` | پرداخت‌های مالی | `table` | `xl` / `md,lg,xl` | same as `finance.payments.stats` | `GET /admin/finance/payments?per_page=5` |
| `finance.credits.stats` | آمار درخواست‌های اعتبار | `metric` | `md` / `sm,md,lg,xl` | `finance.credits.view`, `finance.credits.manage` | `GET /admin/finance/credits?per_page=5` |
| `supply_orders.stats` | آمار سفارش‌های تامین | `metric` | `md` / `sm,md,lg,xl` | `supply.manager`, `supply.printed-manager`, `supply.officer`, `supply.printed-officer`, `operation-decisions.view`, `operation-decisions.manage`, `finance.supply-order-payment-requests.view`, `finance.supply-order-payment-requests.manage`, `finance.supply-order-payment-orders.view`, `finance.supply-order-payment-orders.manage` | `GET /admin/supply-orders?per_page=5` |
| `supply_orders.table` | سفارش‌های تامین | `table` | `xl` / `md,lg,xl` | same as `supply_orders.stats` | `GET /admin/supply-orders?per_page=5` |
| `operation_decisions.table` | لیست تصمیم‌های عملیات | `table` | `xl` / `md,lg,xl` | `operation-decisions.view` | `GET /admin/operation-decisions?per_page=5` |
| `leads.pool_stats` | آمار استخر لیدها | `metric` | `md` / `sm,md,lg,xl` | `marketing.leads.pools.view`, `marketing.leads.view`, `marketing.leads.manage`, `sales.leads.super-negotiator` | `GET /admin/leads/pool-stats` |
| `finance.coupon_budgets.stats` | آمار بودجه کوپن‌ها | `metric` | `md` / `sm,md,lg,xl` | `finance.coupon-budgets.view`, `finance.coupon-budgets.manage`, `sales.coupons.view`, `sales.coupons.manage` | `GET /admin/finance/coupon-budgets/summary` |
| `production.finalized_batches.table` | بچ‌های نهایی‌شده تولید | `table` | `xl` / `md,lg,xl` | `production.finalized-batches.view`, `production.finalized-batches.manage` | `GET /admin/production/finalized-batches?per_page=5` |

### Data endpoint notes

- `GET /admin/leads/stats` (`LeadAccess::scopeLeadsForView`): per-stage counts
  for all `LeadStage` values + `total` + `discrepancy` (unresolved information
  discrepancies) + `pending_assignment` (leads awaiting specialist assignment:
  `funnel_1_1`, `admin_id = null`, active `team_lead` assignment). `leads.by_stage`
  uses this snapshot as a bar chart (no time buckets).
- `GET /admin/leads?per_page=` (`LeadAccess::scopeLeadsForView`): paginated
  `LeadResource` list; use `per_page=5` for the widget. Supports
  `pending_assignment=1` (boolean) to filter leads awaiting specialist
  assignment (same condition as `LeadResource.is_pending_assignment`);
  combinable with `stage`, `discrepancy`, `search`, `sort_by`, `sort_dir` and
  pagination.
- `GET /admin/input-requests?per_page=`: pending evaluation queue
  (`stage = lead`, not CRM-referred).
- `GET /admin/crm/leads/stats`: cartable counts (`total`, `pending_evaluation`,
  `funnel_2_1`, `funnel_2_2`); `.own` roles see their own leads only.
- `GET /admin/crm/leads/my?per_page=`: CRM cartable lead list.
- `GET /admin/suppliers/stats` and `/admin/suppliers?per_page=` (`SupplierPolicy`
  + `scopeForUser`): status counts + `total`; list is paginated.
- `GET /admin/inquiries/stats`: status counts + `total`; scoped by
  `InquiryPolicy::scopeForUser` (supply roles scoped, related-read unscoped).
- `GET /admin/pre-invoices?type=pre_invoice|invoice&per_page=` (`SaleAccess`
  scope): paginated `PreInvoiceCardResource` list + pagination meta +
  `type` + `stages` counts.
- `GET /admin/sales-meetings/stats`: `total`, `scheduled`, `completed`,
  `funnel_3`, `funnel_4`, `invoiced`, `customer_no_show`, `expert_no_show`,
  `cancelled`, `expired`; scoped by `SaleAccess::scopeMeetingsForMy`.
- `GET /admin/production-batches/stats`: status counts + `total` +
  `waiting_for_stock` + `warehouse_ready`.
- `GET /admin/deliveries/qualification-stats`: `pending`, `completed`, `total`.
  Delivery permissions see all; otherwise only the acting CRM specialist's
  assigned happy calls.
- `GET /admin/happy-calls/manager?per_page=`: unassigned happy calls list.
- `GET /admin/operation-decisions/stats`: `total`, `pending`, `completed`.
- `GET /admin/sale-pricing/stats`: `products {total,priced,unpriced,need_review}`
  and `bundles {total,active,inactive,need_review}`.
- `GET /admin/finance/pre-invoices?per_page=`: finance payment approval queue
  (`FinancePaymentResource` paginated).
- `GET /admin/data-entry-requests?per_page=`: data entry request list.
- `GET /admin/design-projects?per_page=`: paginated list + `meta.metrics`
  (`total_incoming_projects`, `projects_in_design`, `projects_due_soon`,
  `projects_completed_this_week`); scoped by `DesignAccess::canView`.
- `GET /admin/finance/payments?per_page=5`: paginated
  `FinanceDuePaymentResource` rows + pagination meta + `meta.metrics`:
  `total`, `total_amount`, `pending`, `pending_amount`, `paid`, `paid_amount`,
  `overdue`, `overdue_amount`, `bounced`, `bounced_amount`,
  `decision_required`, `decision_required_amount`, `invoice_remaining_count`,
  `invoice_remaining_amount`, `credit_count`, `credit_amount`.
  Cancelled payments are excluded from the list and metrics unless
  `status=cancelled` is passed. Row fields for the compact table: `id`,
  `customer {id, legal_name}`, `invoice {id, pre_invoice_code, number, total, delivery_date}`,
  `source`, `source_label`, `method`, `method_label`, `amount`, `paid_amount`,
  `remaining_amount`, `status`, `status_label`, `decision_required`,
  `decision_type`, `decision_date`, `due_date`, `check_due_date`,
  `check_number`, `paid_at`, `payment_date`, `last_payment_date`, `credit_id`,
  `credit_code`, `notes`, `created_at` (dates are Jalali per `JalaliDate`).
  Metric widgets pass `per_page=5` only for consistency; they read
  `meta.metrics`.
- `GET /admin/finance/credits?per_page=5`: paginated `CreditResource` rows +
  pagination meta + `meta.metrics`: `awaiting_finance`,
  `awaiting_finance_amount`, `approved`, `approved_amount`, `rejected`,
  `rejected_amount`, `total`, `total_requested_amount`,
  `total_approved_amount`. Row fields: `id`, `credit_code`, `status`,
  `status_label`, `requested_amount`, `approved_amount`, `due_date`,
  `customer_name`, `customer_phone`, `sale_note`, `invoice {id, pre_invoice_code, number, is_invoice, type, type_label, total, status, status_label}`,
  `customer {id, legal_name}`, `requested_by`, `approved_by`, `rejected_by`,
  `rejection {reason_id, reason_title, notes}`, `customer_confirmed_at`,
  `document_uploaded_at`, `approved_at`, `rejected_at`, `consumed_at`,
  `paid_at`, `cancelled_at`, `created_at` (dates Jalali). Ordered
  `created_at desc`.
- `GET /admin/supply-orders?per_page=5`: gates `SupplyOrderPolicy::viewAny`
  (supply anyOf permissions or related-read permissions listed above) and is
  scoped by `SupplyAccess::scopeSupplyOrders`. Paginated
  `SupplyOrderResource` rows + pagination meta + `meta.metrics`: `new`,
  `in_progress`, `awaiting_supplier`, `awaiting_warehouse_approval`,
  `completed`, `all`, `pending`, `awaiting_design`,
  `awaiting_warehouse_receipt`, `cancelled`. Ordered `id desc`. Row fields for the compact table: `id`,
  `label`, `label_label` (order code), `supplier {id, name, legal_name}`,
  `status`, `status_label`, `overall_status`, `overall_status_label`,
  `current_stage`, `current_stage_label`, `current_stage_state`,
  `current_stage_state_label`, `warehouse_status`, `warehouse_status_label`,
  `finance_status`, `finance_status_label`, `promised_delivery_date`,
  `expected_date`, `ordered_at`, `supplier_accepted_at`, `delivered_at`,
  `is_delayed`, `is_overdue`, `created_at` (dates Jalali). Allowed filters:
  `status`, `supplier_id`, `warehouse_id`, `invoice_id`, `label`, `search`,
  `stage`, `stage_status`, `warehouse_status`, `finance_status`,
  `request_status`, `payment_order_status`, `awaiting_warehouse_approval`,
  `overall_status` (comma-separated derived statuses).
- `GET /admin/operation-decisions?per_page=5`: paginated
  `OperationDecisionResource` rows (ordered `id desc`; `per_page` default 20,
  no max clamp). Filters: `invoice_id`, `delay_cause`,
  `status=pending|completed`. Row fields: `id`, `status`
  (`pending|completed`), `status_label`, `invoice_id`, `source_type`,
  `source_id`, `delay_cause`, `delay_cause_label`, `delayed_quantity`,
  `supply_decision`, `supplier_id`, `supplier {id, name}`,
  `production_slot_id`, `production_slot {id, date, shift, shift_label}`,
  `delayed_supply_order_id`, `delayed_supply_orders`,
  `delayed_batch_id`, `delayed_batch {id, quantity, status, status_label, production_slot_id, is_delayed}`,
  `delayed_batches`, `notes`, `decided_by`, `decided_at`, `created_at`
  (dates Jalali).
- `GET /admin/leads/pool-stats`: returns `data` with `total`, `negotiation`,
  `revivable`, `follow_up_this_week`, `refollowable`, `correctable`,
  `duplicate`. Optional `pool` query (default `pool`): `cold_pool` sets
  `total`/`revivable`/`follow_up_this_week`; `death_pool` sets
  `total`/`correctable`/`refollowable`/`duplicate`; any other value scopes the
  base pool (`stage = funnel_1_1`, filtered by `pool` when provided) and
  computes `negotiation` across `funnel_2_1`/`funnel_2_2`/`funnel_3`.
- `GET /admin/finance/coupon-budgets/summary`: returns
  `data.summary {total_sales, allocated_budget, available_budget, reserved_amount, consumed_amount, returned_amount}`.
  Optional filters `year` (1300-1500) and `quarter` (`CouponSeason`). Route
  gate also accepts `sales.coupons.view` / `sales.coupons.manage`, which is
  why they are listed in the catalog's `required_permissions`.
- `GET /admin/production/finalized-batches?per_page=5`: paginated
  `ProductionFinalizedBatchResource` rows (only `status = completed`, ordered
  `completed_at desc, id desc`; `per_page` max 100). Filters: `date` (Jalali),
  `shift`, `production_line`, `delivery_status=delivered|pending`,
  `invoice_id`. Row fields: `id`, `production_number` (equals `id`),
  `bundle {id, name, featured_image}`,
  `invoice {id, number, pre_invoice_code, status, status_label, supply_done, design_done}`,
  `customer {id, legal_name}`, `slot {id, date, shift, shift_label}`,
  `production_line`, `production_line_label`, `target_quantity`,
  `healthy_quantity`, `assembled_quantity`, `scrap_records_count`,
  `scrapped_quantity`, `stop_count`, `actual_seconds`, `elapsed_seconds`,
  `status`, `status_label`, `delivery_status` (`delivered|pending`),
  `started_at`, `completed_at`, `completed_by`, `delivered_to_delivery_at`,
  `delivered_to_delivery_by` (dates Jalali).
- All table widgets should request a small `per_page` (recommended 5); the
  existing list endpoints accept `per_page` (default 15, max 100 per API
  conventions where enforced).

## 8. Seeder & rollout rule

`DashboardWidgetSeeder` (`database/seeders/DashboardWidgetSeeder.php`) runs in
`DatabaseSeeder` after `PermissionSeeder` and `RoleSeeder`, before
`AdminSeeder`.

- Finds the global `super-admin` role (`guard_name = admin-api`, `team_id null`).
  If missing, it warns and skips.
- If the role has no layout row, creates one containing **every current catalog
  widget key** in catalog order with its `default_span`.
- If the role already has a layout row, it does nothing. Re-running the seeder
  never overwrites an existing layout and never restores keys removed by a
  super-admin.
- Other roles start unconfigured (empty dashboard for their viewers) until a
  super-admin/authorized admin saves a layout via the configurator.

Rollout rule for future widgets:

1. Add the new widget to `config/dashboard_widgets.php` with a new immutable key.
2. Ship a one-time data migration or dedicated seeder that inserts the new key
   into the existing `super-admin` layout **only if** the layout row exists and
   the key is not already present (append in a sensible position with default
   span). Do not re-add keys that are absent because a super-admin removed them,
   and do not modify existing layout order for other keys.
3. Do not rely on the `DashboardWidgetSeeder` no-op path to add new widgets to an
   existing super-admin layout.

Applied rollouts:

- `2026_12_28_000006_append_dashboard_widgets_to_super_admin_layout` appends
  the nine widgets added in the follow-up catalog expansion
  (`finance.payments.stats`, `finance.payments.table`, `finance.credits.stats`,
  `supply_orders.stats`, `supply_orders.table`, `operation_decisions.table`,
  `leads.pool_stats`, `finance.coupon_budgets.stats`,
  `production.finalized_batches.table`) to an existing super-admin layout. It
  appends each missing key in the order above with its default span (`md` for
  metrics, `xl` for tables), leaves existing entries and their order untouched,
  is idempotent, and is a no-op when the super-admin role or its layout row is
  absent (fresh installs get the full catalog from `DashboardWidgetSeeder`).

Deploy notes:

- Run `php artisan migrate` (creates `role_dashboard_layouts` and runs the
  rollout append migration) and `php artisan db:seed --class=DashboardWidgetSeeder`
  (or full seed) on fresh environments so the super-admin dashboard is populated.
- Existing roles without layouts render an empty dashboard until configured.
- On existing environments where the super-admin layout was already saved,
  `php artisan migrate` appends the nine new keys without disturbing existing
  order or manually removed widgets.

## 9. Errors

| HTTP | When |
|---|---|
| 401 | Missing/invalid admin token |
| 403 | Missing permission (`admins.roles.view/assign`, trend endpoint permission, or trend type access) |
| 404 | Unknown role id on `/admin/roles/{role}/dashboard` |
| 422 | Invalid role dashboard payload (`widgets.*.key`, `widgets.*.size`) or trend query (`from`, `to`, `bucket`, `type`) |

Error body uses the standard `{ "error": { "code", "message", "details" } }`
envelope; validation errors include Laravel-style `errors` keys in `details`
(as with other endpoints).

## Current code gaps

- Widget data uses existing list/stats endpoints; some legacy list endpoints do
  not clamp `per_page` to 100. Table widgets should pass a small `per_page`.
- Only leads, production batches, and pre-invoices/invoices have dedicated trend
  endpoints. Adding a trend widget for another domain requires a new aggregate
  endpoint using `TrendSeries` (UTC, zero-filled, `day|week|month`).
- `role_dashboard_layouts.widgets` has no database-level JSON schema check;
  validity is enforced on `PUT /admin/roles/{role}/dashboard` and catalog
  filtering runs on read. Data migrations must write valid `{key,size}` entries.
- `GET /admin/roles/{role}/dashboard` intentionally returns stored keys the role
  no longer has permission for; the UI must not assume every returned key is
  currently renderable.
- `DELETE /admin/roles/{role}/dashboard` returns `200` with a reset payload
  instead of the API's usual `204` delete convention.
- `GET /admin/widgets/dashboard` labels are backend fallback strings; the
  frontend owns the final labels/icons by widget key.