# 24 — Order qualification

- Flow ID: `production.order-qualification`
- Status: draft
- Audience: Admin frontend (Delivery, CRM)
- Base path: `/admin`
- Auth: `auth:admin-api`
- Permissions: `production.batches.view` (read), `production.batches.manage` (save)

## Purpose

After an order is delivered to the customer, the delivery page renders the
current qualification questions and stores the customer's answers per order.
When every active question is answered, the overall average is calculated and
stored on the invoice with one decimal.

## Rules

- Only **delivered** orders can be evaluated (a `customer_deliveries` row must
  exist).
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
          "description": "تعداد بسته یا واحد",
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
| `show` | a `customer_deliveries` row for the invoice |
| `store` | a `customer_deliveries` row; at least one active question; valid scores |

## Errors

| HTTP | When |
|---|---|
| 401 | Missing/invalid admin token |
| 403 | Missing `production.batches.*` |
| 404 | Invoice not found |
| 422 | Order not delivered, no active questions, invalid score, missing answer text |

## Current code gaps

- Qualification uses `production.batches.*` permissions; dedicated
  `production.qualification.*` permissions can be added later.
- The question snapshot is text-only; the original question row may be deleted
  after the order is completed.

## Confirmed decisions

1. Only delivered orders can be evaluated.
2. Questions are the current active CRM qualification questions.
3. Answers are order-scoped with `answer_text` + `score` (1–10).
4. The frontend handles next/prev; the API accepts a batch.
5. The average is stored on the invoice with one decimal.
