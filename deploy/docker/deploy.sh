#!/usr/bin/env bash
#
# AraOS local Docker deployment — pull + rebuild + recreate.
# Usage: sudo bash deploy/docker/deploy.sh
#
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
REPO_DIR="$(cd "$SCRIPT_DIR/../.." && pwd)"
ARAOS_ROOT="$(dirname "$REPO_DIR")"
DASHBOARD_DIR="${DASHBOARD_DIR:-$ARAOS_ROOT/araos-dashboard}"
COMPOSE_FILE="$SCRIPT_DIR/docker-compose.yml"
ENV_FILE="$SCRIPT_DIR/.env"

log() { printf '\n==> %s\n' "$*"; }

if ! command -v docker >/dev/null 2>&1; then
    echo "Docker is not installed. Run deploy/docker/bootstrap.sh first." >&2
    exit 1
fi

if [ ! -f "$ENV_FILE" ]; then
    echo "Missing $ENV_FILE. Run deploy/docker/bootstrap.sh first." >&2
    exit 1
fi

if [ ! -d "$DASHBOARD_DIR/.git" ]; then
    echo "Missing dashboard repo at $DASHBOARD_DIR." >&2
    exit 1
fi

log "Pulling API"
git -C "$REPO_DIR" pull --ff-only

log "Pulling dashboard"
git -C "$DASHBOARD_DIR" pull --ff-only

export DASHBOARD_DIR

log "Building images"
docker compose -f "$COMPOSE_FILE" --env-file "$ENV_FILE" build

log "Recreating services"
docker compose -f "$COMPOSE_FILE" --env-file "$ENV_FILE" up -d --force-recreate

log "Waiting for the API"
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

log "Pruning old images"
docker image prune -f >/dev/null || true

log "Done"
