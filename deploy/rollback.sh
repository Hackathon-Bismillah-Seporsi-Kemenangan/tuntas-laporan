#!/usr/bin/env bash
# Manual image rollback only after confirming the target schema is compatible.
set -Eeuo pipefail
umask 077
BASE=/opt/tuntas-laporan
TARGET="$(realpath "${1:?Path to previous release is required}")"
[[ "${2:-}" == "--schema-compatible" ]] || {
  echo "Verify migration compatibility, then pass --schema-compatible. No DB restore is performed." >&2; exit 1;
}
[[ "$TARGET" == "$BASE"/releases/* && -f "$TARGET/compose.yaml" && -f "$TARGET/images.env" ]] || {
  echo "Invalid target release" >&2; exit 1;
}
exec 9>"$BASE/.deploy.lock"
flock -x 9
dc() {
  docker compose --project-name tuntas-laporan --env-file "$BASE/.env" \
    --env-file "$TARGET/images.env" -f "$TARGET/compose.yaml" "$@"
}
dc pull app nginx
dc stop worker nginx app
dc up -d --no-build --no-deps --force-recreate --wait --wait-timeout 120 app
dc up -d --no-build --no-deps --force-recreate --wait --wait-timeout 120 nginx
dc exec -T nginx wget -q -O /dev/null http://127.0.0.1/login
dc up -d --no-build --no-deps --force-recreate --wait --wait-timeout 120 worker
ln -s "$TARGET" "$BASE/.rollback-$$"
mv -Tf "$BASE/.rollback-$$" "$BASE/current"
echo "Image rollback complete. Database schema was not changed."
