#!/usr/bin/env bash
# Runs on the VPS inside the app directory the self-hosted runner synced.
# Builds the images there (no registry), backs up PostgreSQL, migrates, restarts.
set -Eeuo pipefail
umask 077
cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.."
[[ -f .env && -f compose.yaml && -f compose.override.yaml ]] || {
  echo "Missing .env or compose files in $PWD" >&2; exit 1;
}
mkdir -p backups
exec 9>.deploy.lock
flock -x 9

dc() { docker compose "$@"; }

# Build and verify before touching the running stack.
dc config --quiet
dc build app nginx
dc up -d --no-build --no-recreate --wait --wait-timeout 120 db

# Speech to text for the complaint form. The model is fetched explicitly (and kept in the stt-models volume);
# a Hugging Face outage only disables voice input, so it warns instead of failing the deploy.
dc up -d --no-deps stt
stt_model=$(grep -E '^STT_MODEL=' .env | tail -n1 | cut -d= -f2- || true)
curl -fsS --retry 20 --retry-all-errors --retry-delay 5 --max-time 1200 \
  -X POST "http://$(dc port stt 8000)/v1/models/${stt_model:-Systran/faster-whisper-small}" \
  || echo "WARNING: speech-to-text model download failed; voice input will answer 503 until it succeeds." >&2
dc run --rm -T --no-deps app php -r 'foreach (["APP_KEY","AUTHOR_HASH_SALT","DB_PASSWORD"] as $v) { if (!getenv($v)) { fwrite(STDERR,"Missing $v\n"); exit(1); } } $k=getenv("APP_KEY"); if (!str_starts_with($k,"base64:") || strlen(base64_decode(substr($k,7),true) ?: "") !== 32) { fwrite(STDERR,"Invalid APP_KEY\n"); exit(1); }'

# A running worker may need up to its grace period to finish its job.
dc stop worker

BACKUP="backups/$(date -u +%Y%m%dT%H%M%SZ)-${GITHUB_SHA:-manual}.dump"
if ! dc exec -T db sh -c 'exec pg_dump -Fc -U "$POSTGRES_USER" "$POSTGRES_DB"' > "$BACKUP.tmp"; then
  rm -f "$BACKUP.tmp"
  echo "Database backup failed. No migration was run." >&2
  dc up -d --no-build --no-deps worker || true
  exit 1
fi
mv "$BACKUP.tmp" "$BACKUP"
echo "Database backup saved: $PWD/$BACKUP"

on_failure() {
  local code=$?
  trap - ERR
  echo "Deployment failed. Database backup: $PWD/$BACKUP" >&2
  echo "Check migration compatibility before restoring. Logs: docker compose logs app nginx worker" >&2
  dc ps -a || true
  exit "$code"
}
trap on_failure ERR

dc run --rm -T --no-deps migrate
dc up -d --no-build --no-deps --force-recreate --wait --wait-timeout 120 app
dc up -d --no-build --no-deps --force-recreate --wait --wait-timeout 120 nginx
dc exec -T nginx wget -q -O /dev/null http://127.0.0.1/login
dc exec -T app php artisan migrate:status
dc up -d --no-build --no-deps --force-recreate --wait --wait-timeout 120 worker
dc exec -T worker php -r 'exit(extension_loaded("pcntl") && extension_loaded("posix") ? 0 : 1);'
docker image prune -f >/dev/null
trap - ERR
echo "Deployed ${GITHUB_SHA:-working tree} successfully."
