# omnigeek.net

Laravel app in `src/`. PHP, Composer and Node are not on the host; use containers.

## Before calling work done

After changing code or dependencies, and before planning commits or a merge, run
`scripts/check.sh` from the repo root. It runs what CI's "Lint, audit, test" job runs.
Report its result; don't say work is ready while it fails.

- **pint** fails: run `scripts/check.sh --fix`.
- **audit** fails: a dependency has a new security advisory, often unrelated to the
  current change. Update only the named packages
  (`composer update <package> --with-dependencies`), then rerun. Don't ignore advisories.
- Don't lint with `docker compose exec app`: that container holds a copy of the code from
  its last build, so it misses recent edits.
- If you change that CI job, change `scripts/check.sh` too.
