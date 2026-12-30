# AraOS Docker deployment (local corp server)

Self-contained Docker Compose stack for the AraOS API and dashboard.
Additive: the existing `deploy/` scripts for the live server are untouched.

## Stack

| Service | Purpose |
|---|---|
| `proxy` | nginx on port 80; single origin |
| `api` | PHP 8.4 FPM (Laravel 13) |
| `queue` | `php artisan queue:work` (database queue) |
| `scheduler` | `php artisan schedule:work` |
| `dashboard` | Next.js 16 (Node 22) |
| `db` | PostgreSQL 17 (internal only) |

Routing on `http://172.20.33.2/`:

- `/admin/*`, `/sanctum/*`, `/up` → Laravel API
- `/storage/*` → media files
- everything else → Next.js dashboard

PHP extensions include `pdo_pgsql`, `pgsql`, `mbstring`, `bcmath`, `gd`, `zip`, `intl`, `exif`, `opcache`, `pcntl`, `curl`, `gmp` — enough for mPDF and PhpSpreadsheet.

## Directory layout

```
/opt/araos/
  araos-api/        # this repo
  araos-dashboard/  # frontend repo (sibling)
```

## First deploy (fresh Ubuntu)

```bash
sudo mkdir -p /opt/araos
sudo git clone https://github.com/Hamedzargar/araos-backend.git /opt/araos/araos-api
cd /opt/araos/araos-api
sudo bash deploy/docker/bootstrap.sh
```

The script:

1. installs Docker Engine + Compose plugin if missing,
2. clones the dashboard repo as a sibling if missing,
3. creates `deploy/docker/.env` with a generated `APP_KEY`, DB password and admin password,
4. builds and starts the stack,
5. runs migrations and `MinimalSeeder` (permissions, admin, reference data — no demo products/leads),
6. prints the dashboard URL and admin credentials.

Access: `http://172.20.33.2/`

## Update

```bash
cd /opt/araos/araos-api
sudo bash deploy/docker/deploy.sh
```

It pulls both repos, rebuilds, recreates the containers, and the API entrypoint runs migrations.

After an update that adds permissions or roles, re-run the minimal seeder:

```bash
docker compose -f deploy/docker/docker-compose.yml --env-file deploy/docker/.env \
  exec -T --user www-data api php artisan db:seed --class=MinimalSeeder --force
```

The `scheduler` service runs `php artisan schedule:work` (required for
`leads:sla` and `happy-calls:activate-due`).

## Useful commands

```bash
cd /opt/araos/araos-api
COMPOSE="docker compose -f deploy/docker/docker-compose.yml --env-file deploy/docker/.env"

$COMPOSE ps
$COMPOSE logs -f api
$COMPOSE logs -f queue
$COMPOSE logs -f scheduler
$COMPOSE logs -f dashboard
$COMPOSE logs -f proxy
$COMPOSE exec api php artisan migrate:status
$COMPOSE exec api php artisan about
```

## Changing the IP / domain

Edit `deploy/docker/.env`:

- `APP_URL=http://<new-host>`
- `CORS_ALLOWED_ORIGINS=http://<new-host>`
- `SANCTUM_STATEFUL_DOMAINS=<new-host>`

Then recreate:

```bash
sudo bash deploy/docker/deploy.sh
```

The dashboard does **not** need a rebuild because `NEXT_PUBLIC_API_URL=/` is same-origin.

## SSL later

HTTP is the default. To add TLS:

1. Put `fullchain.pem` and `privkey.pem` in `deploy/docker/nginx/certs/`.
2. Add a `listen 443 ssl;` server block to `deploy/docker/nginx/proxy.conf` and redirect 80 → 443.
3. Set `APP_URL=https://<host>`, `CORS_ALLOWED_ORIGINS=https://<host>`, `SESSION_SECURE_COOKIE=true`.
4. Recreate the stack.

## Backups

```bash
cd /opt/araos/araos-api
COMPOSE="docker compose -f deploy/docker/docker-compose.yml --env-file deploy/docker/.env"

# Database
$COMPOSE exec -T db pg_dump -U araos -d araos_api > araos_api.sql

# Media (volume name is araos_api_storage)
docker run --rm -v araos_api_storage:/data -v "$PWD":/backup alpine \
  tar czf /backup/araos-storage.tgz -C /data .
```

Restore:

```bash
cat araos_api.sql | $COMPOSE exec -T db psql -U araos -d araos_api
docker run --rm -v araos_api_storage:/data -v "$PWD":/backup alpine \
  sh -c 'cd /data && tar xzf /backup/araos-storage.tgz'
```

## Notes

- The live server's existing `deploy/deploy.sh`, `nginx.conf`, `php-fpm.conf` and systemd unit are unchanged.
- `MinimalSeeder` is additive; `DatabaseSeeder` (with demo data) is still available for dev.
- `ADMIN_SEED_TESTER=false` in the generated `.env` prevents the hardcoded tester admin.
- `APP_SEED_DEMO_DATA=false` keeps demo catalog data out.
- `config/app.php` now uses `APP_TIMEZONE` (defaults to `UTC` if unset).
- The `.env` file is git-ignored and should stay `chmod 600`.
