#!/usr/bin/env bash
# Simulated runs of scripts/deploy.sh. docker, flock, curl and sleep are PATH stubs that log every
# call; each case runs a copy of deploy.sh inside a throwaway git repo in a temp dir, then checks
# the exit code, the state file ($DEPLOY_STATE_FILE) and the order of the stubbed commands.
# Nothing real is deployed and no network is used.
#
# Usage: bash scripts/tests/deploy_test.sh
set -uo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
DEPLOY="$ROOT/scripts/deploy.sh"
source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"

# --- stubs ---------------------------------------------------------------------------------------
make_stubs() {
    local bin="$1"
    mkdir -p "$bin"
    cat > "$bin/docker" <<'EOF'
#!/usr/bin/env bash
echo "docker $*" >> "$STUB_LOG"
case "$*" in
    "compose ps --status running --services")
        [[ -n "${STUB_PS_FAIL:-}" ]] && exit 1
        printf '%b\n' "${STUB_RUNNING-db\napp\nnginx}" ;;
    "compose exec -T db "*)
        echo "-- partial dump"
        [[ -n "${STUB_DUMP_FAIL:-}" ]] && exit 1
        echo "-- dump complete" ;;
    "compose port nginx 80") echo "0.0.0.0:8084" ;;
    "compose exec -T app php artisan migrate"*) exit "${STUB_MIGRATE_EXIT:-0}" ;;
    "compose up "*) exit "${STUB_UP_FAIL:-0}" ;;
    "image prune "*) [[ -n "${STUB_PRUNE_FAIL:-}" ]] && exit 1 ;;
esac
exit 0
EOF
    cat > "$bin/flock" <<'EOF'
#!/usr/bin/env bash
echo "flock $*" >> "$STUB_LOG"
[[ -n "${STUB_FLOCK_FAIL:-}" ]] && exit 1
exit 0
EOF
    # Fails the first $STUB_CURL_FAILS calls (default 0), then succeeds.
    cat > "$bin/curl" <<'EOF'
#!/usr/bin/env bash
echo "curl $*" >> "$STUB_LOG"
n=$(( $(cat "$STUB_LOG.curl" 2>/dev/null || echo 0) + 1 ))
echo "$n" > "$STUB_LOG.curl"
(( n <= ${STUB_CURL_FAILS:-0} )) && exit 22
exit 0
EOF
    cat > "$bin/sleep" <<'EOF'
