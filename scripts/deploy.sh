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

# Deploy progress for whoever decides on rollback. Rewritten after every stage as key=value lines:
#   stages=   completed stages, in order (each is one run_stage call in main)
#   current=  stage in progress, or the one that failed
#   active=   none (old containers untouched) | unknown (compose up started, not confirmed)
#             | new (compose up succeeded; the new release is serving)
#   result=   running | ok | failed;  exit= final exit status (the script's own exit code)
# Exit code contract for CI: 0 = deployed; 3 = failed before activation (active=none, old release
# still live, includes usage errors); 4 = failed after activation started (active=unknown|new).
# on_exit maps every failure to 3 or 4, so any other code came from ssh or the wrapper, not here.
readonly EXIT_PRE_ACTIVATION=3 EXIT_POST_ACTIVATION=4
STATE_FILE="${DEPLOY_STATE_FILE:-/tmp/omnigeek-deploy.state}"
LOCK_FILE="${DEPLOY_LOCK_FILE:-/tmp/omnigeek-deploy.lock}"
STATE_STAGES="" STATE_CURRENT="" STATE_ACTIVE=none OLD_SHA="" NEW_SHA="" STATE_RESULT=running STATE_EXIT=""
STATE_STARTED="$(date -u +%Y-%m-%dT%H:%M:%SZ)"
write_state() {
    {
        echo "started=$STATE_STARTED"
        echo "updated=$(date -u +%Y-%m-%dT%H:%M:%SZ)"
        echo "ref=${DEPLOY_REF:-}"
        echo "old=$OLD_SHA"
        echo "new=$NEW_SHA"
        echo "stages=${STATE_STAGES# }"
        echo "current=$STATE_CURRENT"
        echo "active=$STATE_ACTIVE"
        echo "result=$STATE_RESULT"
        echo "exit=$STATE_EXIT"
    } > "$STATE_FILE.tmp" && mv -f -- "$STATE_FILE.tmp" "$STATE_FILE" || echo "WARNING: could not write $STATE_FILE" >&2
}
# Runs one stage: mark it current, run it, mark it done. If the command fails (or exits), the
# done step is never reached, so current= keeps naming the failed stage.
run_stage() {
    local name="$1"
    shift
    STATE_CURRENT="$name"; write_state
    "$@"
    STATE_STAGES="$STATE_STAGES $STATE_CURRENT"; STATE_CURRENT=""; write_state
}
on_exit() {
    local status=$?
    if (( status != 0 )); then
        if [[ "$STATE_ACTIVE" == none ]]; then status=$EXIT_PRE_ACTIVATION; else status=$EXIT_POST_ACTIVATION; fi
    fi
    STATE_EXIT=$status
    if (( status == 0 )); then STATE_RESULT=ok; else STATE_RESULT=failed; fi
    local state_ref="$STATE_FILE"
    if (( STATE_OWNED )); then write_state; else state_ref=none; fi
    echo "DEPLOY STATUS: result=$STATE_RESULT exit=$status active=$STATE_ACTIVE failed_stage=${STATE_CURRENT:-none} stages=${STATE_STAGES# } state=$state_ref" >&2
    exit "$status"
}

# Two deploys at once would race on git, compose and migrations. Wait up to 10 minutes.
# The state file belongs to whichever deploy holds the lock, so a deploy that is still waiting
# (or gives up waiting) must not write it: on_exit skips write_state until STATE_OWNED=1.
# A lock timeout exits through on_exit with active=none, so CI reads it as exit 3 and does not
# roll back the deploy that holds the lock.
STATE_OWNED=0
trap on_exit EXIT
STATE_CURRENT=lock
exec 9>"$LOCK_FILE"
if ! flock -w 600 9; then
    echo "ERROR: another deploy is still running; $STATE_FILE left untouched" >&2
    exit 1
fi
STATE_OWNED=1
STATE_CURRENT="" STATE_STAGES=" lock"; write_state

PULL=1 BACKUP=1

