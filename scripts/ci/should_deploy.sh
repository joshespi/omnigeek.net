#!/usr/bin/env bash
# CI gate: decides whether a push deploys. Called by the "gate" job in .github/workflows/ci.yml
# (which only runs on push events, so PRs never reach this). Writes deploy=true and ref=<sha> to
# $GITHUB_OUTPUT when deploying, nothing otherwise.
#   - a v* tag deploys if its commit is on origin/main (a tag off main fails the job);
#   - any other push deploys only if a merged PR for the commit carried the "deploy" label.
# Needs GITHUB_REF, GITHUB_REF_NAME, GITHUB_SHA, GITHUB_REPOSITORY, GITHUB_OUTPUT and GH_TOKEN.
set -euo pipefail

deploy() {
  echo "deploy=true" >> "$GITHUB_OUTPUT"
  echo "ref=$GITHUB_SHA" >> "$GITHUB_OUTPUT"
}

if [[ "$GITHUB_REF" == refs/tags/v* ]]; then
  if ! git merge-base --is-ancestor "$GITHUB_SHA" origin/main; then
    echo "::error::Tag $GITHUB_REF_NAME points at a commit that is not on main; not deploying."
    exit 1
  fi
  echo "Deploying tag $GITHUB_REF_NAME"
  deploy
  exit 0
fi

labeled=$(gh api "repos/$GITHUB_REPOSITORY/commits/$GITHUB_SHA/pulls" \
  --jq '[.[] | select(.merged_at != null) | .labels[].name] | index("deploy") != null')
if [[ "$labeled" == true ]]; then
  echo "Merged PR had the deploy label; deploying $GITHUB_SHA"
  deploy
else
  echo "No v* tag and no deploy label; skipping deploy."
fi
