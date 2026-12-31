# Adding a new API feature (backend playbook)

Practical guide for building a new feature/domain API in this repo. It follows
what the code actually does today. When this guide and a flow doc disagree, the
flow doc wins for that flow; when a flow doc and the code disagree, fix one of
them.

## 1. Stack & runtime facts

- Laravel 13, PHP ^8.3, PostgreSQL, Sanctum.
- Two guards (`config/auth.php`):
  - `sanctum` → `User` (web/customer, cookie `auth_token`)
  - `admin-api` → `Admin` (admin, cookie `admin_auth_token`)
- All routes live in `routes/api.php`. `bootstrap/app.php` sets
  `apiPrefix: ''`, so there is **no `/api` prefix**: admin endpoints are
  `/admin/...`, auth endpoints are `/admin/auth/...`.
- Admin group middleware: `['auth:admin-api', EnsureAdminActive::class]`.
- Middleware aliases: `dept.permission`, `impersonation`, `role`; Laravel's
  `can:` is also used.
- `NormalizeDigits` is prepended globally to every request.
- Permissions: `spatie/laravel-permission`, catalog in `config/permissions.php`,
  seeded by `PermissionSeeder` (guard `admin-api`) and assigned by `RoleSeeder`.
- Media: `spatie/laravel-medialibrary` (see `MediaController`, `AttachMediaAction`).
- PDF: `mpdf/mpdf` via `App\Support\*Pdf*`. Excel: `phpoffice/phpspreadsheet`.
- Jalali dates: `morilog/jalali` wrapped by `App\Support\JalaliDate` and the
  `App\Casts\JalaliDate` / `JalaliDateTime` casts.
- Tests: PHPUnit 12 + paratest, test DB `araos_api_test` (PostgreSQL).
- Formatter: `vendor/bin/pint`.

## 2. Repo map

| Layer | Location | Notes |
|---|---|---|
| Routes | `routes/api.php` | One file; admin group starts at `Route::prefix('admin')` |
| Controllers | `app/Http/Controllers/Admin/` | One controller per resource; `AdminAuthController` for auth |
| Form Requests | `app/Http/Requests/<Feature>/` | Shared rules in `Concerns/` subfolders |
| Resources | `app/Http/Resources/` | Flat folder, `<Model>Resource` |
| Actions | `app/Actions/<Feature>/` | One class = one operation, `execute(...)` |
| Services | `app/Services/` | Only for logic shared across actions/flows |
| Support | `app/Support/` | Pure helpers/calculators/access helpers |
| Models | `app/Models/` | `#[Fillable([...])]` attribute, casts, relations |
| Enums | `app/Enums/` | Backed string enums with `label()` |
| Policies | `app/Policies/` | Registered explicitly in `AppServiceProvider` |
| Rules | `app/Rules/` | Custom validators (Jalali, Iranian formats, eligibility) |
| Events / Listeners / Observers | `app/Events`, `app/Listeners`, `app/Observers` | Audit + notifications |
| Notifications | `app/Notifications/` | `DomainNotification` + `NotificationCatalog` |
| Config | `config/permissions.php`, `config/settings.php`, feature configs | |
| Migrations | `database/migrations/` | Base schema is a dump in `database/schema/pgsql-schema.sql` |
| Seeders | `database/seeders/` | Reference data + roles/permissions |
| Tests | `tests/Feature/*Test.php`, `tests/Unit/` | Feature tests per flow |
| Docs | `docs/flows/NN-*.md`, `docs/*.md` | Source of truth + frontend contract |

## 3. Layering contract

| Layer | Owns | Must not |
|---|---|---|
| Controller | authorize, call FormRequest/Action, return `ApiResponse` | contain business rules, transactions, complex queries |
| FormRequest | input validation and shape | business decisions that need DB state beyond validation |
| Action | one cohesive write/operation, transaction, side effects | return HTTP responses |
| Service | reusable logic shared by multiple actions | hold HTTP concerns |
| Model | relations, casts, scopes, accessors | call HTTP / notifications |
| Resource | JSON shape, `whenLoaded` relations | query, compute business state |
| Policy / `dept.permission` | authorization in one place | duplicate permission strings across controllers |
| Support | pure helpers (pricing, dates, digits, access scopes) | depend on request lifecycle |

