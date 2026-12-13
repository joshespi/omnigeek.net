#!/usr/bin/env bash
# CI rollback gate: decides whether a failed deploy should request "omnigeek rollback". Called by
# the deploy job in .github/workflows/ci.yml with the captured deploy log. Reads the last
# "DEPLOY STATUS:" line that scripts/deploy.sh prints on exit and writes rollback=true|false to
# $GITHUB_OUTPUT (when set) and stdout.
#   - result=ok                    -> no rollback (deploy finished healthy);
#   - result=failed active=none    -> no rollback (failed before the new release went live);
#     (a lock timeout prints this too: the other deploy holding the lock is left alone);
#   - anything else, including no status line (old wrapper, ssh died) -> rollback.
# Only a line that starts with "DEPLOY STATUS: " counts, so app logs dumped into the same output
# (prefixed "app-1  | " by compose) cannot spoof it.
# Usage: rollback_decision.sh <deploy-log>
set -uo pipefail

log="${1:-}"
line=""
[[ -n "$log" && -r "$log" ]] && line="$(grep -a '^DEPLOY STATUS: ' "$log" | tail -n 1)"

field() { sed -n "s/.* $1=\([^ ]*\).*/\1/p" <<< " ${line#*DEPLOY STATUS:}"; }
result="$(field result)"
active="$(field active)"

if [[ -z "$line" ]]; then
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
