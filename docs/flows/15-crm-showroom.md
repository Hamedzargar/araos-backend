# 15 — CRM: Showroom

- Flow ID: `crm.showroom`
- Status: canonical
- Audience: Admin frontend
- Base path: `/admin/showroom-slots`, `/admin/showroom`
- Auth: `auth:admin-api`
- Permissions: `marketing.showroom.view`, `marketing.showroom.manage` (weekly hours and rules); `marketing.showroom-slots.view`, `marketing.showroom-slots.manage` (slots and availability)

## Purpose

Showroom slots are the bookable visit times for leads. Slots are generated from the weekly template plus dated rules.

## Rules

- Weekly hours define which weekdays are open and the base time range.
- Rules override the template for a date or weekday:
  - `open` — extend/open a window
  - `blocked` — block a window
  - `holiday` — mark the day as holiday
  - `closed` — mark the day as closed
- Slots are materialized for the next `config('showroom.horizon_days')` days.
- Saving or resetting the `showroom` app-settings group (slot minutes / horizon
  days) regenerates slots immediately (see flow 29).
- Slot statuses: `available`, `blocked`, `booked`, `reserved`, `holiday`, `closed`.
- `ShowroomScheduleGenerator` is idempotent and never overwrites `booked` / `reserved` slots.
- A lead reserves a slot on delivery; the slot becomes `booked` when the meeting completes.

## 1. Weekly hours

Permission: `marketing.showroom.view` (GET), `marketing.showroom.manage` (PUT).

`GET /admin/showroom/weekly-hours`

`PUT /admin/showroom/weekly-hours`

```json
{
  "days": [
    { "weekday": 0, "is_open": true, "start_time": "09:00", "end_time": "17:00" },
    { "weekday": 5, "is_open": false, "start_time": null, "end_time": null }
  ]
}
```

`weekday` is numeric: `0 = شنبه … 6 = جمعه`.

Response `200`:

```json
{
  "data": [
    { "id": 1, "weekday": 0, "weekday_label": "شنبه", "is_open": true, "start_time": "09:00", "end_time": "17:00" }
  ]
}
```

## 2. Rules

- `GET /admin/showroom/rules`
- `POST /admin/showroom/rules`
- `PUT /admin/showroom/rules/{rule}`
- `DELETE /admin/showroom/rules/{rule}`

Payload:

```json
{
  "title": "تعطیلی رسمی",
  "behavior": "holiday",
  "weekday": null,
  "start_date": "1405/09/01",
  "end_date": "1405/09/02",
  "start_time": null,
  "end_time": null,
  "priority": 10
}
```

## 3. Generate slots

`ShowroomSlotSeeder` calls `ShowroomScheduleGenerator::generate()`.

Equivalent command:

```bash
php artisan showroom:generate-slots
```

The generator reads `ShowroomWeekdayHour` + `ShowroomRule` and upserts slots for the horizon.

## 4. Availability

Permission: `marketing.showroom-slots.view`.

`GET /admin/showroom-slots/availability`

Query:

| Param | Type | Description |
|---|---|---|
| `from` | string | Jalali date `Y/m/d` (optional; defaults to today). |
| `days` | int | Number of days, `1–90` (default `30`). |

Response `200`:

```json
{
  "data": [
    {
      "date": "1405/08/20",
      "week_day": "شنبه",
      "is_holiday": false,
      "is_closed": false,
      "free_count": 8,
      "slots": [
        { "id": 1, "start_time": "09:00", "end_time": "10:00", "status": "available" }
      ]
    }
  ]
}
```

## 5. Slot CRUD

Permission: `marketing.showroom-slots.view` (GET), `marketing.showroom-slots.manage` (POST/PUT/DELETE).

- `GET /admin/showroom-slots`
- `POST /admin/showroom-slots`
- `PUT /admin/showroom-slots/{showroomSlot}`
- `DELETE /admin/showroom-slots/{showroomSlot}`

## Seed data

- `ShowroomWeekdayHoursSeeder` — Saturday–Wednesday open, Thursday/Friday closed.
- `ShowroomSlotSeeder` — generates the next 14 days of slots (80 slots in the demo seed).

## Current code gaps

None.
