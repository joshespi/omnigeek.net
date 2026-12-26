# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [1.1.6] - 2026-12-26

### Changed

- CI now uses current major versions of the Node and Docker actions, which run on Node.js 24.

### Security

- Updated `nesbot/carbon` to 3.17.0 to fix two CPU exhaustion advisories (GHSA-5cvh-686p-h46c, GHSA-3hfg-7jjg-93f8).

## [1.1.5] - 2026-12-26

### Changed

- Posts in a series now show a full-width series banner above the title, with the cover, part number and series name, replacing the small pill. The series box at the end of a post matches it, sits above the tags, and makes the next part a filled button.

### Fixed

- The home feed now shows 18 posts per page, plus the featured post on page one, so a full page no longer ends with a gap in the grid on desktop or tablet.

## [1.1.4] - 2026-12-23

### Changed

- Deploys and the nginx proxy config now target the `apps` container, replacing `core-services`.

### Security

- Updated `league/commonmark` to 2.11.2 to fix a memory exhaustion advisory (GHSA-3jp3-hwvj-8g9p).

## [1.1.3] - 2026-12-19

### Changed

- The `DEPLOY STATUS:` line is now kept permanently as a cross-check on the deploy exit code, rather than as a stopgap until the deploy wrapper contract is verified. The CI comments, `scripts/ci/rollback_decision.sh` and `docs/spec.md` now describe the wrapper contract as assumed, not checked against the server, and spell out what the cross-check does not catch.

## [1.1.2] - 2026-12-16

### Changed

- The CI rollback decision now reads the deploy exit codes from `scripts/deploy.sh`. The `DEPLOY STATUS:` line still overrides a stray exit code 3.
- Updated Composer dependencies (`src/composer.lock`).

### Fixed

- The pagination `aria-label` now uses the `Pagination Navigation` translation key, which no longer collides with another key.

## [1.1.1] - 2026-12-13

### Added

- Behavior spec in `docs/spec.md`.

### Changed

- Hardened the deploy script and CI rollback.
- Applied Pint formatting across the codebase.

### Fixed

- Deleting a record only removes files that record owns.
- Series edits now take a row lock, so concurrent edits to the same series cannot overwrite each other.

## [1.1.0] - 2026-12-12

### Added

- CI deploy pipeline.
- Series covers, and series links on posts.

### Changed

- Hardened the deploy script.

Changes before 1.1.0 are not listed here; see the git log.

[Unreleased]: https://github.com/joshespi/omnigeek.net/compare/v1.1.6...HEAD
[1.1.6]: https://github.com/joshespi/omnigeek.net/compare/v1.1.5...v1.1.6
[1.1.5]: https://github.com/joshespi/omnigeek.net/compare/v1.1.4...v1.1.5
[1.1.4]: https://github.com/joshespi/omnigeek.net/compare/v1.1.3...v1.1.4
[1.1.3]: https://github.com/joshespi/omnigeek.net/compare/v1.1.2...v1.1.3
[1.1.2]: https://github.com/joshespi/omnigeek.net/compare/v1.1.1...v1.1.2
[1.1.1]: https://github.com/joshespi/omnigeek.net/compare/v1.1.0...v1.1.1
[1.1.0]: https://github.com/joshespi/omnigeek.net/releases/tag/v1.1.0
