# Shared harness for scripts/tests/*_test.sh. Source it; do not run it.
#   WORK         temp dir, removed on exit
#   FAILS PASSES counters
#   check LABEL ACTUAL EXPECTED   compare two strings, count and report
#   finish NAME                   print the summary and return non-zero if any check failed
WORK="$(mktemp -d)"
trap 'rm -rf -- "$WORK"' EXIT
FAILS=0 PASSES=0

check() { if [[ "$2" == "$3" ]]; then PASSES=$((PASSES + 1)); else echo "  FAIL [$1]: expected '$3', got '$2'"; FAILS=$((FAILS + 1)); fi; }
finish() {
    echo "$1: $PASSES passed, $FAILS failed"
    (( FAILS == 0 ))
}