## 4. Golden rules

1. **Docs first.** Read the matching `docs/flows/NN-*.md` and any topical doc
   (`docs/roles-permissions.md`, `docs/validation-formats.md`,
   `docs/digit-normalization.md`, `docs/glossary.md`). If the flow doc has a
   `Current code gaps` entry touching your change, fix the gap or note it.
2. **Response envelope** — use `App\Support\ApiResponse` only:
   - success: `ApiResponse::success($data, $meta, $status)` → `{ data, meta? }`
   - paginated: `ApiResponse::success(Resource::collection($page), ApiResponse::paginationMeta($page))`
   - create: `201`; delete: `204` with empty body
   - domain failure: `ApiResponse::error($code, $message, $details, $status)`
     → `{ error: { code, message, details } }` (e.g. `409 resource_in_use`)
   - validation failure is Laravel's default `422 { message, errors }`; do not
     wrap it in `ApiResponse::error`.
3. **Permissions** — add new permission names to `config/permissions.php`
   (`module` → `label` + `permissions` map), gate routes with
   `dept.permission:<perm>|<perm>` or `can:<perm>`, and enforce record scope in
   a policy/access helper. `super-admin` bypasses everything via `Gate::before`.
   `.own` suffix = `created_by = current admin`.
4. **Digits** — never re-implement normalization; the global middleware already
   converts Persian/Arabic/fullwidth digits before validation. Use
   `DigitNormalizer` only for non-request input (imports, commands).
5. **Iranian formats** — reuse `App\Support\IranianFormats` constants
   (`MOBILE`, `PHONE`, `NATIONAL_ID`, `POSTAL_CODE`, `SHEBA`, ...) in rules;
   never inline regexes. See `docs/validation-formats.md`.
6. **Dates** — accept Jalali via `App\Rules\JalaliDate` / `JalaliDateTime`,
   store Gregorian, output Jalali strings through `JalaliDate::toJalali*` in
   resources.
7. **Persian strings** — follow `docs/glossary.md` (Bundle = محصول,
   Product = کالا, ...). No synonyms.
8. **Audit** — add `HasAuditLog` to the model and register the model with
   `AuditObserver` in `AppServiceProvider::registerAuditableObservers()`.
9. **Notifications** — add a factory method to `NotificationCatalog`, send via
   `Notifier::toAdmin(s)`, and register the type in `config/notifications.php`
   / `docs/notifications.md` if it is user-configurable.
10. **Transactions** — wrap multi-write operations in `DB::transaction(...)`
    inside the Action; use `lockForUpdate()` when checking balances/capacity.
11. **Reuse before creating** — check `app/Support`, `app/Actions`, `app/Rules`,
    `app/Http/Requests/*/Concerns` for an existing helper/rule first.
12. **Minimal diff** — no unrelated refactors, no renamed endpoints, no
    response-shape changes without a doc update and frontend brief.

## 5. Step-by-step recipe (new admin API feature)

### Step 0 — Write/confirm the flow doc

Create `docs/flows/NN-<name>.md` (next number) and add a row to
`docs/flows/00-README.md`. Use this structure (see `01-product-categories.md`,
`29-app-settings.md`):

```markdown
# NN — Feature name

- Flow ID: `<domain>.<feature>`
- Status: draft
- Audience: Admin frontend
- Base path: `/admin/<resource>`
- Auth: `auth:admin-api`
- Permissions: `<module>.view`, `<module>.manage`

## Purpose
## Rules
## 1. List ... (endpoint, query, response 200 JSON)
## 2. Show ...
## 3. Create ... (payload, validation table, response 201)
## 4. Update ...
## 5. Delete ... (204 / 409 resource_in_use)
## State / side effects
## Schema / migration
## Seed data
## Current code gaps
```

