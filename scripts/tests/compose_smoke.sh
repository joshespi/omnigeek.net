#!/usr/bin/env bash
# Compose smoke test: builds and starts disposable db, app and nginx services from
# docker-compose.yml with a generated dummy .env (never the real one), then checks that the .env is
# injected into the app container and that nginx serves Laravel's /up with 200. Everything runs
# under its own project name and is removed afterwards (containers, volumes, network).
#
# Usage: bash scripts/tests/compose_smoke.sh     (needs docker with the compose plugin)
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
WORK="$(mktemp -d)"
PROJECT="omnigeek-smoke-$$"
PORT="${SMOKE_PORT:-18084}"
# Paths handed to docker must be absolute and, under Git Bash, in Windows form.
native_path() { if command -v cygpath >/dev/null; then cygpath -m "$1"; else echo "$1"; fi; }
root_path="$(native_path "$ROOT")"
work_path="$(native_path "$WORK")"
dc() { docker compose -p "$PROJECT" -f "$work_path/compose.yml" "$@"; }
cleanup() {
    dc down -v --remove-orphans --rmi local >/dev/null 2>&1 || true
    rm -rf -- "$WORK"
}
trap cleanup EXIT

# Dummy settings only. A random APP_KEY, throwaway db credentials, and a marker to look for.
MARKER="smoke-$RANDOM$RANDOM"
cat > "$WORK/.env" <<ENV
APP_NAME=$MARKER
APP_ENV=production
APP_DEBUG=false
APP_KEY=base64:$(head -c 32 /dev/urandom | base64)
APP_URL=http://localhost:$PORT
DB_CONNECTION=mysql
DB_HOST=db
DB_PORT=3306
DB_DATABASE=smoke
DB_USERNAME=smoke
DB_PASSWORD=smoke-password
DB_ROOT_PASSWORD=smoke-root
SESSION_DRIVER=file
CACHE_STORE=file
QUEUE_CONNECTION=sync
LOG_CHANNEL=stderr
ENV

# Same compose file, pointed at the dummy .env, an absolute build context, a throwaway db volume
# and a spare host port. Paths are absolute so the copy works from the temp dir.
sed -e "s|env_file: \.env|env_file: $work_path/.env|" \
    -e "s|context: \.|context: $root_path|" \
    -e "s|- \./db_data:/var/lib/mysql|- db_data:/var/lib/mysql|" \
    -e "s|\"8084:80\"|\"$PORT:80\"|" \
    -e "s|^volumes:|volumes:\n  db_data:|" \
    -e "s|\${DB_DATABASE}|smoke|; s|\${DB_USERNAME}|smoke|; s|\${DB_PASSWORD}|smoke-password|; s|\${DB_ROOT_PASSWORD}|smoke-root|" \
    "$ROOT/docker-compose.yml" > "$WORK/compose.yml"
if grep -qE 'env_file: \.env|\./db_data|"8084:' "$WORK/compose.yml"; then
    echo "FAIL: compose rewrite missed a path; refusing to run against real files" >&2
    exit 1
fi

echo "==> building and starting db, app, nginx ($PROJECT)"
dc up -d --build --wait db app nginx

fails=0
check() { if [[ "$2" == "$3" ]]; then echo "ok   $1"; else echo "FAIL $1: expected '$3', got '$2'"; fails=$((fails + 1)); fi; }

check "env injected (APP_NAME)" "$(dc exec -T app printenv APP_NAME)" "$MARKER"
check "env injected (DB_HOST)" "$(dc exec -T app printenv DB_HOST)" "db"
check "db got credentials" "$(dc exec -T db printenv MARIADB_DATABASE)" "smoke"

code=000
for _ in $(seq 1 20); do
    code="$(curl -s -o /dev/null -w '%{http_code}' --max-time 10 "http://localhost:$PORT/up" || true)"
    [[ "$code" == 200 ]] && break
    sleep 3
done
check "nginx /up" "$code" 200

if (( fails )); then
    dc logs --tail 50 app nginx >&2 || true
    exit 1
fi
echo "compose_smoke: passed"
