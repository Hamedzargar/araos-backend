<?php

/**
 * Dashboard widget catalog.
 *
 * Keys are stable slugs and immutable. `required_permissions` is anyOf: a role
 * or viewer satisfies a widget when it holds any listed permission or that
 * permission's `.own` variant (super-admin bypasses). The catalog is the
 * authoritative source for save validation and read-time filtering; see
 * `docs/dashboard.md`.
 */
$leads = [
    'marketing.leads.view',
    'marketing.leads.manage',
    'marketing.leads.pools.view',
    'marketing.leads.prospector',
    'marketing.leads.prospector-head',
    'marketing.leads.prospector-manager',
    'sales.leads.super-negotiator',
    'crm.leads.cartable.view',
    'crm.leads.cartable.manage',
    'crm.leads.cartable.manage.own',
];

$crmCartable = [
    'crm.leads.cartable.view',
    'crm.leads.cartable.manage',
    'crm.leads.cartable.manage.own',
];

$suppliers = [
    'suppliers.view',
    'supply.manager',
    'supply.printed-manager',
    'supply.officer',
    'supply.printed-officer',
    'approvals.view',
];

$inquiries = [
    'supply.manager',
    'supply.printed-manager',
    'supply.officer',
    'supply.printed-officer',
    'sales.price-inquiries.view',
    'sales.price-inquiries.manage',
    'price-inquiries.view',
    'price-inquiries.manage',
    'suppliers.view',
    'suppliers.create',
    'suppliers.edit',
    'suppliers.delete',
];

$preInvoices = [
    'sales.pre-invoices.view',
    'sales.pre-invoices.manage',
    'sales.pre-invoices.manage.own',
];

$invoices = [
    'sales.invoices.view',
    'sales.invoices.manage',
    'sales.invoices.manage.own',
];

$salesMeetings = [
    'sales.leads.negotiate',
    'sales.leads.super-negotiator',
];

$productionBatches = [
    'production.batches.view',
    'production.batches.manage',
];

$deliveries = [
    'production.deliveries.view',
    'production.deliveries.manage',
    'crm.happy-calls.view',
    'crm.happy-calls.evaluate',
];

$designProjects = [
    'design-projects.view',
    'design-projects.manage',
    'design-projects.manage.own',
];

$financePayments = [
    'finance.payments.view',
    'finance.payments.manage',
];

$financeCredits = [
    'finance.credits.view',
    'finance.credits.manage',
];

$supplyOrders = [
    'supply.manager',
    'supply.printed-manager',
    'supply.officer',
    'supply.printed-officer',
    'operation-decisions.view',
    'operation-decisions.manage',
    'finance.supply-order-payment-requests.view',
    'finance.supply-order-payment-requests.manage',
    'finance.supply-order-payment-orders.view',
    'finance.supply-order-payment-orders.manage',
];

$operationDecisions = [
    'operation-decisions.view',
];

$leadsPools = [
    'marketing.leads.pools.view',
    'marketing.leads.view',
    'marketing.leads.manage',
    'sales.leads.super-negotiator',
];

$couponBudgets = [
    'finance.coupon-budgets.view',
    'finance.coupon-budgets.manage',
    'sales.coupons.view',
    'sales.coupons.manage',
];

$finalizedBatches = [
    'production.finalized-batches.view',
    'production.finalized-batches.manage',
];

