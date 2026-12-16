#!/usr/bin/env bash
set -Eeuo pipefail
# Only execute on a disposable runner. Never use this script on the VPS.
if [[ "${GITHUB_ACTIONS:-}" != true ]]; then
  echo "This smoke test is reserved for GitHub Actions." >&2
  exit 1
fi
if [[ -e .env ]]; then
  echo "Refusing to overwrite an existing .env." >&2
  exit 1
fi

umask 077
cat > .env <<ENV
APP_NAME="Tuntas Laporan"
APP_ENV=production
APP_DEBUG=false
APP_KEY=base64:$(openssl rand -base64 32)
APP_URL=http://localhost:8000
DB_DATABASE=tuntas_laporan
DB_USERNAME=tuntas
DB_PASSWORD=$(openssl rand -hex 24)
AUTHOR_HASH_SALT=$(openssl rand -hex 32)
APP_IMAGE=tuntas-laporan:local
NGINX_IMAGE=tuntas-nginx:local
ENV

dc() { docker compose -p tuntas-ci "$@"; }
cleanup() {
  rc=$?
  trap - EXIT
  if (( rc != 0 )); then
    dc ps -a || true
    dc logs --tail=150 || true
  fi
  dc down --volumes --remove-orphans || true
  rm -f .env
  exit "$rc"
}
trap cleanup EXIT

dc config --quiet
dc build app nginx
dc up -d --no-build
curl --fail --silent --show-error --retry 30 --retry-connrefused --retry-delay 2 http://127.0.0.1:8000/up
curl --fail --silent --show-error http://127.0.0.1:8000/login > /dev/null
dc exec -T app php artisan migrate:status
dc exec -T worker php -r 'exit(extension_loaded("pcntl") && extension_loaded("posix") ? 0 : 1);'
dc exec -T nginx nginx -t