### Step 1 — Migration

The base schema is a squashed dump (`database/schema/pgsql-schema.sql`); only
incremental migrations exist in `database/migrations/`. Add a new dated file:

```
database/migrations/YYYY_MM_DD_NNNNNN_<description>.php
```

- One table per migration; no later `ALTER TABLE` for the same table unless it
  is a real follow-up migration.
- Use `foreignId(...)->constrained(...)`, `timestamps()`, indexes on filter
  columns, and `decimal` for money.
- Verify with `php artisan migrate:fresh --seed` on a scratch DB and the test
  suite (`RefreshDatabase`).

### Step 2 — Model + enum

```php
#[Fillable(['name', 'status', 'created_by'])]
class Thing extends Model
{
    use HasAuditLog, HasFactory;

    protected $casts = [
        'status' => ThingStatus::class,
        'happened_at' => JalaliDateTime::class,
    ];

    public function creator(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'created_by');
    }
}
```

- Fixed value sets go in `app/Enums/<Name>.php` as a string-backed enum with a
  `label(): string` method (Persian label per glossary).
- Register the model with `AuditObserver` in `AppServiceProvider` if auditable.

### Step 3 — Permission catalog

Add the permission names to `config/permissions.php` under the owning module.
Then run the seeders (`PermissionSeeder`, `RoleSeeder`) or add the permission
to the relevant seeded roles. Permission names are code contracts; labels are
display-only.

### Step 4 — FormRequest

`app/Http/Requests/<Feature>/StoreThingRequest.php`:

```php
class StoreThingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // route middleware + controller policy handle auth
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'status' => ['nullable', Rule::enum(ThingStatus::class)],
            'phone' => ['nullable', 'string', 'regex:'.IranianFormats::MOBILE],
            'happened_at' => ['nullable', new JalaliDate],
        ];
    }
}
```

- Put shared rules in `app/Http/Requests/<Feature>/Concerns/`.
- Use `Rule::enum(...)`, `Rule::exists(...)`, `Rule::unique(...)`.
- `UpdateThingRequest` mirrors create with `sometimes`.

### Step 5 — Resource

```php
class ThingResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'status' => $this->status?->value,
            'status_label' => $this->status?->label(),
            'creator' => $this->whenLoaded('creator', fn () => $this->creator ? [
                'id' => $this->creator->id,
                'full_name' => $this->creator->first_name.' '.$this->creator->last_name,
            ] : null),
            'created_at' => JalaliDate::toJalaliDateTime($this->created_at),
        ];
    }
}
```

- Always guard relations with `whenLoaded`.
- Cast decimals to `(float)` and expose enum `value` + `label`.

### Step 6 — Policy

`app/Policies/ThingPolicy.php` with `viewAny`, `view`, `create`, `update`,
`delete`; register it in `AppServiceProvider::boot()` via
`Gate::policy(Thing::class, ThingPolicy::class)`.

```php
public function viewAny(Admin $user): bool
{
    return $user->can('things.view') || $user->can('things.manage');
}
```

For record-level scoping (`.own`), add a scope/access helper in
`app/Support/*Access.php` instead of scattering checks.

### Step 7 — Action

`app/Actions/Thing/CreateThingAction.php`:

```php
class CreateThingAction
{
    public function execute(array $data, ?int $adminId = null): Thing
    {
        return DB::transaction(function () use ($data, $adminId) {
            $thing = Thing::create([...$data, 'created_by' => $adminId]);

            Notifier::toAdmins(
                Notifier::withPermission('things.manage', 'things.view'),
                NotificationCatalog::thingChanged($thing, 'created', Notifier::actor()),
                Notifier::actor(),
            );

            return $thing;
        });
    }
}
```

- Throw `ValidationException::withMessages([...])` for business-rule failures
  that should surface as `422` on a field.
- Use `ApiResponse::error(...)` only in the controller for domain errors that
  are not field validation (e.g. `409 resource_in_use`).
