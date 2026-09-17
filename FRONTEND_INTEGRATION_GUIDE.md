# Admin & Department API - Frontend Integration Guide

## Base URL
```
http://localhost:8000/admin
```
All endpoints require **Bearer Token** authentication (Sanctum `admin-api` guard).

---

## Authentication
```http
POST /admin/auth/login
Content-Type: application/json

{
  "email": "superadmin@ara.com",
  "password": "852456"
}
```
**Response:** `{ access_token, token_type, admin }` — Use `access_token` as `Authorization: Bearer <token>`

---

## Departments

### List Departments
```http
GET /admin/departments?per_page=15
```
**Response:**
```json
{
  "data": [
    { "id": 1, "name": "فروش", "slug": "sales", "description": "دپارتمان فروش", "is_active": true, "admins_count": 2, "created_at": "...", "updated_at": "..." }
  ],
  "links": { ... },
  "meta": { ... }
}
```

### Create Department
```http
POST /admin/departments
Content-Type: application/json

{
  "name": "پشتیبانی",
  "slug": "support",
  "description": "دپارتمان پشتیبانی",
  "is_active": true
}
```
**Validation:** `name` (required, max 255), `slug` (required, unique, max 255), `description` (nullable), `is_active` (boolean)

### Get Department
```http
GET /admin/departments/{id}
```

### Update Department
```http
PUT /admin/departments/{id}
Content-Type: application/json

{
  "name": "پشتیبانی فنی",
  "is_active": false
}
```

### Delete Department
```http
DELETE /admin/departments/{id}
```
**Fails (409)** if department has assigned admins.

---

## Admins

### List Admins
```http
GET /admin/admins?per_page=15
```
**Response:**
```json
{
  "data": [
    {
      "id": 2,
      "first_name": "علی",
      "last_name": "احمدی",
      "full_name": "علی احمدی",
      "email": "ali.ahmadi@example.com",
      "email_verified_at": null,
      "roles": ["super-admin"],
      "departments": [
        { "id": 1, "name": "فروش", "slug": "sales", "role": "manager" },
        { "id": 2, "name": "پشتیبانی", "slug": "support", "role": "viewer" }
      ],
      "created_at": "...",
      "updated_at": "..."
    }
  ],
  "links": { ... },
  "meta": { ... }
}
```

### Create Admin
```http
POST /admin/admins
Content-Type: application/json

{
  "first_name": "رضا",
  "last_name": "محمدی",
  "email": "reza.mohammadi@example.com",
  "password": "password123",
  "password_confirmation": "password123",
  "departments": [
    { "department_id": 1, "role": "manager" },
    { "department_id": 2, "role": "member" }
  ]
}
```
**Validation:** `first_name`, `last_name`, `email` (unique), `password` (min 8, confirmed), `departments` (array of `department_id` + `role`)

**Role values:** `manager` | `member` | `viewer`

### Get Admin
```http
GET /admin/admins/{id}
```

### Update Admin
```http
PUT /admin/admins/{id}
Content-Type: application/json

{
  "first_name": "رضا",
  "last_name": "محمدی",
  "departments": [
    { "department_id": 1, "role": "viewer" }
  ]
}
```
- `password` is optional (only if changing)
- Sending `departments` **replaces** all existing department assignments

### Delete Admin
```http
DELETE /admin/admins/{id}
```
**Fails (403)** if trying to delete yourself.

---

## Error Responses
```json
// 422 Validation Error
{ "message": "The email field is required.", "errors": { "email": ["The email field is required."] } }

// 404 Not Found
{ "message": "دپارتمان یافت نشد" }

// 409 Conflict (delete department with admins)
{ "message": "نمی‌توان دپارتمانی که ادمین دارد را حذف کرد" }

// 403 Forbidden (delete self)
{ "message": "نمی‌توانید خودتان را حذف کنید" }
```

---

## Quick Reference

| Resource | List | Create | Show | Update | Delete |
|----------|------|--------|------|--------|--------|
| Departments | `GET /departments` | `POST /departments` | `GET /departments/{id}` | `PUT /departments/{id}` | `DELETE /departments/{id}` |
| Admins | `GET /admins` | `POST /admins` | `GET /admins/{id}` | `PUT /admins/{id}` | `DELETE /admins/{id}` |

---

## Notes for Frontend
- **Department roles** are per-department (an admin can be `manager` in Sales and `viewer` in Support)
- **Slug** must be unique for departments
- **Password** is only required on create; on update, omit or send new password with confirmation
- **Departments array** on admin create/update fully replaces existing assignments
- Pagination: use `?per_page=N` (default 15)