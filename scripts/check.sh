#!/usr/bin/env bash
# Runs the same checks as the "Lint, audit, test" job in .github/workflows/ci.yml,
# in containers, against the working tree. Keep the two in step.
# Needs the dev app image: docker compose build app
#
# Usage: scripts/check.sh         run every check
#        scripts/check.sh --fix   let Pint fix code style first
set -uo pipefail
cd "$(dirname "$0")/../src" || exit 1

run=(docker run --rm -u "$(id -u):$(id -g)" -e HOME=/tmp -v "$PWD:/app" -w /app)
php=("${run[@]}" --entrypoint php "${PHP_IMAGE:-omnigeeknet-app}")
composer=("${run[@]}" composer:2)
# Root, like the npm commands in README.md, which leave node_modules owned by root.
node=("${run[@]}" -u 0:0 node:24-alpine)

logs=$(mktemp -d)
trap 'rm -rf "$logs"' EXIT
failed=0
names=()
pids=()

start() { # name, command...
    local name=$1
    shift
    "$@" >"$logs/$name" 2>&1 &
    names+=("$name")
    pids+=("$!")
}

finish() { # wait for everything started; print the output of failures
    local i
    for i in "${!pids[@]}"; do
        if wait "${pids[$i]}"; then
            echo "ok    ${names[$i]}"
        else
            echo "FAIL  ${names[$i]}"
            cat "$logs/${names[$i]}"
            failed=1
        fi
    done
    names=()
    pids=()
}

# The PHP image has the extensions; the composer image does not.
start composer-install "${composer[@]}" install --no-interaction --prefer-dist --no-progress --no-scripts --ignore-platform-reqs
start assets "${node[@]}" sh -c 'npm ci --no-audit --no-fund && npm run build'
finish
[ "$failed" = 0 ] || exit 1

if [ "${1:-}" = --fix ]; then
    "${php[@]}" vendor/bin/pint || exit 1
fi

start audit "${composer[@]}" audit
start pint "${php[@]}" vendor/bin/pint --test
start js-tests "${node[@]}" npm test
start php-tests "${php[@]}" artisan test
finish

[ "$failed" = 0 ] && echo "All checks passed."
exit "$failed"
