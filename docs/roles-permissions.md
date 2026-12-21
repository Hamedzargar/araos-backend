# Roles, modules & permissions — API contract

Base path: `/admin` · auth: Sanctum `admin-api` Bearer token.

## Model

- **Module** = display gate (menu/section). Derived from `config/permissions.php`.
- **Permission** = action gate. Name is `{module}.{action}`; an `.own` suffix
  limits the action to the admin's own records (`created_by = user`).
- **Role** = a global bundle of `modules[]` + `permissions[]`. Created by
  super-admin. No department scoping.
- **Department** = fixed seeded grouping + filter only. No permission effect.
- **Admin** = roles + departments (grouping).

```
Role: { modules: [...], permissions: [...] }
Admin: { roles: [...], departments: [...] }
Frontend: menu = union(role.modules), actions = union(role.permissions)
```

## 1. Modules

`GET /admin/modules` (permission `admins.roles.assign`)

```json
{
  "modules": [
    {
      "key": "products",
      "label": "محصولات",
      "permissions": [
        { "name": "products.view", "label": "مشاهده محصولات", "scope": "all" },
        { "name": "products.view.own", "label": "مشاهده محصولات (فقط رکوردهای خودم)", "scope": "own" }
      ]
    }
  ]
}
```

- Derived from `config/permissions.php`; adding a module there includes it here.
- `scope` is `all` (no suffix) or `own` (`.own` suffix).
- The `settings` module covers global settings and audit logs:
  `settings.view`, `settings.manage`, `audit-logs.view`.
  `settings.view` / `settings.manage` gate `/admin/settings` (see
  `docs/flows/29-app-settings.md`).
- The `sales` module includes the shop: `sales.shop.view`, `sales.shop.manage`.
- Audit logs are protected by `audit-logs.view` (super-admin bypasses).

## 2. Permission catalog

`GET /admin/permissions` (permission `admins.roles.assign`)

### Marketing funnel v2 additions

- `marketing.leads.prospect` — «پرواسپکتور» (can be assigned / claim marketing leads).
- `sales.leads.negotiate` — «مذاکره‌کننده» (can be assigned / claim sale leads).
- `marketing.lead-categories.view/create/edit/delete` — request categories.

`marketing.leads.prospect` and `sales.leads.negotiate` are **mutually exclusive**
per admin (reject at role/permission assignment if both are present).

### Supply role additions

- `supply.officer` — «کارشناس تامین»
- `supply.printed-officer` — «کارشناس چاپ»
- `supply.manager` — «مدیر تامین»
- `supply.printed-manager` — «مدیر چاپ»

These permissions take precedence over the legacy module permissions for the
affected supply screens (suppliers, inquiries, approval requests, supply orders,
supplier accounting). Admins without any new supply permission keep the legacy
behavior. Existing `.own` permissions remain for other parts.

- Printed roles (`supply.printed-officer`, `supply.printed-manager`) can only
  access printed items.
- Non-printed roles can access printed and non-printed items.
- Assigned-admin picker: `GET /admin/admins?supply_permission=officer|printed_officer`
  filters by permission, excludes super-admins, and uses no department filter.
- Supplier assignment validation: printed supplier → `supply.printed-officer`;
  non-printed supplier → `supply.officer` and not `supply.printed-officer`.

### CRM second-lead additions

- `crm.leads.view` — view the second-lead queue / brief / CRM cartable.
- `crm.leads.create` — CRM add-lead for an existing customer.
- `crm.leads.manage` — run the second-lead evaluation.
- `crm.leads.prospect` — «پرواسپکتور CRM» (can be assigned as a CRM prospector).

Returns `groups[]` (same shape as modules) and a flat `permissions[]` list with
`id`, `name`, `label`.

## 3. Roles

| Method | Route | Purpose |
|---|---|---|
| GET | `/admin/roles?search=&per_page=` | list global roles |
| GET | `/admin/roles/{role}` | role + permissions + counts |
| POST | `/admin/roles` | create role |
| PUT | `/admin/roles/{role}` | update label/description/modules/permissions |
| DELETE | `/admin/roles/{role}` | delete (blocked if assigned) |

All require `admins.roles.assign`.

### Create

