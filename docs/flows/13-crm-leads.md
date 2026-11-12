# 13 — CRM: Leads

- Flow ID: `crm.leads`
- Status: canonical
- Audience: Admin frontend
- Base path: `/admin/leads`
- Auth: `auth:admin-api`
- Permissions: `marketing.leads.*`, `marketing.leads.evaluate`, `sales.input-requests.*`, `sales.meetings.*`

## Purpose

A lead is a potential sale. It is linked to a **customer** and a **contact person**, moves through marketing → sales, and ends in a pre-invoice.

## Stages

| Stage | Owner | Meaning |
|---|---|---|
| `lead` | marketing | New lead, waiting for evaluation. |
| `base_pool` | marketing | Approved, waiting to be requested. |
| `assigned_to_admin` | marketing | Assigned to a marketing admin. |
| `reached_to_sale` | sales | Delivered to the sales queue. |
| `sale_assigned` | sales | Assigned to a sales expert. |
| `sale_manager` | sales | Escalated by SLA. |
| `pre_invoice` | sales | Pre-invoice created. |
| `invoiced` | sales | Invoice confirmed. |
| `cold_pool` | — | Rejected by sales. |
| `death_pool` | — | Rejected at evaluation. |

## Rules

- A lead is linked to `customer_id` + `customer_user_id` (contact).
- The contact person is derived from `customer_user` → `user`.
- Evaluation only lists leads whose customer is `is_verified = true`.
- `order_size`, `purchase_intent`, `preferred_interaction_type` are optional (partial payloads). Missing interaction type falls back to the lead's existing type, then `customer_site`.
- Showroom delivery requires a `showroom_slot_id`.
- Finalize requires `total_budget`, `purchase_volume`, and at least one requested bundle.
- SLA deadlines come from `crm_sla_stages` and are recalculated on every stage change.

## 1. Create a lead

`POST /admin/leads`

Payload:

```json
{
  "organization_name": "آرمان تجارت پارس",
  "industry": "banking_insurance_financial",
  "full_name": "علی رضایی",
  "phone": "09120001001",
  "email": "ali@arman-demo.ir",
  "organizational_unit": "marketing_pr",
  "organizational_position": "manager",
  "input_source_id": 1,
  "is_outbound": false,
  "order_size": "large",
  "purchase_intent": "approved_budget_defined_time",
  "total_budget": 500000000,
  "purchase_volume": 1000,
  "lead_goal": "راه‌اندازی کمپین تبلیغاتی سالانه",
  "occasion": "افتتاح شعبه جدید",
  "time_lead_needs_to_order": "یک ماه آینده",
  "preferred_interaction_type": "showroom",
  "requested_products": [
    { "bundle_id": 1, "quantity": 20 }
  ]
}
```

`full_name` and `phone` are optional; when `phone` is present the contact user is resolved/created.

Side effects:
- resolves/creates the customer by `organization_name`
- resolves/creates the contact user by `phone`
- links `customer_id` + `customer_user_id`
- creates `lead_bundles` from `requested_products`
- sets `stage = lead`, `entered_stage_at = now()`
- recalculates score + SLA deadline

Response `201`:

```json
{ "data": { "id": 1, "stage": "lead", "customer_id": 1 } }
```

## 2. List leads

`GET /admin/leads`

Query: `stage`, `pool`, `admin_id`, `search`, `page`, `per_page`.

Response `200`:

```json
{
  "data": [
    {
      "id": 1,
      "stage": "lead",
      "pool": null,
      "score": 72,
      "level": "silver",
      "customer": { "id": 1, "legal_name": "آرمان تجارت پارس", "is_verified": false },
      "contact_name": "علی رضایی",
      "deadline": "1405/08/20 12:30",
      "sla_minutes": 1440
    }
  ],
  "meta": { "current_page": 1, "last_page": 1, "per_page": 15, "total": 1, "from": 1, "to": 1 }
}
```

## 3. Show a lead

`GET /admin/leads/{lead}`

Response `200`: full lead with `customer`, `customer_user.user`, `input_source`, `admin`, `showroom_slot`, `bundles`, `sales_meetings`, `notes`, `milestones`, `completion_percent`.