- Put reusable calculations in `app/Support` (e.g. `*PricingCalculator`,
  `*TotalsCalculator`) or a `Service` if shared across actions.

### Step 8 — Controller

```php
class ThingController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Thing::class);

        $things = Thing::query()
            ->with('creator')
            ->when($request->filled('search'), fn ($q) => $q->where('name', 'like', '%'.$request->search.'%'))
            ->orderByDesc('id')
            ->paginate(min($request->integer('per_page', 15), 100));

        return ApiResponse::success(
            ThingResource::collection($things),
            ApiResponse::paginationMeta($things),
        );
    }

    public function store(StoreThingRequest $request): JsonResponse
    {
        $this->authorize('create', Thing::class);

        $thing = (new CreateThingAction)->execute(
            $request->validated(),
            auth('admin-api')->id(),
        );

        return ApiResponse::success(new ThingResource($thing), [], 201);
    }
}
```

- Keep controllers thin. If a controller has a big query, move it to a scope on
  the model or a Support query helper (see `SaleProductQuery`).
- Do not return a bare `Resource::collection($paginator)` for new endpoints:
  it emits Laravel's `links`/`meta` shape instead of `ApiResponse::paginationMeta`.
  (Some older controllers still do this — don't copy them.)

### Step 9 — Routes

Inside the admin group in `routes/api.php`:

```php
Route::prefix('things')->group(function () {
    Route::get('/', [ThingController::class, 'index'])
        ->middleware('dept.permission:things.view|things.manage');
    Route::post('/', [ThingController::class, 'store'])
        ->middleware('dept.permission:things.manage');
    Route::get('{thing}', [ThingController::class, 'show'])
        ->middleware('dept.permission:things.view|things.manage');
    Route::put('{thing}', [ThingController::class, 'update'])
        ->middleware('dept.permission:things.manage');
    Route::delete('{thing}', [ThingController::class, 'destroy'])
        ->middleware('dept.permission:things.manage');
});
```

- Register static routes (`stats`, `import`, `options`) **before** `{thing}`.
- Route-model binding uses the parameter name (`{thing}` → `Thing $thing`).
- Use `->whereNumber('thing')` when a route segment could collide.
- `dept.permission` accepts `a|b` alternatives and also matches `a.own`.

### Step 10 — Tests

Add `tests/Feature/ThingTest.php`:

```php
class ThingTest extends TestCase
{
    use RefreshDatabase;

    protected function makeAdmin(): Admin
    {
        $role = Role::firstOrCreate(['name' => 'super-admin', 'guard_name' => 'admin-api']);
        $admin = Admin::create([...]);
        $admin->assignRole($role);

        return $admin;
    }

    public function test_creating_a_thing_returns_201(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $this->postJson('/admin/things', ['name' => 'Sample'])
            ->assertCreated()
            ->assertJsonPath('data.name', 'Sample');
    }
}
```

- Cover happy path, validation `422`, permission `403`, and domain errors
  (`409`/`404`).
- Use `actingAs($admin, 'admin-api')`; there are almost no factories, so build
  records directly in helpers.
- Run: `php artisan test --filter=ThingTest`.
- Format: `vendor/bin/pint --test app/... tests/...` (then `vendor/bin/pint`
  on touched files).

### Step 11 — Docs + frontend brief

Update the flow doc with the final endpoint, payload, response, state changes,
schema, and `Current code gaps`. Update any topical doc
(`docs/roles-permissions.md` for new permissions, `docs/notifications.md` for
new notification types, `docs/validation-formats.md` for new formats). Then
send the frontend brief (endpoints, auth, shapes, enums, permissions, deploy
notes).

## 6. Helpers to reuse

| Need | Use |
|---|---|
| Response envelope | `App\Support\ApiResponse` |
| Unique slug | `App\Support\Slug::unique(...)` |
| Persian/Arabic digits | global `NormalizeDigits` middleware; `DigitNormalizer` for imports |
| Iranian field formats | `App\Support\IranianFormats` |
| Jalali dates | `App\Support\JalaliDate`, `App\Rules\JalaliDate`, `JalaliDateTime`, casts |
| Pricing / totals | `BundlePricingCalculator`, `PreInvoicePricingCalculator`, `PreInvoiceTotalsCalculator`, `Price`, `ExchangeRate` |
| Access scoping | `LeadAccess`, `SaleAccess`, `CrmAccess`, `DesignAccess`, `SupplyAccess`, `WarehouseAccess`, `HappyCallAccess` |
| Audit | `HasAuditLog` + `AuditObserver` + `AuditContext` |
| Notifications | `Notifier`, `NotificationCatalog`, `NotificationSettings` |
| Settings | `AppSettings` (`config/settings.php`) |
| Media | `MediaController` upload + `AttachMediaAction` / `Sync*MediaAction` |
| PDF / Excel | `InvoicePdf`, `PreInvoicePdf`, `ProductionPdfRenderer`; `phpspreadsheet` via existing import/export controllers |

## 7. Pitfalls seen in this repo

- **Two pagination shapes.** New endpoints must use
  `ApiResponse::success(..., ApiResponse::paginationMeta($page))`. Do not return
  a paginated `Resource::collection` directly.
- **Two error shapes.** Validation is Laravel default `422 { message, errors }`;
  domain errors use `ApiResponse::error`. Do not mix.
- **Route order.** Static segments before `{id}` parameters, otherwise model
  binding swallows them.
- **Permission drift.** Adding a permission to `config/permissions.php` is not
  enough — seeders must run, and role assignments in `RoleSeeder` may need
  updating. `docs/roles-permissions.md` must list it.
- **`dept.permission` vs `can:`.** `dept.permission` is the project middleware
  (supports `|` alternatives and `.own` fallback); `can:` is Laravel's Gate.
  Prefer `dept.permission` on routes and policies for record checks.
- **Super-admin bypass.** `Gate::before` grants super-admin all abilities;
  `dept.permission` also short-circuits for `super-admin`.
- **Audit observer registration.** `HasAuditLog` alone does nothing; register
  the model in `AppServiceProvider::registerAuditableObservers()`.
- **Schema dump.** The base schema is `database/schema/pgsql-schema.sql`; do not
  edit it by hand for a feature. Add a migration.
- **`apiPrefix: ''`.** Paths are `/admin/...`, not `/api/admin/...`.
- **No factories.** Most tests create models directly; follow the existing
  test helper style.
- **`TestCase` flushes `LeadOptions`.** Keep that in mind if a test touches
  lead options.

## 8. Definition of done

- [ ] Flow doc created/updated and indexed in `docs/flows/00-README.md`.
- [ ] Migration added; `migrate:fresh --seed` passes.
- [ ] Model/enum/resource/policy/request/action/controller/routes in place.
- [ ] Permissions added to `config/permissions.php` and seeded roles updated.
- [ ] Feature test covers happy path, `422`, `403`, and domain errors.
- [ ] `php artisan test --filter=<Feature>Test` passes.
- [ ] `vendor/bin/pint --test` passes on touched files.
- [ ] Topical docs updated (permissions, notifications, validation, glossary).
- [ ] Frontend brief written.

## 9. Adding a new app-facing (non-admin) API

The repo currently routes only the admin API (`routes/api.php`). If you add a
customer/app-facing API:

- Reuse the `sanctum` guard (`User` provider) and the `auth_token` cookie; do
  not create a third guard unless the identity model is different.
- Put routes in `routes/api.php` outside the `admin` prefix group, or in a new
  route file registered in `bootstrap/app.php`; keep the same `ApiResponse`
  envelope and Resource conventions.
- Add a flow doc with `Audience: App frontend` and its own permissions/access
  rules. Customer-facing endpoints typically authorize by ownership
  (`user_id`/`customer_id`) rather than Spatie permissions.
- Reuse `NormalizeDigits`, `IranianFormats`, `JalaliDate`, and the pricing
  helpers exactly as the admin side does.
