#!/usr/bin/env bash
# Tests scripts/ci/rollback_decision.sh against stand-in deploy logs. No ssh, no server.
#
# Usage: bash scripts/tests/rollback_decision_test.sh
set -uo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
DECIDE="$ROOT/scripts/ci/rollback_decision.sh"
source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"

# decide LOG_CONTENT [EXIT_CODE]: runs the gate on a log; sets RC and OUT (GITHUB_OUTPUT contents).
decide() {
    printf '%s\n' "$1" > "$WORK/log"
    : > "$WORK/out"
    GITHUB_OUTPUT="$WORK/out" bash "$DECIDE" "$WORK/log" ${2+"$2"} > "$WORK/stdout" 2>&1
    RC=$?
    OUT="$(cat "$WORK/out")"
}
status() { echo "DEPLOY STATUS: result=$1 exit=$2 active=$3 failed_stage=$4 stages=a b state=/tmp/omnigeek-deploy.state"; }

decide "$(printf 'pulling\n%s' "$(status failed 1 none preflight)")"
check "preflight failure skips" "$OUT" "rollback=false"
check "exit 0" "$RC" 0

decide "$(status failed 1 new health)"
check "failed after activation rolls back" "$OUT" "rollback=true"

decide "$(status failed 1 unknown switch)"
check "unknown activation rolls back" "$OUT" "rollback=true"

decide "some output
ssh: connection closed"
check "missing status rolls back" "$OUT" "rollback=true"

: > "$WORK/out"; GITHUB_OUTPUT="$WORK/out" bash "$DECIDE" "$WORK/nope" > /dev/null 2>&1
check "missing log rolls back" "$(cat "$WORK/out")" "rollback=true"

decide "$(status ok 0 new none)"
check "success skips" "$OUT" "rollback=false"

decide "$(status failed 1 new health)
app-1  | $(status ok 0 new none)"
check "app log cannot spoof status" "$OUT" "rollback=true"

decide "pulling
$(status ok 0 new none) trailing"
check "status line at column 0 still read" "$OUT" "rollback=false"

decide "DEPLOY STATUS: result=failed exit=3 active=none failed_stage=lock stages= state=none"
check "lock timeout skips" "$OUT" "rollback=false"

decide "$(printf '%s\n%s' "$(status failed 1 none preflight)" "$(status failed 1 new health)")"
check "last status line wins" "$OUT" "rollback=true"

decide "$(status running 1 none none)"
check "non-failed non-ok result rolls back" "$OUT" "rollback=true"

# --- deploy exit code (second argument) ---
decide "some output
ssh: connection closed" 3
check "exit code 3 skips even without status line" "$OUT" "rollback=false"
check "exit code 3 exits 0" "$RC" 0

decide "$(status failed 3 new health)" 3
check "exit code 3 contradicted by active=new rolls back" "$OUT" "rollback=true"

decide "$(status failed 3 unknown build)" 3
check "exit code 3 contradicted by active=unknown rolls back" "$OUT" "rollback=true"

# A contradicting status line decides: here it says the deploy finished healthy.
decide "$(status ok 0 new none)" 3
check "exit code 3 contradicted by result=ok skips" "$OUT" "rollback=false"

decide "$(status failed 3 none backup)" 3
check "exit code 3 with active=none skips" "$OUT" "rollback=false"

decide "$(status failed 1 new health)" 1
check "exit code 1 falls back to status line" "$OUT" "rollback=true"

decide "some output
ssh: connection closed" 4
check "exit code 4 rolls back without status line" "$OUT" "rollback=true"

decide "$(status ok 0 new none)" 4
check "exit code 4 rolls back even if a status line says ok" "$OUT" "rollback=true"

decide "$(status failed 3 none preflight)" 255
check "exit code 255 (ssh) falls back to status line" "$OUT" "rollback=false"

decide "some output" ""
check "empty exit code falls back, no status rolls back" "$OUT" "rollback=true"

finish rollback_decision_test