stage_preflight() {
    local arg
    for arg in "$@"; do
        case "$arg" in
            --no-pull) PULL=0 ;;
            --no-backup) BACKUP=0 ;;
            *) echo "Usage: $0 [--no-pull] [--no-backup]" >&2; exit 2 ;;
        esac
    done

    if [[ ! -f .env ]]; then
        echo "No .env found in $(pwd)." >&2
        exit 1
    fi

    OLD_SHA="$(git rev-parse HEAD)"
}

stage_fetch() {
    if [[ "$PULL" == 1 ]]; then
        # Refuse to deploy over hand-edits to tracked files. Untracked files (.env, db_data,
        # backups) are fine.
        if [[ -n "$(git status --porcelain --untracked-files=no)" ]]; then
            echo "ERROR: tracked files were edited on this server; commit or discard them first:" >&2
            git status --short --untracked-files=no >&2
            exit 1
        fi
        if [[ -n "${DEPLOY_REF:-}" ]]; then
            git fetch --quiet --force --tags origin
            git checkout --quiet --detach "$DEPLOY_REF"
        else
            git fetch --quiet origin main
            git merge --ff-only --quiet origin/main
        fi
    fi
    NEW_SHA="$(git rev-parse HEAD)"
}

# Safety net before any migration runs. Skipped on a first deploy when the db isn't up yet.
stage_backup() {
    [[ "$BACKUP" == 1 ]] || return 0
    local running
    if ! running="$(docker compose ps --status running --services)"; then
        echo "ERROR: could not check database status; aborting before deployment" >&2
        exit 1
    fi

    if grep -qx db <<< "$running"; then
        echo "==> pre-deploy database dump"
        mkdir -p backups
        local out temporary
        out="backups/pre-deploy-$(date -u +%Y%m%dT%H%M%SZ)-${OLD_SHA:0:7}.sql.gz"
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
}

stage_build() {
    echo "==> docker compose up -d --build"
    STATE_ACTIVE=unknown
    BUILDX_NO_DEFAULT_ATTESTATIONS=1 docker compose up -d --build --remove-orphans
    STATE_ACTIVE=new
}

app() { docker compose exec -T app "$@"; }

stage_app_ready() {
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
}

stage_migrate() {
    echo "==> migrate"
    app php artisan migrate --force
}

stage_optimize() {
    echo "==> optimize"
    app php artisan optimize:clear
    app php artisan optimize
}

health_failed() {
    echo "ERROR: health check failed: $1" >&2
    docker compose logs --tail 50 app >&2
    echo "To roll back code:  DEPLOY_REF=${OLD_SHA} bash scripts/deploy.sh --no-backup" >&2
    echo "If a migration broke data, restore the newest backups/pre-deploy-*.sql.gz first." >&2
    exit 1
}

# Hit Laravel's built-in /up health route through nginx.
stage_health() {
    local hostport url tries=0
    hostport="$(docker compose port nginx 80)" || health_failed "nginx port 80 is not published"
    url="http://localhost:${hostport##*:}/up"
    until curl -fsS -o /dev/null --max-time 15 "$url"; do
        tries=$((tries + 1))
        if (( tries > 5 )); then
            health_failed "$url"
        fi
        sleep 3
    done
}

# The release is live and healthy by now, so a prune failure only warns: failing here would
# make CI roll back a good release.
stage_prune() {
    if ! docker image prune -f >/dev/null; then
        echo "WARNING: docker image prune failed; old images left behind" >&2
    fi
}

main() {
    cd "$(dirname "${BASH_SOURCE[0]}")/.."
    run_stage preflight stage_preflight "$@"
    run_stage fetch stage_fetch
    echo "==> ${OLD_SHA:0:7} -> ${NEW_SHA:0:7}"
    run_stage backup stage_backup
    run_stage build stage_build
    run_stage app_ready stage_app_ready
    run_stage migrate stage_migrate
    run_stage optimize stage_optimize
    run_stage health stage_health
    run_stage prune stage_prune
    echo "Deployed ${NEW_SHA:0:7}; /up OK."
}

main "$@"
exit
