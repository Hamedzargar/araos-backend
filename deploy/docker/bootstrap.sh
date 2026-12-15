#!/usr/bin/env bash
#
# AraOS local Docker deployment — first-time bootstrap (Ubuntu).
# Usage: sudo bash deploy/docker/bootstrap.sh
#
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
REPO_DIR="$(cd "$SCRIPT_DIR/../.." && pwd)"
ARAOS_ROOT="$(dirname "$REPO_DIR")"
DASHBOARD_DIR="${DASHBOARD_DIR:-$ARAOS_ROOT/araos-dashboard}"
DASHBOARD_REPO="${DASHBOARD_REPO:-https://github.com/Hamedzargar/araos-frontend.git}"
COMPOSE_FILE="$SCRIPT_DIR/docker-compose.yml"
ENV_FILE="$SCRIPT_DIR/.env"

log() { printf '\n==> %s\n' "$*"; }

if [ "$(id -u)" -ne 0 ]; then
    echo "Please run as root: sudo bash $0" >&2
    exit 1
fi

if ! command -v git >/dev/null 2>&1 \
    || ! command -v curl >/dev/null 2>&1 \
    || ! command -v openssl >/dev/null 2>&1; then
    log "Installing prerequisites"
    apt-get update
    apt-get install -y git curl openssl ca-certificates
fi

if ! command -v docker >/dev/null 2>&1; then
    log "Installing Docker Engine + Compose plugin"
    curl -fsSL https://get.docker.com | sh
    systemctl enable --now docker
fi

if ! docker compose version >/dev/null 2>&1; then
    echo "Docker Compose plugin is required." >&2
    exit 1
fi

if [ -d "$DASHBOARD_DIR" ] && [ ! -d "$DASHBOARD_DIR/.git" ]; then
    echo "Dashboard directory exists but is not a git repo: $DASHBOARD_DIR" >&2
    exit 1
fi

if [ ! -d "$DASHBOARD_DIR/.git" ]; then
    log "Cloning dashboard into $DASHBOARD_DIR"
    mkdir -p "$(dirname "$DASHBOARD_DIR")"
    git clone "$DASHBOARD_REPO" "$DASHBOARD_DIR"
fi

if [ ! -f "$ENV_FILE" ]; then
    log "Creating $ENV_FILE"
    cp "$SCRIPT_DIR/.env.example" "$ENV_FILE"

    APP_KEY="base64:$(openssl rand -base64 32)"
    DB_PASSWORD="$(openssl rand -hex 16)"
    ADMIN_PASSWORD="$(openssl rand -base64 18 | tr -d '/+=' | cut -c1-16)"

    sed -i "s|^APP_KEY=.*|APP_KEY=$APP_KEY|" "$ENV_FILE"
    sed -i "s|^DB_PASSWORD=.*|DB_PASSWORD=$DB_PASSWORD|" "$ENV_FILE"
    sed -i "s|^ADMIN_SEED_PASSWORD=.*|ADMIN_SEED_PASSWORD=$ADMIN_PASSWORD|" "$ENV_FILE"

    chmod 600 "$ENV_FILE"
fi

export DASHBOARD_DIR

log "Building images (first run can take a few minutes)"
docker compose -f "$COMPOSE_FILE" --env-file "$ENV_FILE" build

log "Starting services"
docker compose -f "$COMPOSE_FILE" --env-file "$ENV_FILE" up -d

log "Waiting for the API to finish migrations"
READY=0
for i in $(seq 1 60); do
    if docker compose -f "$COMPOSE_FILE" --env-file "$ENV_FILE" exec -T --user www-data api php artisan db:show >/dev/null 2>&1; then
        READY=1
        break
    fi
    sleep 3
done

if [ "$READY" -ne 1 ]; then
    echo "API did not become ready. Check logs:" >&2
    echo "  docker compose -f $COMPOSE_FILE --env-file $ENV_FILE logs api" >&2
    exit 1
fi

log "Seeding minimal reference data"
docker compose -f "$COMPOSE_FILE" --env-file "$ENV_FILE" exec -T --user www-data api php artisan db:seed --class=MinimalSeeder --force

ADMIN_EMAIL="$(grep '^ADMIN_SEED_EMAIL=' "$ENV_FILE" | cut -d= -f2-)"
ADMIN_PASSWORD="$(grep '^ADMIN_SEED_PASSWORD=' "$ENV_FILE" | cut -d= -f2-)"
APP_HOST="$(grep '^APP_URL=' "$ENV_FILE" | cut -d= -f2- | sed 's|https\?://||')"

log "Done"
printf 'Dashboard: http://%s/\n' "$APP_HOST"
printf 'Admin login: %s / %s\n' "$ADMIN_EMAIL" "$ADMIN_PASSWORD"
printf 'Change the admin password after the first login.\n'
