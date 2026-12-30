# 24 — Order qualification & Happy Calls

- Flow ID: `production.order-qualification`
- Status: canonical
- Audience: Admin frontend (Delivery, CRM)
- Base path: `/admin`
- Auth: `auth:admin-api`
- Permissions:
  - Delivery staff: `production.deliveries.view` (read), `production.deliveries.manage` (save)
  - CRM happy calls: `crm.happy-calls.view` (read own list), `crm.happy-calls.manage` (manager list + assign), `crm.happy-calls.evaluate` (submit evaluation for assigned order)

## Purpose

After an order is delivered to the customer, the delivery page renders the
current qualification questions and stores the customer's answers per order.
When every active question is answered, the overall average is calculated and
stored on the invoice with one decimal.

Delivered orders also create a **happy-call** record (see
`docs/flows/32-happy-calls.md`) that routes the order to the CRM specialist
bound to the customer + organizational unit, or to the CRM manager list when no
specialist is bound. The assigned CRM specialist evaluates the order through
the same qualification endpoints.

## Rules

- Only **delivered** orders can be evaluated (a `customer_deliveries` row must
  exist).
- The order must have an assigned CRM specialist (a `happy_calls` row with
  `crm_specialist_id` not null); otherwise the qualification endpoints return
  `422` and the order is excluded from the evaluation list (`only_assigned=1`).
- The happy call must be available: `happy_calls.available_at` is null or
  `<= now()` (delivery + `crm.happy_call_delay_days`, default 7 days). Before
  that the order is excluded from the evaluation list/stats and the assigned
  specialist gets `403` from the qualification endpoints; super-admin can view
  but not evaluate.
- Questions are the **active** rows from
  `/admin/crm/settings/qualification-questions`.
- Answers are **order-scoped**: one row per invoice + question.
- Each answer snapshots the question (`question_text`, `question_description`)
  and stores:
  - `answer_text` — required text
  - `score` — required integer `1..10`
- The frontend handles next/prev; the API accepts a batch of answers.
- When every active question is answered:
  - `average = round(sum(scores) / count, 1)`
  - stored on `invoices.qualification_average`
  - `invoices.qualification_completed_at` is set.
- Once completed, the order is **frozen**: the average is calculated once and
  the snapshotted questions/answers are returned. Later question edits,
  additions, or deletions do not affect it.
- New orders use the current active question list.
- Customer satisfaction score / score history are derived from the invoices
  (`CustomerProfileStats`, `GET /admin/customers/{customer}/scores`); completing
  the qualification updates them automatically.

## Access

- Delivery staff with `production.deliveries.view|manage` can view delivered
  orders and evaluate assigned ones; unassigned delivered orders are blocked
  with `422` until a CRM specialist is assigned.
- A CRM specialist with `crm.happy-calls.view` / `crm.happy-calls.evaluate` can
  access only invoices whose happy-call record is assigned to them
  (`happy_calls.crm_specialist_id = current admin`) and available
  (`available_at` null or `<= now()`). This also scopes
  `GET /admin/deliveries` and `GET /admin/deliveries/qualification-stats` to
  their assigned, available delivered orders.
- CRM managers do not evaluate unless they are the assigned specialist.
- `GET /admin/deliveries/qualification-stats` returns `pending`, `completed` and
  `total` counts for delivered orders with an assigned CRM specialist (scoped
  for CRM-only users); the evaluation list accepts
  `qualification_status=pending|completed` and `only_assigned=1`.

## 1. Get the order qualification

`GET /admin/deliveries/{invoice}/qualification`

```json
{
  "data": {
    "qualification": {
      "invoice_id": 12,
      "pre_invoice_code": "12345",
      "average": null,
      "completed": false,
      "answered_count": 1,
      "total_count": 3,
      "questions": [
        {
          "id": 1,
          "question": "چه محصولی مورد نظر شماست؟",
          "description": "شرح مختصر محصول درخواستی",
          "answer_text": "ماگ حرارتی",
          "score": 8
        },
        {
          "id": 2,
          "question": "حجم تقریبی سفارش چقدر است؟",
          "description": "تعداد محصول یا واحد",
          "answer_text": null,
          "score": null
        }
      ]
    }
  }
}
```

- `average` is `null` until every active question is answered.
- `completed` is true once the average is stored.
- `answered_count` / `total_count` are based on active questions.

## 2. Save answers

`POST /admin/deliveries/{invoice}/qualification`

```json
{
  "answers": [
    { "question_id": 1, "answer_text": "ماگ حرارتی", "score": 8 },
    { "question_id": 2, "answer_text": "۵۰۰ عدد", "score": 9 },
    { "question_id": 3, "answer_text": "دو هفته", "score": 7 }
  ]
}
```

- Upserts the answers for the invoice.
- Answers for inactive questions are ignored.
- When all active questions are answered, the average is calculated and stored.
- Returns the same shape as `GET`.

## 3. Delivery detail for the evaluation page

`GET /admin/deliveries/{invoice}` returns the delivery order (`delivery_order`)
used by the evaluation page. Accessible to delivery staff or the CRM specialist
assigned to the invoice's happy call.

## Question changes

| Change | Effect on a completed order | Effect on a new order |
|---|---|---|
| Edit question | Unchanged (snapshot kept) | Uses the edited text |
| Add question | Unchanged | New question is included |
| Delete question | Unchanged (answer keeps its snapshot) | Question is gone |

Deleting a question sets the answer's `crm_qualification_question_id` to `null`
(`nullOnDelete`); the snapshotted `question_text` preserves the history.

## Guards

| Action | Requires |
|---|---|
| `show` delivery/qualification | delivery permission or assigned CRM specialist (`crm.happy-calls.view/evaluate`) |
| `store` qualification | delivery manage permission or assigned CRM specialist (`crm.happy-calls.evaluate`) |
| evaluation | a `customer_deliveries` row for the invoice; at least one active question; valid scores |

## Errors

| HTTP | When |
|---|---|
| 401 | Missing/invalid admin token |
| 403 | Missing permission or not the assigned CRM specialist |
| 404 | Invoice not found |
| 422 | Order not delivered, no assigned CRM specialist, no active questions, invalid score, missing answer text |

## Connection to CRM referral (evaluation state 4)

`POST /admin/input-requests/{lead}/approve` with `action = crm_cartable` requires
a delivered order with `qualification_completed_at` set for the **same
customer and organizational unit** as the lead, plus a bound CRM specialist.
Completing the happy-call evaluation unlocks this condition. Exception:
CRM-originated leads (`leads.crm_specialist_id` set to a valid active
`crm-specialist`) are eligible without a prior purchase, and only the
`crm_cartable` action (or reject) is allowed for them.

## Confirmed decisions

1. Only delivered orders can be evaluated.
2. Questions are the current active CRM qualification questions.
3. Answers are order-scoped with `answer_text` + `score` (1–10).
4. The frontend handles next/prev; the API accepts a batch.
5. The average is stored on the invoice with one decimal.
6. The assigned CRM specialist evaluates the happy call; delivery permissions remain unchanged.
7. Once completed, the order is locked and disappears from pending happy-call lists.
