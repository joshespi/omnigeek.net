> Delete this file once every section below is done (or moved elsewhere). Remove a section as soon as it's completed.

# Refactor: deploy rollback decision

## Replace the DEPLOY STATUS log parsing with a structured exit code

**Why**: The CI deploy job decides whether to roll back by tee-ing the ssh output to a log and parsing the `DEPLOY STATUS:` line with `scripts/ci/rollback_decision.sh`. This is a text protocol that runs across two scripts and a server wrapper (`/usr/local/bin/deploy-app`) that this repo does not own. It also needs a full checkout on the self-hosted runner just to run that one script.

**Where**:
- `scripts/deploy.sh`: `on_exit` prints the status line. The state vars are `STATE_ACTIVE`, `STATE_CURRENT` and `STATE_RESULT`.
- `.github/workflows/ci.yml`, deploy job: the `Deploy` step (tee to `$RUNNER_TEMP/deploy.log`), the `Decide whether to roll back` step, the rollback step's `if:`, and the `actions/checkout` added only for the decision script.
- `scripts/ci/rollback_decision.sh` and `scripts/tests/rollback_decision_test.sh`.
- `/usr/local/bin/deploy-app` on the server, outside the repo. It must propagate deploy.sh's exit code through ssh.

**Proposed approach**:
1. First, confirm on the server that `deploy-app` exits with deploy.sh's exit status, and that `ssh` passes it back. Write the confirmed contract into the ci.yml comment.
2. In `on_exit`, map the outcome to distinct codes. For example: 0 means ok, 3 means failed before activation (`active=none`), and any other non-zero means failed after activation or unknown. Keep printing the status line.
3. Expand/contract: CI first uses the exit code when it is 0 or 3, and falls back to `rollback_decision.sh` otherwise. After several real deploys behave correctly, remove the log tee, the decision script, its test and the extra checkout.
4. Alternative to weigh: deploy.sh rolls itself back on a post-activation health failure. `health_failed` already prints rollback steps. That would move the decision onto the server entirely.

**Door**: one-way.
- **Hits**: every production deploy, and the rollback behaviour when a deploy fails.
- **Worst case**: a post-activation failure is classified as pre-activation. CI then skips the rollback and a broken release stays live. You would notice `/up` failing and site errors.
- **Way back**: `git revert` restores the CI logic. A deploy that already went wrong needs a manual rollback (and a db restore from `backups/pre-deploy-*.sql.gz` if migrations ran).
- **Make it two-way**: step 3, the expand/contract approach. Keep the status-line parser as the fallback until the exit codes are proven in production.

**Risks / open questions**:
- Does `deploy-app` pass through exit codes and stdout today? The ci.yml comment marks this as "assumed".
- Can an exit code from `set -e` collide with 3? Pick a code that deploy.sh's commands can't produce, or set it explicitly in `on_exit`.
- Should the state file (`DEPLOY_STATE_FILE`) stay as an operator aid? `scripts/tests/deploy_test.sh` asserts on it.

**Suggested scope**: in scope are deploy.sh `on_exit` exit codes, the ci.yml deploy job, the decision script and its test, and the related tests in `scripts/tests/deploy_test.sh`. Out of scope are changes to `deploy-app` itself (beyond verifying it) and changes to the deploy stages.
