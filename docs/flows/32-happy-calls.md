# 32 - Happy Calls (post-delivery evaluation)

- Flow ID: `crm.happy-calls`
- Status: canonical
- Audience: Admin frontend (CRM, Delivery)
- Base path: `/admin`
- Auth: `auth:admin-api`
- Permissions: `crm.happy-calls.view`, `crm.happy-calls.evaluate`, `crm.happy-calls.manage`

## Purpose

After an order is delivered to the customer, a happy-call record is created and
routed to the CRM specialist bound to the customer + organizational unit. If no
specialist is bound, the order appears in the CRM manager list for assignment.
The assigned specialist evaluates the order using the order qualification
questions (see `docs/flows/24-order-qualification.md`).

## Data model

`happy_calls`:
- `invoice_id` (unique), `customer_id`, `customer_user_id`, `organization_unit`
- `crm_specialist_id` (nullable), `assigned_by` (nullable), `assigned_at` (nullable)

The organizational unit is resolved from `invoice.customerUser` (fallback:
`invoice.lead.customerUser`).

## Creation & routing

- Created on delivery (`DeliverOrderToCustomerAction` → `EnsureHappyCallAction`).
- A customer + unit binding is created from the customer's CRM specialists tab
  or by manager assignment. Only active admins with role `crm-specialist` can be
  bound (`PUT /admin/customers/{customer}/crm-specialists`).
- If `customer_unit_crm_specialists` has a binding for the customer + unit and
  the bound admin is active with role `crm-specialist` → assigned directly to
  that specialist (`assigned_at` set, note on the invoice's lead, notification
  `happy_call_assigned`).
- Otherwise the record has `crm_specialist_id = null` and a notification
  `happy_call_unassigned` is sent to CRM managers (`crm.happy-calls.manage`).
- Existing delivered orders were backfilled by migration
  `2026_12_27_000005_create_happy_calls_table`.

## Lists

- `GET /admin/happy-calls/manager` — permission `crm.happy-calls.manage`;
  unassigned happy calls (`crm_specialist_id = null`) whose
  `invoices.qualification_completed_at` is empty.
- The duplicate specialist "my happy calls" list/endpoint was removed. The
  specialist's evaluation queue is the evaluation list
  `GET /admin/deliveries?status=delivered&only_assigned=1` (see flow 24):
  only delivered orders with an assigned CRM specialist are listed; a CRM
  specialist sees only their own assigned orders.

## Assignment (CRM manager)

`POST /admin/happy-calls/{happyCall}/assign` — permission `crm.happy-calls.manage`

```json
{ "crm_specialist_id": 3 }
```

- The selected admin must be active and have role `crm-specialist` (otherwise
  `422` on `crm_specialist_id`).
- Only pending happy calls can be assigned (completed qualification → `422`).
- Updates `crm_specialist_id`, `assigned_by`, `assigned_at`; upserts
  `customer_unit_crm_specialists` for future purchases; records a lead note and
  notifies the specialist (`happy_call_assigned`).

## Evaluation

The assigned specialist opens the order qualification page
(`/dashboard/deliveries/qualifications/{invoice}`) and submits answers through
`POST /admin/deliveries/{invoice}/qualification` (see flow 24). Completing it
sets `qualification_completed_at` / `qualification_average`, moves the order
from the pending to the completed evaluation card/list, and satisfies the
delivered+evaluated condition for CRM lead referral. Until a specialist is
assigned, the order is not listed in the evaluation section: delivery staff and
super-admin receive `422` from the qualification endpoints, while any other user
(including a CRM specialist who is not assigned to the invoice) is rejected
with `403` by `HappyCallAccess` before the assignment check runs.

## Picker

`GET /admin/admins/picker?crm_role=specialist` returns active admins with role
`crm-specialist` (used by the manager assignment modal).
