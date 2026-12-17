> Delete this file once every section below is done (or moved elsewhere). Remove a section as soon as it's completed.

# Refactor: deploy rollback decision

## Verify the deploy-app exit-code contract on the server

**Why**: CI now trusts deploy.sh's exit codes to decide on rollback: 3 ("failed before activation, old release still live") skips it, 4 ("failed after activation started") forces it. That only works if `/usr/local/bin/deploy-app` on the server (outside this repo) exits with deploy.sh's exit status and `ssh` passes it back.

**Where**: `/usr/local/bin/deploy-app` on the server; the wrapper-contract comment above the `Deploy` step in `.github/workflows/ci.yml`, deploy job.

**Proposed approach**: Read `deploy-app` and confirm it returns deploy.sh's exit code unchanged (0 / 3 / 4) and passes its output through. If it does, change the ci.yml comment from "assumed, pending verification on the server" to confirmed. If it does not, fix the wrapper first. Until then, codes other than 3 and 4 fall back to the `DEPLOY STATUS:` parser, but a wrapper that returns 3 for some other reason would skip a needed rollback.

**Door**: two-way (reading a file, editing a comment). Changing `deploy-app` itself is a server change outside the repo.

**Risks / open questions**: none beyond the check itself.

**Suggested scope**: verification and the ci.yml comment only.

## Retire the DEPLOY STATUS log parser (contract step)

**Why**: CI now has two channels for the rollback decision: the exit code (0 / 3 / 4) and the `DEPLOY STATUS:` line parsed by `scripts/ci/rollback_decision.sh`. The parser stays only as a safety net until the exit codes are proven. Without a tracked removal step, the dual-channel logic (log tee, decision script, checkout, precedence rule) becomes permanent.

**Where**:
- `.github/workflows/ci.yml`, deploy job: the `tee` to `$RUNNER_TEMP/deploy.log` in the `Deploy` step, the `actions/checkout` step (only needed for the decision script), the `Decide whether to roll back` step, and the rollback step's `if:`.
- `scripts/ci/rollback_decision.sh` and `scripts/tests/rollback_decision_test.sh`.
- `docs/spec.md`, CI section (rollback rules).

**Proposed approach**:
1. Trigger: the deploy-app verification section above is done, and several real deploys (including at least one failed one) produced the expected code.
2. Replace the decision step with an inline condition on the saved code, e.g. roll back when `steps.deploy.outputs.exit_code != '3'` (0 never reaches a failure step). Codes other than 3 and 4 (ssh 255, wrapper errors) then roll back, as they do today when no status line is found.
3. Delete the checkout, the decision script and its test. Keep printing the status line in `deploy.sh` for humans reading the log; decide whether to keep the `tee`.
4. Update the spec's CI rollback rules.

**Door**: one-way.
- **Hits**: every production deploy's rollback decision.
- **Worst case**: a failure is misclassified, CI skips a needed rollback and a broken release stays live. You would notice `/up` failing and site errors.
- **Way back**: `git revert` restores the parser. A deploy that already went wrong needs a manual rollback (and a db restore from `backups/pre-deploy-*.sql.gz` if migrations ran).
- **Make it two-way**: do not start until the trigger in step 1 is met; that is the expand/contract safety.

**Risks / open questions**:
- How many real deploys count as "proven"?
- A deploy that dies mid-ssh with code 255 after activation: today the status line is missing and CI rolls back; the inline rule must keep that.

**Suggested scope**: in scope are the ci.yml deploy job, the decision script and its test, and the spec. Out of scope are deploy.sh's exit codes (already done) and `deploy-app`.

## Alternative to weigh: deploy.sh rolls itself back

**Why**: The rollback decision could live on the server instead of in CI. `health_failed` in `scripts/deploy.sh` already prints the rollback command; running it there would remove the cross-machine protocol entirely.

**Where**: `scripts/deploy.sh` (`health_failed`, `on_exit`); the rollback step in `.github/workflows/ci.yml`; `/usr/local/bin/deploy-app rollback` on the server.

**Proposed approach**: On a post-activation failure (exit 4), have deploy.sh redeploy `OLD_SHA` with `--no-backup` and report whether that worked. CI would then only report, not decide. Compare against the retire-the-parser section above and pick one.

**Door**: one-way.
- **Hits**: every failed production deploy.
- **Worst case**: the self-rollback itself fails or loops, leaving the site down with no CI fallback.
- **Way back**: `git revert`; manual rollback on the server.
- **Make it two-way**: put it behind an env flag (off by default) and keep the CI rollback until it is proven.

**Risks / open questions**:
- A self-rollback after a migration still leaves the new schema; is code-only rollback safe for this app?
- Recursion: the rollback run must not trigger another self-rollback.
- Lock: the rollback runs while this deploy holds the lock.

**Suggested scope**: a decision between this and the CI-side approach, then the chosen implementation. Out of scope: DB restore automation.
