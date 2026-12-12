#!/usr/bin/env bash
# Run on the server. Pulls the repo, dumps the database BEFORE migrating, rebuilds the images
# (code and built assets are baked in; .env is injected by compose's env_file), recreates the
# containers, migrates, warms the Laravel caches, then checks /up through nginx.
#
# Usage: bash scripts/deploy.sh [--no-pull] [--no-backup]
#
# To deploy an exact tag or commit instead of the tip of main (what the CI deploy job does, via
# /usr/local/bin/deploy-app on the server):
#
#   DEPLOY_REF=v1.2.0 bash scripts/deploy.sh
#
# That leaves the checkout on a detached HEAD, which is expected.
#
# Everything is inside main() so bash parses the whole file up front: the checkout below can
# rewrite this very script mid-run.
set -euo pipefail

# Two deploys at once would race on git, compose and migrations. Wait up to 10 minutes.
exec 9>/tmp/omnigeek-deploy.lock
if ! flock -w 600 9; then
    echo "ERROR: another deploy is still running" >&2
    exit 1
fi

main() {
    cd "$(dirname "${BASH_SOURCE[0]}")/.."

    local pull=1 backup=1 arg
    for arg in "$@"; do
        case "$arg" in
            --no-pull) pull=0 ;;
            --no-backup) backup=0 ;;
            *) echo "Usage: $0 [--no-pull] [--no-backup]" >&2; exit 2 ;;
        esac
    done

    if [[ ! -f .env ]]; then
        echo "No .env found in $(pwd)." >&2
        exit 1
    fi

    local old new ref="${DEPLOY_REF:-}"
    old="$(git rev-parse HEAD)"
    if [[ "$pull" == 1 ]]; then
        # Refuse to deploy over hand-edits to tracked files. Untracked files (.env, db_data,
        # backups) are fine.
        if [[ -n "$(git status --porcelain --untracked-files=no)" ]]; then
            echo "ERROR: tracked files were edited on this server; commit or discard them first:" >&2
            git status --short --untracked-files=no >&2
            exit 1
        fi
        if [[ -n "$ref" ]]; then
            git fetch --quiet --force --tags origin
            git checkout --quiet --detach "$ref"
        else
            git fetch --quiet origin main
            git merge --ff-only --quiet origin/main
        fi
    fi
    new="$(git rev-parse HEAD)"
    echo "==> ${old:0:7} -> ${new:0:7}"

    # Safety net before any migration runs. Skipped on a first deploy when the db isn't up yet.
    if [[ "$backup" == 1 ]]; then
        local running
        if ! running="$(docker compose ps --status running --services)"; then
            echo "ERROR: could not check database status; aborting before deployment" >&2
            exit 1
        fi

        if grep -qx db <<< "$running"; then
            echo "==> pre-deploy database dump"
            mkdir -p backups
            local out temporary
            out="backups/pre-deploy-$(date -u +%Y%m%dT%H%M%SZ)-${old:0:7}.sql.gz"
            temporary="$(mktemp "${out}.tmp.XXXXXX")"
            if ! docker compose exec -T db sh -c 'mariadb-dump -uroot -p"$MARIADB_ROOT_PASSWORD" --single-transaction --routines "$MARIADB_DATABASE"' | gzip > "$temporary"; then
                rm -f -- "$temporary"
                echo "ERROR: database dump failed; aborting before deployment" >&2
                exit 1
            fi

            mv -- "$temporary" "$out"
            echo "    $out"
            # keep the 10 most recent pre-deploy dumps
            ls -1t backups/pre-deploy-*.sql.gz | tail -n +11 | xargs -r rm -f --
        fi
    fi

    echo "==> docker compose up -d --build"
    BUILDX_NO_DEFAULT_ATTESTATIONS=1 docker compose up -d --build --remove-orphans

    app() { docker compose exec -T app "$@"; }

    echo "==> waiting for app"
    local tries=0
    until app php -v >/dev/null 2>&1; do
        tries=$((tries + 1))
        if (( tries > 30 )); then
            echo "app did not come up; check: docker compose logs app" >&2
            exit 1
        fi
        sleep 2
    done

    echo "==> migrate"
    app php artisan migrate --force

    echo "==> optimize"
    app php artisan optimize:clear
    app php artisan optimize

    # Hit Laravel's built-in /up health route through nginx.
    health_failed() {
        echo "ERROR: health check failed: $1" >&2
        docker compose logs --tail 50 app >&2
        echo "To roll back code:  DEPLOY_REF=${old} bash scripts/deploy.sh --no-backup" >&2
        echo "If a migration broke data, restore the newest backups/pre-deploy-*.sql.gz first." >&2
        exit 1
    }
    local hostport url
    hostport="$(docker compose port nginx 80)" || health_failed "nginx port 80 is not published"
    url="http://localhost:${hostport##*:}/up"
    tries=0
    until curl -fsS -o /dev/null --max-time 15 "$url"; do
        tries=$((tries + 1))
        if (( tries > 5 )); then
            health_failed "$url"
        fi
        sleep 3
    done

    docker image prune -f >/dev/null
    echo "Deployed ${new:0:7}; /up OK."
}

main "$@"
exit
