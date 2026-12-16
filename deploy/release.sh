#!/usr/bin/env bash
# Runs on the VPS, from an uploaded release directory. Does not build source.
set -Eeuo pipefail
umask 077

BASE=/opt/tuntas-laporan
SHA="${1:?commit SHA is required}"
IMAGE="${2:?GHCR repository is required}"
[[ "$SHA" =~ ^[0-9a-f]{40}$ ]] || { echo "Invalid commit SHA" >&2; exit 1; }
[[ "$IMAGE" =~ ^ghcr\.io/[a-z0-9._-]+/[a-z0-9._-]+$ ]] || { echo "Invalid image repo" >&2; exit 1; }
RELEASE="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd -P)"
[[ "$RELEASE" == "$BASE"/releases/* && -f "$RELEASE/compose.yaml" && -f "$BASE/.env" ]] || {
  echo "Invalid release directory or missing VPS .env" >&2; exit 1;
}
mkdir -p "$BASE/backups"
exec 9>"$BASE/.deploy.lock"
flock -x 9

# Protect the previous deployment reference until the new one passes checks.
PREVIOUS="$(readlink -f "$BASE/current" 2>/dev/null || true)"
cat > "$RELEASE/images.env" <<ENV
APP_IMAGE=$IMAGE:$SHA
NGINX_IMAGE=$IMAGE-nginx:$SHA
APP_ENV_FILE=$BASE/.env
APP_ENV=production
APP_DEBUG=false
APP_BIND_IP=127.0.0.1
ENV

dc() {
  local dir="$1"; shift
  docker compose --project-name tuntas-laporan \
    --env-file "$BASE/.env" --env-file "$dir/images.env" \
    -f "$dir/compose.yaml" "$@"
}

# Verify images and configuration before stopping the currently running app.
dc "$RELEASE" config --quiet
if [[ ! -f "$PREVIOUS/images.env" && -n "$(dc "$RELEASE" ps -a -q app)" ]]; then
  echo "Existing app without a tracked current release. Recover it manually before redeploying." >&2
  exit 1
fi
dc "$RELEASE" pull app nginx
dc "$RELEASE" up -d --no-build --no-recreate --wait --wait-timeout 120 db

# Check app secrets and PostgreSQL readiness using the new image without publishing ports.
dc "$RELEASE" run --rm -T --no-deps app php -r 'foreach (["APP_KEY","AUTHOR_HASH_SALT","DB_PASSWORD"] as $v) { if (!getenv($v)) { fwrite(STDERR,"Missing $v\n"); exit(1); } } $k=getenv("APP_KEY"); if (!str_starts_with($k,"base64:") || strlen(base64_decode(substr($k,7),true) ?: "") !== 32) { fwrite(STDERR,"Invalid APP_KEY\n"); exit(1); }'

# A running worker may need up to its configured grace period to drain.
# Keep the old HTTP service available until the worker stops.
if [[ -n "$PREVIOUS" && -f "$PREVIOUS/images.env" ]]; then
  dc "$PREVIOUS" stop worker
  dc "$PREVIOUS" stop nginx app
fi

STAMP="$(date -u +%Y%m%dT%H%M%SZ)"
BACKUP="$BASE/backups/${STAMP}-${SHA:0:12}.dump"
# App/queue are stopped during the dump; no database restore is automated.
if ! dc "$RELEASE" exec -T db sh -c 'exec pg_dump -Fc -U "$POSTGRES_USER" "$POSTGRES_DB"' > "$BACKUP.tmp"; then
  rm -f "$BACKUP.tmp"
  echo "Database backup failed. No migration was run." >&2
  if [[ -n "$PREVIOUS" && -f "$PREVIOUS/images.env" ]]; then
    dc "$PREVIOUS" up -d --no-deps --no-build --force-recreate --wait --wait-timeout 120 app
    dc "$PREVIOUS" up -d --no-deps --no-build --force-recreate --wait --wait-timeout 120 nginx worker
  fi
  exit 1
fi
mv "$BACKUP.tmp" "$BACKUP"
echo "Database backup saved: $BACKUP"

# From here, schema changes are possible. Avoid silently reverting images against
# an incompatible schema; preserve the previous release and backup for recovery.
on_failure() {
  local code=$?
  trap - ERR
  echo "Deployment failed. Previous release pointer was not changed." >&2
  echo "Database backup: $BACKUP" >&2
  echo "Check logs and migration compatibility before restoring or rolling back." >&2
  dc "$RELEASE" ps -a || true
  echo "Inspect service logs directly on the VPS (may contain sensitive application data)." >&2
  # Stop a partly started stack while preserving the database and the volume.
  dc "$RELEASE" stop worker nginx app || true
  exit "$code"
}
trap on_failure ERR

# Execute migration in a disposable container; do not restart PostgreSQL.
dc "$RELEASE" run --rm -T --no-deps migrate
dc "$RELEASE" up -d --no-build --no-deps --force-recreate --wait --wait-timeout 120 app
dc "$RELEASE" up -d --no-build --no-deps --force-recreate --wait --wait-timeout 120 nginx
dc "$RELEASE" exec -T nginx wget -q -O /dev/null http://127.0.0.1/login
dc "$RELEASE" exec -T app php artisan migrate:status
# Start the worker only after the new HTTP stack passes health checks.
dc "$RELEASE" up -d --no-build --no-deps --force-recreate --wait --wait-timeout 120 worker
sleep 2
dc "$RELEASE" exec -T worker php -r 'exit(extension_loaded("pcntl") && extension_loaded("posix") ? 0 : 1);'

ln -s "$RELEASE" "$BASE/.current-${SHA}-$$"
mv -Tf "$BASE/.current-${SHA}-$$" "$BASE/current"
trap - ERR
echo "Deployed $SHA successfully."