return [
    // 12-column grid widths.
    'spans' => [
        'sm' => 3,
        'md' => 4,
        'lg' => 6,
        'xl' => 12,
    ],

    'widgets' => [
        'leads.stats' => [
            'label' => 'آمار لیدها',
            'type' => 'metric',
            'required_permissions' => $leads,
            'default_span' => 'md',
            'allowed_spans' => ['sm', 'md', 'lg', 'xl'],
            'data_endpoint' => 'GET /admin/leads/stats',
            'notes' => 'Counts per stage + total + pending discrepancies. Scoped by LeadAccess::scopeLeadsForView.',
        ],
        'leads.by_stage' => [
            'label' => 'لیدها بر اساس مرحله',
            'type' => 'chart',
            'required_permissions' => $leads,
            'default_span' => 'lg',
            'allowed_spans' => ['md', 'lg', 'xl'],
            'data_endpoint' => 'GET /admin/leads/stats',
            'notes' => 'Stage-count snapshot (bar chart); no time buckets. Scoped by LeadAccess::scopeLeadsForView.',
        ],
        'leads.trend' => [
            'label' => 'روند ثبت لیدها',
            'type' => 'chart',
            'required_permissions' => $leads,
            'default_span' => 'lg',
            'allowed_spans' => ['md', 'lg', 'xl'],
            'data_endpoint' => 'GET /admin/leads/trend?from=&to=&bucket=day|week|month',
            'notes' => 'Date-bucketed count of created leads (UTC), zero-filled. Scoped by LeadAccess::scopeLeadsForView.',
        ],
        'leads.table' => [
            'label' => 'آخرین لیدها',
            'type' => 'table',
            'required_permissions' => $leads,
            'default_span' => 'xl',
            'allowed_spans' => ['md', 'lg', 'xl'],
            'data_endpoint' => 'GET /admin/leads?per_page=',
            'notes' => 'Paginated LeadResource list (use per_page=5). Scoped by LeadAccess::scopeLeadsForView.',
        ],
        'input_requests.table' => [
            'label' => 'صف ارزیابی ورودی',
            'type' => 'table',
            'required_permissions' => ['marketing.input-requests.view', 'marketing.input-requests.manage'],
            'default_span' => 'xl',
            'allowed_spans' => ['md', 'lg', 'xl'],
            'data_endpoint' => 'GET /admin/input-requests?per_page=',
            'notes' => 'Pending evaluation queue (stage = lead, not CRM-referred).',
        ],
        'crm.cartable.stats' => [
            'label' => 'آمار کارتابل CRM',
            'type' => 'metric',
            'required_permissions' => $crmCartable,
            'excluded_roles' => ['crm-manager'],
            'default_span' => 'md',
            'allowed_spans' => ['sm', 'md', 'lg', 'xl'],
            'data_endpoint' => 'GET /admin/crm/leads/stats',
            'notes' => 'Cartable counts (total, pending_evaluation, funnel_2_1, funnel_2_2). `.own` roles see own leads only.',
        ],
        'crm.cartable.table' => [
            'label' => 'کارتابل لیدهای CRM',
            'type' => 'table',
            'required_permissions' => $crmCartable,
            'excluded_roles' => ['crm-manager'],
            'default_span' => 'xl',
            'allowed_spans' => ['md', 'lg', 'xl'],
            'data_endpoint' => 'GET /admin/crm/leads/my?per_page=',
            'notes' => 'CRM lead cartable list (use per_page=5). Scoped by cartable access.',
        ],
        'suppliers.stats' => [
            'label' => 'وضعیت تامین‌کنندگان',
            'type' => 'chart',
            'required_permissions' => $suppliers,
            'default_span' => 'md',
            'allowed_spans' => ['md', 'lg', 'xl'],
            'data_endpoint' => 'GET /admin/suppliers/stats',
            'notes' => 'Supplier count per status (bar chart). Scoped by SupplierPolicy::scopeForUser.',
        ],
        'suppliers.table' => [
            'label' => 'تامین‌کنندگان',
            'type' => 'table',
            'required_permissions' => $suppliers,
            'default_span' => 'xl',
            'allowed_spans' => ['md', 'lg', 'xl'],
            'data_endpoint' => 'GET /admin/suppliers?per_page=',
            'notes' => 'Paginated SupplierResource list (use per_page=5). Scoped by SupplierPolicy::scopeForUser.',
        ],
        'inquiries.stats' => [
            'label' => 'وضعیت استعلام‌ها',
            'type' => 'chart',
            'required_permissions' => $inquiries,
            'default_span' => 'md',
            'allowed_spans' => ['md', 'lg', 'xl'],
            'data_endpoint' => 'GET /admin/inquiries/stats',
            'notes' => 'Inquiry count per status (bar chart). Scoped by InquiryPolicy::scopeForUser.',
        ],
        'pre_invoices.table' => [
            'label' => 'پیش‌فاکتورها',
            'type' => 'table',
            'required_permissions' => $preInvoices,
            'default_span' => 'xl',
            'allowed_spans' => ['md', 'lg', 'xl'],
            'data_endpoint' => 'GET /admin/pre-invoices?type=pre_invoice&per_page=',
            'notes' => 'Pre-invoice control-center list (use per_page=5). Scoped by SaleAccess::scopeInvoiceList.',
        ],
        'pre_invoices.trend' => [
            'label' => 'روند پیش‌فاکتورها',
            'type' => 'chart',
            'required_permissions' => $preInvoices,
            'default_span' => 'lg',
            'allowed_spans' => ['md', 'lg', 'xl'],
            'data_endpoint' => 'GET /admin/pre-invoices/trend?type=pre_invoice&from=&to=&bucket=day|week|month',
            'notes' => 'Pre-invoices created per bucket (UTC), zero-filled. Scoped by SaleAccess::scopeInvoiceList.',
        ],
        'invoices.table' => [
            'label' => 'فاکتورها',
            'type' => 'table',
            'required_permissions' => $invoices,
            'default_span' => 'xl',
            'allowed_spans' => ['md', 'lg', 'xl'],
            'data_endpoint' => 'GET /admin/pre-invoices?type=invoice&per_page=',
            'notes' => 'Invoice control-center list (use per_page=5). Scoped by SaleAccess::scopeInvoiceList.',
        ],
        'invoices.trend' => [
            'label' => 'روند فاکتورها',
            'type' => 'chart',
            'required_permissions' => $invoices,
            'default_span' => 'lg',
            'allowed_spans' => ['md', 'lg', 'xl'],
            'data_endpoint' => 'GET /admin/pre-invoices/trend?type=invoice&from=&to=&bucket=day|week|month',
            'notes' => 'Invoices created per bucket (UTC), zero-filled. Scoped by SaleAccess::scopeInvoiceList.',
        ],
        'sales_meetings.stats' => [
            'label' => 'آمار جلسات فروش',
            'type' => 'metric',
            'required_permissions' => $salesMeetings,
            'excluded_roles' => ['sales-manager'],
            'default_span' => 'md',
            'allowed_spans' => ['sm', 'md', 'lg', 'xl'],
            'data_endpoint' => 'GET /admin/sales-meetings/stats',
            'notes' => 'Meeting counts by status/outcome for the acting admin (`scopeMeetingsForMy`).',
        ],
        'production_batches.stats' => [
            'label' => 'وضعیت بچ‌های تولید',
            'type' => 'chart',
            'required_permissions' => $productionBatches,
            'default_span' => 'md',
            'allowed_spans' => ['md', 'lg', 'xl'],
            'data_endpoint' => 'GET /admin/production-batches/stats',
            'notes' => 'Batch count per status + warehouse readiness (bar chart).',
        ],
        'production_batches.trend' => [
            'label' => 'روند تولید بچ‌ها',
            'type' => 'chart',
            'required_permissions' => $productionBatches,
            'default_span' => 'lg',
            'allowed_spans' => ['md', 'lg', 'xl'],
            'data_endpoint' => 'GET /admin/production-batches/trend?from=&to=&bucket=day|week|month',
            'notes' => 'Production batches created per bucket (UTC), zero-filled.',
        ],
        'deliveries.qualification_stats' => [
            'label' => 'آمار ارزیابی تحویل',
            'type' => 'metric',
            'required_permissions' => $deliveries,
            'default_span' => 'md',
            'allowed_spans' => ['sm', 'md', 'lg', 'xl'],
            'data_endpoint' => 'GET /admin/deliveries/qualification-stats',
            'notes' => 'Delivery qualification counts (pending/completed/total). CRM specialists see only their assigned happy calls.',
        ],
        'happy_calls.manager.table' => [
            'label' => 'هپی‌کال‌های در انتظار تخصیص',
            'type' => 'table',
            'required_permissions' => ['crm.happy-calls.manage'],
            'default_span' => 'xl',
            'allowed_spans' => ['md', 'lg', 'xl'],
            'data_endpoint' => 'GET /admin/happy-calls/manager?per_page=',
            'notes' => 'Unassigned happy calls list (use per_page=5).',
        ],
        'operation_decisions.stats' => [
            'label' => 'تصمیم‌های عملیات',
            'type' => 'metric',
            'required_permissions' => ['operation-decisions.view'],
            'default_span' => 'md',
            'allowed_spans' => ['sm', 'md', 'lg', 'xl'],
            'data_endpoint' => 'GET /admin/operation-decisions/stats',
            'notes' => 'Operation decision counts (total/pending/completed).',
        ],
        'sale_pricing.stats' => [
            'label' => 'آمار قیمت‌گذاری فروش',
            'type' => 'metric',
            'required_permissions' => ['sale-pricing.view'],
            'default_span' => 'md',
            'allowed_spans' => ['md', 'lg', 'xl'],
            'data_endpoint' => 'GET /admin/sale-pricing/stats',
            'notes' => 'Product and bundle sale-pricing counts (total/priced/unpriced/need_review).',
        ],
        'finance.approval_queue.table' => [
            'label' => 'صف تایید مالی',
            'type' => 'table',
            'required_permissions' => ['finance.pre-invoices.view', 'finance.pre-invoices.manage'],
            'default_span' => 'xl',
            'allowed_spans' => ['md', 'lg', 'xl'],
            'data_endpoint' => 'GET /admin/finance/pre-invoices?per_page=',
            'notes' => 'Finance payment approval queue (use per_page=5).',
        ],
        'data_entry_requests.table' => [
            'label' => 'درخواست‌های ورود داده',
            'type' => 'table',
            'required_permissions' => ['data-entry-requests.view'],
            'default_span' => 'xl',
            'allowed_spans' => ['md', 'lg', 'xl'],
            'data_endpoint' => 'GET /admin/data-entry-requests?per_page=',
            'notes' => 'Data entry request list (use per_page=5).',
        ],
        'design_projects.table' => [
            'label' => 'پروژه‌های طراحی',
            'type' => 'table',
            'required_permissions' => $designProjects,
            'default_span' => 'xl',
            'allowed_spans' => ['md', 'lg', 'xl'],
            'data_endpoint' => 'GET /admin/design-projects?per_page=',
            'notes' => 'Design project list + metrics (use per_page=5).',
        ],
        'finance.payments.stats' => [
            'label' => 'آمار پرداخت‌ها',
            'type' => 'metric',
            'required_permissions' => $financePayments,
            'default_span' => 'md',
            'allowed_spans' => ['sm', 'md', 'lg', 'xl'],
            'data_endpoint' => 'GET /admin/finance/payments?per_page=5',
            'notes' => 'Payment metrics from meta.metrics: total, pending, pending_amount, paid, paid_amount, overdue, overdue_amount, bounced, bounced_amount, decision_required, decision_required_amount (plus total_amount and source splits). per_page=5 is for consistency only.',
        ],
        'finance.payments.table' => [
            'label' => 'پرداخت‌های مالی',
            'type' => 'table',
            'required_permissions' => $financePayments,
            'default_span' => 'xl',
            'allowed_spans' => ['md', 'lg', 'xl'],
            'data_endpoint' => 'GET /admin/finance/payments?per_page=5',
            'notes' => 'Paginated FinanceDuePaymentResource rows: customer, invoice.pre_invoice_code, amount, status/status_label, due_date/paid_at, source/source_label, method/method_label. Use per_page=5.',
        ],
        'finance.credits.stats' => [
            'label' => 'آمار درخواست‌های اعتبار',
            'type' => 'metric',
            'required_permissions' => $financeCredits,
            'default_span' => 'md',
            'allowed_spans' => ['sm', 'md', 'lg', 'xl'],
            'data_endpoint' => 'GET /admin/finance/credits?per_page=5',
            'notes' => 'Credit metrics from meta.metrics: awaiting_finance, awaiting_finance_amount, approved, approved_amount, rejected, rejected_amount, total, total_requested_amount, total_approved_amount. per_page=5 is for consistency only.',
        ],
        'supply_orders.stats' => [
            'label' => 'آمار سفارش‌های تامین',
            'type' => 'metric',
            'required_permissions' => $supplyOrders,
            'default_span' => 'md',
            'allowed_spans' => ['sm', 'md', 'lg', 'xl'],
            'data_endpoint' => 'GET /admin/supply-orders?per_page=5',
            'notes' => 'Supply order metrics from meta.metrics: new, in_progress, awaiting_supplier, awaiting_warehouse_approval, completed. per_page=5 is for consistency only.',
        ],
        'supply_orders.table' => [
            'label' => 'سفارش‌های تامین',
            'type' => 'table',
            'required_permissions' => $supplyOrders,
            'default_span' => 'xl',
            'allowed_spans' => ['md', 'lg', 'xl'],
            'data_endpoint' => 'GET /admin/supply-orders?per_page=5',
            'notes' => 'Paginated SupplyOrderResource rows: id/label/label_label, supplier (id, name, legal_name), status/status_label, overall_status/overall_status_label, current_stage/current_stage_label, promised_delivery_date, expected_date, is_delayed, is_overdue. Scoped by SupplyAccess::scopeSupplyOrders. Use per_page=5.',
        ],
        'operation_decisions.table' => [
            'label' => 'لیست تصمیم‌های عملیات',
            'type' => 'table',
            'required_permissions' => $operationDecisions,
            'default_span' => 'xl',
            'allowed_spans' => ['md', 'lg', 'xl'],
            'data_endpoint' => 'GET /admin/operation-decisions?per_page=5',
            'notes' => 'Paginated OperationDecisionResource rows: status/status_label, invoice_id, source_type, delay_cause_label, delayed_quantity, delayed_batch, notes, decided_at, created_at. Use per_page=5.',
        ],
        'leads.pool_stats' => [
            'label' => 'آمار استخر لیدها',
            'type' => 'metric',
            'required_permissions' => $leadsPools,
            'default_span' => 'md',
            'allowed_spans' => ['sm', 'md', 'lg', 'xl'],
            'data_endpoint' => 'GET /admin/leads/pool-stats',
            'notes' => 'Lead pool counts: total, negotiation, revivable, follow_up_this_week, refollowable, correctable, duplicate. Optional pool param: pool (default), cold_pool, death_pool.',
        ],
        'finance.coupon_budgets.stats' => [
            'label' => 'آمار بودجه کوپن‌ها',
            'type' => 'metric',
            'required_permissions' => $couponBudgets,
            'default_span' => 'md',
            'allowed_spans' => ['sm', 'md', 'lg', 'xl'],
            'data_endpoint' => 'GET /admin/finance/coupon-budgets/summary',
            'notes' => 'Coupon budget summary from data.summary: total_sales, allocated_budget, available_budget, reserved_amount, consumed_amount, returned_amount. Optional year/quarter filters.',
        ],
        'production.finalized_batches.table' => [
            'label' => 'بچ‌های نهایی‌شده تولید',
            'type' => 'table',
            'required_permissions' => $finalizedBatches,
            'default_span' => 'xl',
            'allowed_spans' => ['md', 'lg', 'xl'],
            'data_endpoint' => 'GET /admin/production/finalized-batches?per_page=5',
            'notes' => 'Paginated ProductionFinalizedBatchResource rows: production_number, invoice.pre_invoice_code, invoice.status_label, slot.date, slot.shift_label, production_line_label, target_quantity, healthy_quantity, status_label, delivery_status, completed_at. Use per_page=5.',
        ],
    ],
];