## 4. Update a lead

`PUT /admin/leads/{lead}`

Payload: same as create, all optional. Pipeline fields are backend-owned.

## 5. Evaluate a lead

`POST /admin/input-requests/{lead}/approve`

```json
{ "pool": "first_pool" }
```

`POST /admin/input-requests/{lead}/reject`

```json
{ "rejection_reason_id": 1, "rejection_notes": "بودجه کافی ندارد" }
```

Transitions:
- approve → `base_pool` + chosen pool
- reject → `death_pool` + rejection fields

## 6. Request a lead (marketing assignment)

`POST /admin/leads/request`

Picks a random `base_pool` lead and assigns it to the current admin → `assigned_to_admin`.

## 7. Complete a lead (deliver to sales)

`POST /admin/leads/{lead}/complete`

Payload:

```json
{
  "order_size": "large",
  "purchase_intent": "approved_budget_defined_time",
  "preferred_interaction_type": "showroom",
  "showroom_slot_id": 1,
  "total_budget": 500000000,
  "purchase_volume": 1000,
  "lead_goal": "راه‌اندازی کمپین",
  "occasion": "افتتاح شعبه",
  "time_lead_needs_to_order": "یک ماه آینده",
  "requested_products": [{ "bundle_id": 1, "quantity": 20 }]
}
```

Side effects:
- `stage = reached_to_sale`
- `final_info_submitted_at = now()`
- `admin_id = null`
- reserves the showroom slot (showroom) or releases it
- creates/updates the sales meeting

## 8. Request a sales lead (sales assignment)

`POST /admin/sales/request`

Picks a random unassigned `reached_to_sale` lead → `sale_assigned`, sets `admin_id` and the meeting `expert_id`.

## 9. Sales final info + products

`POST /admin/sales/leads/{lead}/final-info`

```json
{ "total_budget": 500000000, "purchase_volume": 1000 }
```

`POST /admin/sales/leads/{lead}/products`

```json
{ "requested_products": [{ "bundle_id": 1, "quantity": 20 }] }
```

## 10. Finalize

`POST /admin/sales/leads/{lead}/finalize`

Alternative (lead detail): `POST /admin/leads/{lead}/invoice` — moves the lead to `pre_invoice` and generates the pre-invoice code.

Guards:
- lead must be in a sale stage
- `total_budget` + `purchase_volume` set
- at least one requested bundle

Side effects:
- advances the sales meeting one step
- advances the lead one step
- `sale_assigned` → `pre_invoice` (generates the pre-invoice code)

## 11. Reject / revive / return to pool

- `POST /admin/leads/{lead}/reject` → `cold_pool` (sale stages) or `death_pool`
- `POST /admin/leads/{lead}/revive` → `base_pool`
- `POST /admin/leads/{lead}/return-to-pool` → `base_pool`, clears `admin_id`

## 12. Notes

- `GET /admin/leads/{lead}/notes`
- `POST /admin/leads/{lead}/notes` → `{ "title": "...", "body": "..." }`

## Seed data

`LeadSeeder` creates 6 leads (customers unverified), each linked to a bundle:

| # | Organization | Contact | Bundle | Interaction |
|---|---|---|---|---|
| 1 | آرمان تجارت پارس | علی رضایی | مهنا | showroom |
| 2 | استارتاپ نوآور | سارا محمدی | چله نشین | customer_site |
| 3 | پتروشیمی خلیج فارس | رضا کریمی | آراما | fast_track |
| 4 | صنایع فولاد آریا | مریم احمدی | شب آواز | showroom |
| 5 | فناوری اطلاعات پارس | حسین نوری | پکیج ساده | customer_site |
| 6 | مواد غذایی بهار | زهرا موسوی | مهنا | showroom |

Then:
- `CustomerVerificationSeeder` verifies all 6 customers.
- `LeadEvaluationSeeder` approves them into `base_pool`.
- `LeadAssignmentSeeder` assigns them to marketing admins.
- `LeadDeliverySeeder` delivers them to sales.
- `SalesAssignmentSeeder` assigns sales experts.
- `LeadFinalizeSeeder` finalizes them to `pre_invoice`.

## Current code gaps

None.
