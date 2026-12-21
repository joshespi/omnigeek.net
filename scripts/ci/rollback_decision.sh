#!/usr/bin/env bash
# CI rollback gate: decides whether a failed deploy should request "omnigeek rollback". Called by
# the deploy job in .github/workflows/ci.yml with the captured deploy log and deploy exit code.
# Writes rollback=true|false to $GITHUB_OUTPUT (when set) and stdout. Uses the last line of the log
# that starts with "DEPLOY STATUS: " (deploy.sh prints it on exit) and the exit code:
#   - exit code 4                                       -> rollback (failed after activation started);
#   - exit code 3, unless a status line contradicts it  -> no rollback (failed before activation);
#   - result=ok                                         -> no rollback (deploy finished healthy);
#   - result=failed active=none                         -> no rollback (failed before the new
#     release went live; a lock timeout prints this too, so the deploy holding the lock is left alone);
#   - anything else, including no status line and no exit code 3 (old wrapper, ssh died) -> rollback.
# Any code other than 3 or 4 (ssh 255, wrapper errors) did not come from deploy.sh, so the status
# line decides.
# A status line with active other than none overrides exit code 3: the exit-code contract through
# deploy-app is assumed, not checked against the server, so the status line stays as a permanent
# cross-check and a stray 3 must not leave a live release in place. This only works when the line
# reaches CI: a stray 3 with no status line still skips the rollback. Exit code 4 is not
# cross-checked: it always rolls back (fails safe).
# Only a line that starts with "DEPLOY STATUS: " counts, so app logs dumped into the same output
# (prefixed "app-1  | " by compose) cannot spoof it.
# Usage: rollback_decision.sh <deploy-log> [deploy-exit-code]
set -uo pipefail

log="${1:-}"
deploy_exit="${2:-}"
line=""
[[ -n "$log" && -r "$log" ]] && line="$(grep -a '^DEPLOY STATUS: ' "$log" | tail -n 1)"

field() { sed -n "s/.* $1=\([^ ]*\).*/\1/p" <<< " ${line#*DEPLOY STATUS:}"; }
result="$(field result)"
active="$(field active)"

if [[ "$deploy_exit" == 4 ]]; then
  decision=true reason="deploy exit code 4: failed after activation started"
elif [[ "$deploy_exit" == 3 && ( -z "$line" || "$active" == none ) ]]; then
  decision=false reason="deploy exit code 3: failed before activation; old release still live"
elif [[ -z "$line" ]]; then
  decision=true reason="no DEPLOY STATUS line found; rolling back to be safe"
elif [[ "$result" == ok ]]; then
  decision=false reason="deploy reported result=ok"
elif [[ "$result" == failed && "$active" == none ]]; then
  decision=false reason="deploy failed before activation (active=none); old release still live"
else
  decision=true reason="result=${result:-?} active=${active:-?}"
fi

echo "rollback=$decision ($reason)"
[[ -n "${GITHUB_OUTPUT:-}" ]] && echo "rollback=$decision" >> "$GITHUB_OUTPUT"
exit 0
