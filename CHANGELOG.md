# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [1.2.0] - 2026-12-29

### Added

- Private drafts: save unfinished posts, find them under My drafts, and publish when ready.
- Unsaved text in the post editors is kept in the browser and can be restored after a closed tab.
- A like button on post pages: one like per browser, no account needed, can be undone.
- RSS feeds for each category and series.
- Tables, strikethrough and auto-linked addresses in posts.
- Admins are emailed when a new removal request arrives.
- `images:variants` creates the smaller image copies for existing images. Run it once after deploying.

### Changed

- Post links now include the title (`/post/12-my-title`). Old links redirect to the new address.
- Cards and pages load smaller WebP copies of post images and series covers.
- Post dates and the 8am digest use the site time zone (`SITE_TIMEZONE`, default `America/Denver`) instead of UTC.
- Build assets and uploads are cached longer.
- The New post window loads its categories and suggestions when opened, so other signed-in pages do less work.

### Fixed

- Subscriber emails now go out when a post goes live, not when it is written. Digests leave out posts that aren't live yet.
- The digest timing chosen by an admin survives deploys.
- Uploads up to 50 MB work; the real limit was 12 MB. Images over 40 megapixels and AVIF images get a clear message instead of failing.
- Animated GIFs keep moving, and transparent WebP and GIF images keep their transparency.
- An invalid file in a multi-file upload shows a message instead of an error page.
- A post is no longer saved with a missing file when an upload can't be written to disk.
- Tags and authors with only unpublished posts no longer show in public lists or suggestions, and post counts leave those posts out.
- Pages no longer claim every social image is 1200x630.
- A failed delete no longer removes a post's image or video while keeping the post.

### Security

- Added `X-Content-Type-Options` and `Referrer-Policy` headers, hid the PHP version, and blocked PHP from ever running out of `/storage`.
- The site ignores `X-Forwarded-Host` and `X-Forwarded-Port`, so a visitor can't put another address in feeds, the sitemap or password reset links.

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

[Unreleased]: https://github.com/joshespi/omnigeek.net/compare/v1.2.0...HEAD
[1.2.0]: https://github.com/joshespi/omnigeek.net/compare/v1.1.6...v1.2.0
[1.1.6]: https://github.com/joshespi/omnigeek.net/compare/v1.1.5...v1.1.6
[1.1.5]: https://github.com/joshespi/omnigeek.net/compare/v1.1.4...v1.1.5
[1.1.4]: https://github.com/joshespi/omnigeek.net/compare/v1.1.3...v1.1.4
[1.1.3]: https://github.com/joshespi/omnigeek.net/compare/v1.1.2...v1.1.3
[1.1.2]: https://github.com/joshespi/omnigeek.net/compare/v1.1.1...v1.1.2
[1.1.1]: https://github.com/joshespi/omnigeek.net/compare/v1.1.0...v1.1.1
[1.1.0]: https://github.com/joshespi/omnigeek.net/releases/tag/v1.1.0