```json
{
  "name": "supplier-manager",
  "label": "مدیر تامین",
  "description": "مدیریت تامین‌کنندگان",
  "modules": ["suppliers", "inquiries"],
  "permissions": [
    "suppliers.view", "suppliers.create", "suppliers.edit",
    "inquiries.view", "inquiries.submit"
  ]
}
```

- `name` is immutable after creation.
- `modules` must be existing module keys.
- `permissions` must be existing `admin-api` permission names.
- No enforcement that permissions belong to modules (human responsibility).

### Update

```json
{
  "label": "مدیر تامین ارشد",
  "description": "...",
  "modules": ["suppliers"],
  "permissions": ["suppliers.view", "suppliers.edit"]
}
```

`modules` and `permissions` replace the role's sets.

### Delete

- `409` for `super-admin`.
- `409` when the role is assigned to any admin.

### Role resource

```json
{
  "id": 12,
  "name": "supplier-manager",
  "label": "مدیر تامین",
  "description": "...",
  "modules": ["suppliers", "inquiries"],
  "permissions": ["suppliers.view", "suppliers.edit"],
  "permissions_count": 2,
  "admins_count": 1,
  "created_at": "1405/09/08 10:00",
  "updated_at": "1405/09/08 10:00"
}
```

## 4. Effective access

`GET /admin/auth/me` and `GET /admin/auth/permissions` return:

```json
{
  "is_super_admin": false,
  "modules": ["suppliers", "inquiries"],
  "permissions": ["suppliers.view", "suppliers.edit", "inquiries.view"],
  "departments": [
    { "id": 2, "key": "supply", "name": "تامین" }
  ]
}
```

- `modules` = union of the admin's role modules.
- `permissions` = union of role permissions + direct permissions.
- `departments` = the admin's departments (grouping only).
- Super-admin → `is_super_admin: true`, `modules` = all modules,
  `permissions: ["*"]`.

## 5. Departments

Fixed seeded list:

`product`, `supply`, `warehouse`, `design`, `production`, `operation`,
`marketing`, `sale`, `finance`, `crm`, `hr`, `management`.

- Departments are grouping + filtering only. No permission effect, **except**
  warehouse-user and supplier-marketer assignment, which are restricted to
  admins sharing a department with the acting admin (super-admins bypass).
- `GET /admin/departments/{department}` returns the department plus `roles[]`,
  each with the users who have that role:

```json
{
  "data": {
    "id": 2,
    "name": "تامین",
    "slug": "supply",
    "admins_count": 1,
    "roles": [
      {
        "role": "supplier-manager",
        "users": [
          { "id": 7, "full_name": "علی احمدی", "email": "ali@example.com" }
        ]
      }
    ]
  }
}
```

- `department_id` remains on `approval_requests` for filtering. It was removed
  from `suppliers`; suppliers are grouped by their categories/work areas instead.
- `GET /admin/suppliers` no longer accepts `department_id`.

## 6. Admin assignment

`POST /admin/admins` / `PUT /admin/admins/{admin}`:

```json
{
  "first_name": "علی",
  "last_name": "احمدی",
  "email": "ali@example.com",
  "password": "password123",
  "password_confirmation": "password123",
  "roles": ["supplier-manager"],
  "departments": [2]
}
```

- `roles` = global role names.
- `departments` = department ids (grouping only).

## 7. Frontend gating

```ts
can(permission) {
  if (isSuperAdmin) return true;
  return permissions.includes(permission) || permissions.includes(permission + '.own');
}
```

| UI element | Rule |
|---|---|
| Menu item / page route | show when the module is in `modules` |
| Create button | `can('<module>.create')` |
| Edit button / inline edit | `can('<module>.edit')` |
| Delete button | `can('<module>.delete')` |
| Archive | `can('<module>.archive')` |
| Approve / reject | `can('<module>.approve')` |
| `.own` action | `can('<module>.<action>.own')` and `record.created_by === currentUserId` |
| Super-admin | `is_super_admin = true` → show everything |

- The backend enforces permissions and `.own` scope; the UI is a convenience.
- After role/permission changes, refresh `GET /admin/auth/permissions`.
- No `department_slug` is needed for permissions.

## 8. Errors

| HTTP | When |
|---|---|
| 401 | Missing/invalid admin token |
| 403 | Missing permission |
| 404 | Role/department not found |
| 409 | Deleting `super-admin` or a role assigned to admins |
| 422 | Invalid module, unknown permission, duplicate role name |