#!/usr/bin/env bash
echo "sleep $*" >> "$STUB_LOG"
EOF
    chmod +x "$bin"/*
}

# --- case runner ---------------------------------------------------------------------------------
# setup_case NAME: fresh temp dir with stubs and a throwaway repo holding a copy of deploy.sh.
setup_case() {
    CASE="$1"
    CDIR="$WORK/$CASE"
    REPO="$CDIR/repo"
    mkdir -p "$REPO/scripts"
    make_stubs "$CDIR/bin"
    cp "$DEPLOY" "$REPO/scripts/deploy.sh"
    echo "APP_KEY=dummy" > "$REPO/.env"
    printf '.env\nbackups/\n' > "$REPO/.gitignore"
    git -C "$REPO" init -q
    git -C "$REPO" config core.autocrlf false
    git -C "$REPO" add -A
    git -C "$REPO" -c user.name=t -c user.email=t@t commit -qm init
    LOG="$CDIR/calls.log"
    STATE="$CDIR/deploy.state"
    : > "$LOG"
    DEPLOY_ARGS=(--no-pull)
}

# setup_origin: gives the case repo a local bare repo as origin (branch main, one commit pushed).
# origin_commit FILE TEXT: pushes a new commit to origin/main from a separate clone, appending TEXT
# to FILE (a deploy.sh edit exercises the script being rewritten mid-run). Prints the new SHA.
setup_origin() {
    ORIGIN="$CDIR/origin.git"
    git init -q --bare "$ORIGIN"
    git -C "$REPO" branch -M main
    git -C "$REPO" remote add origin "$ORIGIN"
    git -C "$REPO" push -q origin main
}
origin_commit() {
    local clone="$CDIR/clone"
    [[ -d "$clone" ]] || { git clone -q "$ORIGIN" "$clone"; git -C "$clone" config core.autocrlf false; }
    git -C "$clone" pull -q --ff-only origin main
    printf '%s\n' "$2" >> "$clone/$1"
    git -C "$clone" add -A
    git -C "$clone" -c user.name=t -c user.email=t@t commit -qm "change $1"
    git -C "$clone" push -q origin HEAD:main
    git -C "$clone" rev-parse HEAD
}

# run_deploy [env assignments...]: runs deploy.sh with stubs first on PATH. DEPLOY_ARGS defaults to
# --no-pull (setup_case resets it); the pull cases set DEPLOY_ARGS=() to exercise stage_fetch.
# The caller's assignments come last, so a case can override the defaults (e.g. DEPLOY_LOCK_FILE).
DEPLOY_ARGS=(--no-pull)
run_deploy() {
    env PATH="$CDIR/bin:$PATH" STUB_LOG="$LOG" DEPLOY_STATE_FILE="$STATE" DEPLOY_LOCK_FILE="$CDIR/deploy.lock" "$@" \
        bash "$REPO/scripts/deploy.sh" ${DEPLOY_ARGS[@]+"${DEPLOY_ARGS[@]}"} > "$CDIR/out.log" 2>&1
    RC=$?
}

state() { sed -n "s/^$1=//p" "$STATE"; }
fail() { echo "  FAIL [$CASE]: $*"; FAILS=$((FAILS + 1)); }
ok() { PASSES=$((PASSES + 1)); }
expect_eq() { if [[ "$2" == "$3" ]]; then ok; else fail "$1: expected '$3', got '$2'"; fi; }
expect_called() { if grep -qF -- "$1" "$LOG"; then ok; else fail "expected call: $1"; fi; }
expect_not_called() { if grep -qF -- "$1" "$LOG"; then fail "unexpected call: $1"; else ok; fi; }
count_calls() { grep -cF -- "$1" "$LOG"; }
line_of() { grep -nF -- "$1" "$LOG" | head -1 | cut -d: -f1; }
expect_before() {
    local a b
    a="$(line_of "$1")" b="$(line_of "$2")"
    if [[ -n "$a" && -n "$b" ]] && (( a < b )); then ok; else fail "expected '$1' before '$2'"; fi
}
expect_status_line() {
    if grep -q "^DEPLOY STATUS: result=$1 exit=$2 " "$CDIR/out.log"; then ok; else fail "missing DEPLOY STATUS result=$1 exit=$2"; fi
}
no_backup_files() {
    if compgen -G "$REPO/backups/*" > /dev/null; then fail "backups/ not empty: $(ls "$REPO/backups")"; else ok; fi
}
done_case() {
    if (( FAILS > ${FAILS_BEFORE:-0} )); then
        echo "--- $CASE output:"; sed 's/^/    /' "$CDIR/out.log"
        echo "--- $CASE calls:"; sed 's/^/    /' "$LOG"
    else
        echo "ok   $CASE"
    fi
    FAILS_BEFORE=$FAILS
}

# --- cases ---------------------------------------------------------------------------------------

setup_case lock_contention
# The running deploy owns the state file; a deploy that loses the lock race must leave it alone.
printf 'result=running\ncurrent=migrate\n' > "$STATE"
run_deploy STUB_FLOCK_FAIL=1
expect_eq exit "$RC" 3
expect_eq result "$(state result)" running
expect_eq current "$(state current)" migrate
expect_called "flock -w 600 9"
expect_not_called "docker"
# CI must read this as "nothing went live", so it does not roll back the deploy holding the lock.
if grep -q "^DEPLOY STATUS: result=failed exit=3 active=none failed_stage=lock " "$CDIR/out.log"; then ok; else fail "missing lock-timeout DEPLOY STATUS line"; fi
# It never owned the state file, so the status line must not point at it.
if grep -q "^DEPLOY STATUS: .* state=none$" "$CDIR/out.log"; then ok; else fail "lock-timeout status line should end state=none"; fi
done_case

setup_case lock_file_unwritable
# Opening the lock file fails (its directory does not exist): nothing was touched, so exit 3 and
# no state file is written.
run_deploy DEPLOY_LOCK_FILE="$CDIR/missing-dir/deploy.lock"
expect_eq exit "$RC" 3
expect_not_called "flock"
expect_not_called "docker"
if [[ -e "$STATE" ]]; then fail "state file written without the lock"; else ok; fi
if grep -q "^DEPLOY STATUS: result=failed exit=3 active=none failed_stage=lock .* state=none$" "$CDIR/out.log"; then ok; else fail "missing lock-open-failure DEPLOY STATUS line"; fi
done_case

setup_case service_discovery_failure
run_deploy STUB_PS_FAIL=1
expect_eq exit "$RC" 3
expect_eq current "$(state current)" backup
expect_eq active "$(state active)" none
expect_eq stages "$(state stages)" "lock preflight fetch"
expect_called "docker compose ps --status running --services"
expect_not_called "docker compose exec -T db"
expect_not_called "docker compose up"
expect_status_line failed 3
done_case

setup_case partial_dump_failure
run_deploy STUB_DUMP_FAIL=1
expect_eq exit "$RC" 3
expect_eq current "$(state current)" backup
expect_eq active "$(state active)" none
expect_called "docker compose exec -T db"
expect_not_called "docker compose up"
expect_not_called "artisan migrate"
no_backup_files
expect_status_line failed 3
done_case

setup_case backup_before_migration
run_deploy
expect_eq exit "$RC" 0
expect_eq result "$(state result)" ok
expect_eq active "$(state active)" new
expect_eq stages "$(state stages)" "lock preflight fetch backup build app_ready migrate optimize health prune"
expect_eq current "$(state current)" ""
expect_before "docker compose ps --status running" "docker compose exec -T db"
expect_before "docker compose exec -T db" "docker compose up -d --build --remove-orphans"
expect_before "docker compose up -d --build" "docker compose exec -T app php artisan migrate --force"
expect_before "artisan migrate --force" "artisan optimize:clear"
expect_before "artisan optimize" "curl"
expect_before "curl" "docker image prune -f"
dumps=( "$REPO"/backups/pre-deploy-*.sql.gz )
if [[ -f "${dumps[0]}" ]] && gzip -dc "${dumps[0]}" | grep -q "dump complete"; then ok; else fail "no complete pre-deploy dump"; fi
if compgen -G "$REPO/backups/*.tmp.*" > /dev/null; then fail "temp dump left behind"; else ok; fi
expect_status_line ok 0
done_case

setup_case backup_skipped_when_db_down
run_deploy STUB_RUNNING=app
expect_eq exit "$RC" 0
expect_not_called "docker compose exec -T db"
expect_called "artisan migrate --force"
no_backup_files
done_case

setup_case health_retry_then_ok
run_deploy STUB_CURL_FAILS=3
expect_eq exit "$RC" 0
expect_eq result "$(state result)" ok
expect_eq curl_calls "$(count_calls curl)" 4
expect_eq sleep_3_calls "$(count_calls "sleep 3")" 3
expect_called "curl -fsS -o /dev/null --max-time 15 http://localhost:8084/up"
expect_called "docker image prune -f"
done_case

# The release is already live and healthy, so a prune failure must not fail the deploy.
setup_case prune_failure_only_warns
run_deploy STUB_PRUNE_FAIL=1
expect_eq exit "$RC" 0
expect_eq result "$(state result)" ok
expect_eq stages "$(state stages)" "lock preflight fetch backup build app_ready migrate optimize health prune"
expect_called "docker image prune -f"
if grep -q "WARNING: docker image prune failed" "$CDIR/out.log"; then ok; else fail "prune warning missing"; fi
expect_status_line ok 0
done_case

setup_case health_exhausted
run_deploy STUB_CURL_FAILS=99
expect_eq exit "$RC" 4
expect_eq result "$(state result)" failed
expect_eq current "$(state current)" health
expect_eq active "$(state active)" new
expect_eq stages "$(state stages)" "lock preflight fetch backup build app_ready migrate optimize"
expect_eq curl_calls "$(count_calls curl)" 6
expect_called "docker compose logs --tail 50 app"
expect_not_called "docker image prune"
if grep -q "To roll back code:  DEPLOY_REF=$(git -C "$REPO" rev-parse HEAD) bash scripts/deploy.sh --no-backup" "$CDIR/out.log"; then ok; else fail "rollback hint missing"; fi
expect_status_line failed 4
done_case

setup_case compose_up_failure
run_deploy STUB_UP_FAIL=1
expect_eq exit "$RC" 4
expect_eq current "$(state current)" build
expect_eq active "$(state active)" unknown
expect_not_called "artisan migrate"
expect_status_line failed 4
done_case

# --- exit code contract: 0 ok, 3 pre-activation, 4 post-activation (whatever the raw code) -----------

setup_case exit_usage_error
DEPLOY_ARGS=(--bogus)
run_deploy
expect_eq exit "$RC" 3
expect_eq active "$(state active)" none
expect_eq exit_state "$(state exit)" 3
expect_not_called "docker"
expect_status_line failed 3
done_case

setup_case exit_missing_env
rm -f "$REPO/.env"
run_deploy
expect_eq exit "$RC" 3
expect_eq exit_state "$(state exit)" 3
expect_status_line failed 3
done_case

# Post-activation failure: always 4, and the state file carries the final code.
setup_case exit_post_activation_failure
run_deploy STUB_CURL_FAILS=99
expect_eq exit "$RC" 4
expect_eq active "$(state active)" new
expect_eq exit_state "$(state exit)" 4
expect_status_line failed 4
done_case

# A post-activation command that fails with 3 must not look like a pre-activation failure.
setup_case exit_remap_post_activation_3
run_deploy STUB_MIGRATE_EXIT=3
expect_eq exit "$RC" 4
expect_eq active "$(state active)" new
expect_eq current "$(state current)" migrate
expect_eq exit_state "$(state exit)" 4
expect_status_line failed 4
done_case

# Same while activation is unconfirmed: compose up itself fails with 3.
setup_case exit_remap_compose_up_3
run_deploy STUB_UP_FAIL=3
expect_eq exit "$RC" 4
expect_eq active "$(state active)" unknown
expect_eq current "$(state current)" build
expect_eq exit_state "$(state exit)" 4
expect_status_line failed 4
done_case

# --- cases that really pull (no --no-pull): local bare repo as origin ------------------------------

# Default pull fast-forwards main. The new commit also appends to deploy.sh, so the script on disk
# changes mid-run; the whole run must still finish cleanly.
setup_case pull_fast_forward
setup_origin
OLD="$(git -C "$REPO" rev-parse HEAD)"
origin_commit scripts/deploy.sh "# changed upstream" > /dev/null
NEW="$(origin_commit VERSION 2)"
DEPLOY_ARGS=()
run_deploy
expect_eq exit "$RC" 0
expect_eq old "$(state old)" "$OLD"
expect_eq new "$(state new)" "$NEW"
expect_eq head "$(git -C "$REPO" rev-parse HEAD)" "$NEW"
expect_eq branch "$(git -C "$REPO" symbolic-ref --short HEAD)" main
if [[ "$OLD" != "$NEW" ]]; then ok; else fail "old and new SHAs are equal"; fi
expect_eq result "$(state result)" ok
expect_eq stages "$(state stages)" "lock preflight fetch backup build app_ready migrate optimize health prune"
expect_called "docker compose up -d --build --remove-orphans"
if grep -q "changed upstream" "$REPO/scripts/deploy.sh"; then ok; else fail "deploy.sh was not updated by the pull"; fi
expect_status_line ok 0
done_case

# Already up to date: pull is a no-op and old == new.
setup_case pull_up_to_date
setup_origin
DEPLOY_ARGS=()
run_deploy
expect_eq exit "$RC" 0
expect_eq same_sha "$(state old)" "$(state new)"
expect_eq new "$(state new)" "$(git -C "$REPO" rev-parse HEAD)"
done_case

# DEPLOY_REF as a tag checks out exactly that commit (not the tip of main), detached.
setup_case deploy_ref_tag
setup_origin
OLD="$(git -C "$REPO" rev-parse HEAD)"
TAGGED="$(origin_commit VERSION 2)"
git -C "$CDIR/clone" tag v9.9.9
git -C "$CDIR/clone" push -q origin v9.9.9
origin_commit VERSION 3 > /dev/null
DEPLOY_ARGS=()
run_deploy DEPLOY_REF=v9.9.9
expect_eq exit "$RC" 0
expect_eq head "$(git -C "$REPO" rev-parse HEAD)" "$TAGGED"
expect_eq old "$(state old)" "$OLD"
expect_eq new "$(state new)" "$TAGGED"
expect_eq ref "$(state ref)" v9.9.9
if git -C "$REPO" symbolic-ref -q HEAD > /dev/null; then fail "HEAD is not detached"; else ok; fi
expect_status_line ok 0
done_case

# DEPLOY_REF as a full SHA, including a commit older than origin/main (a rollback).
setup_case deploy_ref_sha
setup_origin
MID="$(origin_commit VERSION 2)"
origin_commit VERSION 3 > /dev/null
DEPLOY_ARGS=()
run_deploy DEPLOY_REF="$MID"
expect_eq exit "$RC" 0
expect_eq head "$(git -C "$REPO" rev-parse HEAD)" "$MID"
expect_eq new "$(state new)" "$MID"
if git -C "$REPO" symbolic-ref -q HEAD > /dev/null; then fail "HEAD is not detached"; else ok; fi
done_case

# A hand-edited tracked file stops the deploy in the fetch stage, before any docker call, and
# leaves the edit and HEAD alone.
setup_case pull_refuses_dirty_tree
setup_origin
OLD="$(git -C "$REPO" rev-parse HEAD)"
origin_commit VERSION 2 > /dev/null
echo "# hand edit" >> "$REPO/.gitignore"
DEPLOY_ARGS=()
run_deploy
expect_eq exit "$RC" 3
expect_eq current "$(state current)" fetch
expect_eq stages "$(state stages)" "lock preflight"
expect_eq active "$(state active)" none
expect_eq head "$(git -C "$REPO" rev-parse HEAD)" "$OLD"
expect_not_called "docker"
if grep -q "tracked files were edited on this server" "$CDIR/out.log"; then ok; else fail "dirty-tree error missing"; fi
if grep -q "hand edit" "$REPO/.gitignore"; then ok; else fail "hand edit was lost"; fi
expect_status_line failed 3
done_case

# An untracked file (like .env or db_data) is fine.
setup_case pull_ignores_untracked
setup_origin
origin_commit VERSION 2 > /dev/null
echo x > "$REPO/untracked.txt"
DEPLOY_ARGS=()
run_deploy
expect_eq exit "$RC" 0
done_case

echo
finish deploy_test
