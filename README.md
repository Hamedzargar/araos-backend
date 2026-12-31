# AraOS Backend API

Laravel 13 backend for the AraOS E-commerce Catalog System. Serves a single first-party frontend app on port 3000:

- **App** (port 3000) — one SPA for both customer and admin flows; `auth_token` (customer, `sanctum` guard) and `admin_auth_token` (admin, `admin-api` guard) cookies

## Stack

- PHP 8.4+ / Laravel 13
- PostgreSQL (Eloquent ORM)
- Sanctum (stateful token auth)
- Spatie Media Library (media uploads)
- Spatie Permission (roles & permissions)

## Local Setup

```bash
composer install
copy .env.example .env        # then edit DB credentials
php artisan key:generate
php artisan migrate:fresh --seed
php artisan serve
```

The seeder creates a super-admin (credentials from `ADMIN_SEED_EMAIL` / `ADMIN_SEED_PASSWORD` in `.env`, defaults `superadmin@ara.com` / `852456`).

## API Conventions

- All admin endpoints live under `/admin/*` and require the `admin-api` Sanctum guard.
- Auth: `POST /admin/auth/login` → returns `access_token` + sets `admin_auth_token` cookie.
- Responses use API Resources (`app/Http/Resources`) for consistent JSON shapes.
- Validation lives in Form Requests (`app/Http/Requests`), business logic in Actions (`app/Actions`).
- New feature playbook: [`docs/adding-a-new-api-feature.md`](docs/adding-a-new-api-feature.md).

### Key resources

| Resource | Endpoints |
|---|---|
| Products | `GET/POST /admin/products`, `GET/PUT/DELETE /admin/products/{id}`, `POST /admin/products/{id}/archive` |
| Bundles | `GET/POST /admin/bundles`, `GET/PUT/DELETE /admin/bundles/{id}`, `POST /admin/bundles/{id}/archive`, `POST /admin/bundles/{id}/recalculate` |
| Categories | `GET/POST /admin/product-categories`, `GET/POST /admin/bundle-categories` |
| Brands | `GET/POST /admin/product-brands` |
| Tags/Badges | `/admin/bundle-tags`, `/admin/bundle-badges` |
| Suppliers | `GET/POST /admin/suppliers` |
| Operations | `GET/POST /admin/operations`, groups, bulk price updates |
| Inquiries | `GET /admin/inquiries`, `POST /admin/inquiries/manual`, `POST /admin/inquiries/{inquirySupplier}/submit` |
| Media | `POST /admin/media/upload`, `DELETE /admin/media/{media}` |

### Bundle BOM

Bundles carry a nested Bill of Materials (`bundle_bom_items`) — a tree of products with `parent_id` (null = root), `quantity`, `check_mode` (`normal`/`mandatory`), `is_changeable`, `change_type` (`alternative`/`custom_design`), and `alternatives` (JSON array). `POST/PUT /admin/bundles` replace the whole BOM + brandings on save.

### Terminology

All user-facing Persian strings must follow the canonical dictionary in
[`docs/glossary.md`](docs/glossary.md). Key terms: **Bundle = محصول**,
**Product = کالا**, **Inquiries = قیمت‌گذاری خرید**,
**Price-inquiries = استعلام کالا**, **Sale-pricing = قیمت‌گذاری فروش**.
Do not introduce synonyms (پک، باندل، پکیج) in new strings.

## Deployment (Ubuntu)

See `deploy/` for nginx + systemd templates and a deploy script.

### Server requirements

- PHP 8.4+ with `pdo_pgsql` extension
- Composer 2
- PostgreSQL 14+
- Nginx
- (optional) Redis, Supervisor

### Steps

```bash
# 1. Clone
git clone https://github.com/Hamedzargar/araos-backend.git /var/www/araos-api
cd /var/www/araos-api

# 2. Install deps & env
composer install --no-dev --optimize-autoloader
cp .env.production.example .env
php artisan key:generate
# edit .env (DB creds, APP_URL, CORS_ALLOWED_ORIGINS, SANCTUM_STATEFUL_DOMAINS, ADMIN_SEED_*)

# 3. Database
php artisan migrate --force
php artisan db:seed

# 4. Storage symlink (public media)
php artisan storage:link

# 5. Permissions
chown -R www-data:www-data /var/www/araos-api/storage

# 6. Nginx + PHP-FPM (see deploy/nginx.conf)
cp deploy/nginx.conf /etc/nginx/sites-available/araos-api
ln -s /etc/nginx/sites-available/araos-api /etc/nginx/sites-enabled/
nginx -t && systemctl reload nginx

# 7. Queue worker (database driver) - run via systemd or supervisor
# see deploy/araos-api-worker.service
```

### Deploy notes

- **Scheduler:** run `php artisan schedule:work` (or cron `php artisan schedule:run`
  every minute). Besides `leads:sla`, the scheduler runs
  `happy-calls:activate-due` every minute to release delivered orders into the
  CRM evaluation queue after `crm.happy_call_delay_days` and send the
  happy-call notifications. Without the scheduler those notifications are not
  sent until the next run.
- **Seeders after deploy:** run `php artisan db:seed --class=MinimalSeeder --force`
  (or `PermissionSeeder` + `RoleSeeder`) so the new permissions
  `marketing.leads.death-pool.view/manage` and `crm.leads.pools.view/manage`
  exist and are granted to `marketing-team-lead` / `crm-manager`. RoleSeeder is
  idempotent (`syncPermissions`).
- **Notification settings after deploy:** `NotificationSettingSeeder` now holds
  108 overrides (adds `lead_discrepancy_registered` and
  `lead_discrepancy_reviewed`). Run
  `php artisan db:seed --class=NotificationSettingSeeder --force` so the role
  filters for the two new discrepancy notifications are applied. Without the
  seeded rows they fall back to the config defaults (`enabled: true`,
  `roles: null`) and still deliver to the resolved recipients, but ignore the
  role filter.
- **Migrations:** `2026_12_30_000001_add_previous_lead_id_to_leads_table`,
  `2026_12_30_000002_lock_previous_leads_in_death_pool`,
  `2026_12_30_000003_add_schedule_columns_to_happy_calls_table` (backfills
  existing happy calls as immediately available).
- **Tests:** `phpunit.xml` forces `DB_DATABASE=araos_api_test` and
  `tests/TestCase.php` refuses to run unless the database name ends with `_test`.

### Environment variables (production)

| Var | Purpose |
|---|---|
| `APP_ENV` | `production` |
| `APP_DEBUG` | `false` |
| `APP_URL` | public API base URL |
| `APP_KEY` | app encryption key (`php artisan key:generate`) |
| `DB_*` | PostgreSQL connection |
| `CORS_ALLOWED_ORIGINS` | comma-separated SPA origins |
| `SANCTUM_STATEFUL_DOMAINS` | comma-separated first-party cookie domains |
| `ADMIN_SEED_EMAIL` / `ADMIN_SEED_PASSWORD` | initial super-admin (seeder only) |
| `SESSION_SECURE_COOKIE` | `true` behind HTTPS |

## Testing

```bash
php artisan test
```

## License

MIT