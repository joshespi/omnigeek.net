#!/usr/bin/env bash
# Tests scripts/ci/should_deploy.sh with git and gh stubbed on PATH. No network, no GitHub.
#
# Usage: bash scripts/tests/should_deploy_test.sh
set -uo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
GATE="$ROOT/scripts/ci/should_deploy.sh"
source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"

mkdir -p "$WORK/bin"
cat > "$WORK/bin/git" <<'STUB'
#!/usr/bin/env bash
echo "git $*" >> "$STUB_LOG"
[[ "$*" == "merge-base --is-ancestor "* ]] && { [[ -n "${STUB_ON_MAIN:-}" ]]; exit; }
exit 0
STUB
cat > "$WORK/bin/gh" <<'STUB'
#!/usr/bin/env bash
echo "gh $*" >> "$STUB_LOG"
# No jq needed: model the API. STUB_LABELED=true is a merged PR (merged_at set) carrying the label;
# STUB_OPEN_LABELED=true is an open PR (merged_at null) carrying it. The real jq filter is only
# honoured if it selects on merged_at, so an unfiltered query would see the open PR's label.
if [[ "${STUB_OPEN_LABELED:-}" == "true" && "$*" != *"select(.merged_at != null)"* ]]; then
    echo true
else
    echo "${STUB_LABELED:-false}"
fi
STUB
chmod +x "$WORK/bin"/*

# gate REF [env...]: runs the gate for a push to REF; sets RC, OUT (GITHUB_OUTPUT contents), LOG.
gate() {
    local ref="$1"; shift
    : > "$WORK/out" ; : > "$WORK/log"
    env "$@" PATH="$WORK/bin:$PATH" STUB_LOG="$WORK/log" GITHUB_OUTPUT="$WORK/out" \
        GITHUB_REF="$ref" GITHUB_REF_NAME="${ref##*/}" GITHUB_SHA=abc123 GITHUB_REPOSITORY=o/r \
        bash "$GATE" > "$WORK/stdout" 2>&1
    RC=$?
    OUT="$(cat "$WORK/out")"
    LOG="$(cat "$WORK/log")"
}
DEPLOY_OUT=$'deploy=true\nref=abc123'

gate refs/tags/v1.2.0 STUB_ON_MAIN=1
check "tag on main: exit" "$RC" 0
check "tag on main: outputs" "$OUT" "$DEPLOY_OUT"
check "tag on main: no label lookup" "$(grep -c '^gh' <<< "$LOG")" 0

gate refs/tags/v1.2.0
check "tag off main: exit" "$RC" 1
check "tag off main: outputs" "$OUT" ""
check "tag off main: error" "$(grep -c '::error::Tag v1.2.0' "$WORK/stdout")" 1

gate refs/heads/main STUB_LABELED=true
check "labeled main push: exit" "$RC" 0
check "labeled main push: outputs" "$OUT" "$DEPLOY_OUT"
check "labeled main push: api" "$(grep -c '^gh api repos/o/r/commits/abc123/pulls' <<< "$LOG")" 1

gate refs/heads/main STUB_LABELED=false
check "unlabeled main push: exit" "$RC" 0
check "unlabeled main push: outputs" "$OUT" ""

gate refs/heads/main STUB_OPEN_LABELED=true
check "open PR with label: exit" "$RC" 0
check "open PR with label: outputs" "$OUT" ""

# Non-v tags never reach here (the push trigger filters tags to v*), but must not deploy as tags.
gate refs/tags/release-1 STUB_LABELED=false
check "non-v tag: outputs" "$OUT" ""

# --- the real jq filter -----------------------------------------------------------------------
# Pull the expression out of should_deploy.sh (the --jq '...' argument) so this tracks the real
# filter, then run it against fixtures shaped like GET /repos/{o}/{r}/commits/{sha}/pulls.
# Needs jq on PATH; without it these checks are skipped, not failed.
FILTER="$(sed -n "s/^.*--jq '\([^']*\)'.*\$/\1/p" "$GATE")"
check "jq filter: extracted from gate" "$([[ -n "$FILTER" && "$(grep -c -- '--jq' "$GATE")" == 1 ]] && echo yes || echo no)" yes
if command -v jq > /dev/null 2>&1; then
    jq_filter() { printf '%s' "$1" | jq -r "$FILTER" | tr -d '\r'; }
    check "jq: merged PR labeled deploy" "$(jq_filter '[{"merged_at":"2026-01-01T00:00:00Z","labels":[{"name":"deploy"}]}]')" true
    check "jq: open PR labeled deploy" "$(jq_filter '[{"merged_at":null,"labels":[{"name":"deploy"}]}]')" false
    check "jq: merged unlabeled + open labeled" "$(jq_filter '[{"merged_at":"2026-01-01T00:00:00Z","labels":[{"name":"bug"}]},{"merged_at":null,"labels":[{"name":"deploy"}]}]')" false
    check "jq: no PRs" "$(jq_filter '[]')" false
else
    echo "SKIP: jq not on PATH; real jq filter checks not run"
fi

finish should_deploy_test
