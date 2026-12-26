# omnigeek.net spec

Current behavior, written as rules. Every behavior in code and tests is a deliberate rule.
Sources: `src/routes`, `src/app`, `src/tests/Feature/*`, `scripts/deploy.sh`, `.github/workflows/ci.yml`.

## Roles

- **Guest**: reads published posts, feeds, series, tags, categories, search, profiles; subscribes; files removal requests.
- **User** (registered via invite link): everything a guest can, plus compose posts, edit own posts inline, delete or move own posts, manage own avatar.
- **Admin** (`is_admin`, `admin` gate): everything a user can, plus all `/admin/*` pages, deleting or moving anyone's post. Admins do not edit other people's posts inline; they use admin posts.

## Visibility

- A post is published when `published_at` is null or in the past. Future `published_at` = scheduled.
- Every public list (feeds, search, series, related, sitemap, RSS) shows published posts only.
- A scheduled post page returns 404 to everyone except its author and admins.
- Indexable = published and not NSFW. Non-indexable posts get `noindex,nofollow` and stay out of the sitemap and related posts.
- Views are counted only on published posts and not for crawler user agents.

## Feeds

- Home (`/`): main-feed posts. Memes (`/memes`): meme-feed posts. Also category, tag, author (`/geeks/{user}`), search, series feeds.
- Ordering: `COALESCE(published_at, created_at)` newest first, then id descending.
- Pagination: 15 per page on public feeds. Home is the exception: 18 per page, plus the featured post on page one (19). Admin lists: posts 25, users 25, removal requests 20, activity log 50.
- Lists show main-feed posts by default. A single post URL resolves whichever feed it is in.
- Feed cards link to the post's series and show its saved part number when set.
- Search: full-text on MariaDB, LIKE fallback on sqlite.

## Posts

- Compose: logged-in users only. A post needs a body, media, or a YouTube link. Title optional (max 255). Body max 10,000 chars.
- Invalid YouTube URLs are rejected. Valid ones are stored as an id.
- Meme-feed posts never have a series or part number. NSFW applies only to memes. A part number without a series is dropped.
- Inline edit: owner only. Optional edit note (max 255). A note creates a public changelog entry. No note, no entry.
- Delete or move between feeds: owner or admin. Moving to memes clears the series.
- Single-post page:
  - Series context shows "Part N of M", where N is the post's position among the series' **published** posts. This can differ from the saved part number. An unpublished post has no series context.
  - Up to 3 related posts that share a category or tag. Indexable only, never the post itself.
  - "Edited" badge and the public changelog when edits exist.
  - Link to the removal request form for that post.
- Publishing a post queues a notification to subscribers (see Email).

## Series

- Created on demand when a post names a series. Name lookup is by slug, so two authors typing the same name share one series.
- Slug is set once from the first name. Renames keep the slug, which keeps the URL and the subscriptions (stored by slug).
- Optional description (max 5,000 chars) and optional cover image (`cover_path`, public disk).
- Reading order: part number ascending, unnumbered parts last, then by publish/created date.
- `/series` lists only series with at least one published post. The count shown is of published parts.
- Series page shows the introduction and a "start reading" link to the first published part. No link if nothing is published.
- "Follow this series" goes to `/subscribe?series=<slug>` and pre-ticks the series. Unknown slugs are ignored.
- **Admin only** (`/admin/series`): rename, edit description, set/replace/remove cover, delete.
  - A rename whose slug collides with another series is refused.
  - Deleting a series keeps its posts (they leave the series) and removes its cover.
- **Cover rules**:
  - Validation: image, max 50 MB (`max:51200`), max 4096 px on each axis.
  - Output: scaled down to 1600 px wide max. PNG stays PNG, everything else becomes JPEG at quality 82.
  - If storage fails to write the new cover, the update is refused with an error and the previous cover is kept.
  - Retired cover files are deleted after the DB commit, through `OwnedFile` (see File cleanup). A failed delete is logged, not raised.
  - OG image on the series page = the cover. With no cover it falls back to the default social image.

## Uploads and image processing

| Upload | Who | Validation | Output |
|---|---|---|---|
| Post media | user | `file`, max 50 MB, jpg/jpeg/png/gif/webp/mp4/webm/mov | images to 1600 px max width; video stored untouched |
| Inline body image | post owner (compose: any user) | image, max 50 MB | 1600 px max width |
| Series cover | admin | image, max 50 MB, max 4096x4096 | 1600 px max width |
| Avatar | self, or admin for others | image, max 5 MB | 512 px max width |
| Site logo | admin | image, max 2 MB | 512 px max width |
| Default OG image | admin | image, max 5 MB, min 600x315 | 1200 px max width |

- Processing: EXIF orientation applied, scaled down only (never up), random 40-char filename, `public` disk.
- **Effective upload limit is 12 MB, not 50 MB.** The layers:
  - nginx: `client_max_body_size 72M`.
  - PHP (Dockerfile): `upload_max_filesize 64M`, `post_max_size 72M`, `memory_limit 256M`.
  - Livewire temporary upload: there is no `src/config/livewire.php`, so Livewire 3's default rule applies (`file|max:12288`, 12 MB). Every upload goes through it first.
  - Result: anything over 12 MB fails at the temporary upload, before the 50 MB rules run.

## File cleanup

- Every file delete goes through `OwnedFile` (`src/app/Support/OwnedFile.php`). A path is deleted only when it is under the owning dir (`uploads/`, `avatars/`, `series/`, `site/`) and has no absolute (leading `/`), backslash, NUL, `.`, `..` or empty segment. Any other path is left on disk.
- Removing a media item deletes its file. Deleting a post deletes all its media files.
- Deleting a user deletes their posts (main and meme), the posts' media files, and the user's avatar.
- Replacing an avatar writes the new file first, then deletes the old one. Removing an avatar deletes the file.
- Series covers: see Series.
- Site logo/OG image are overwritten in place. A failed encode leaves the existing file alone.

## Accounts

- Registration requires an invite (`?invite=` token). Admins generate invites, either tied to an email or open.
- Profile: name, email, avatar, password. Email verification links are signed and throttled.
- Admin users page: edit name/email, set or remove another user's avatar, toggle admin, delete user. An admin cannot toggle their own admin status or delete themselves.

## Removal requests

- `/removal-request`: anyone, not indexed. Name and email optional, details required (10 to 5,000 chars), kind must be known.
- Attaches to the post it came from. A stranger cannot attach a scheduled post.
- A filled honeypot stores nothing but shows success. Rate limit: 5 per hour per address.
- Admin queue: resolve, reopen, delete. Admin home shows the open count.

## Admin

- All `/admin/*` routes need auth and the `admin` gate. Components re-check the gate on each action and render.
- Pages: posts (filter memes, edit body/categories, delete any), categories, series, users, media (logo, default OG image, digest cadence), activity log, removal requests.
- `/robots.txt` disallows `/admin`.

## Email

- Subscribe: email plus frequency (instant or digest) and optional filters (categories, authors, tags, series).
- New subscriptions are unconfirmed and get a confirmation email. Resubmitting a confirmed email resets it to unconfirmed until reconfirmed.
- Unsubscribe: GET shows a confirm page only, POST deletes. Confirm/unsubscribe routes are throttled at 20/min.
- Only confirmed subscribers get mail, and only for posts matching their filters.
- Instant: a queued job per new post. Retries skip subscribers already sent.
- Digest: `digest:send` runs on the admin-chosen cadence (daily 8am, weekly Mondays 8am, monthly 1st 8am; default weekly). Covers posts since each subscriber's `last_notified_at` (or the cadence window for new ones). Skips subscribers with nothing new. Updates `last_notified_at`.

## OG and SEO

- Every page: `og:title`, `og:description`, `og:url`, `og:type`, `og:image` and Twitter card tags.
- Default image = admin-uploaded `site/og-default.png`, else the 512 px app icon.
- Post: title (or "author on site"), 160-char plain-text description, first image as OG image, type `article`. NSFW posts never expose an image.
- Series: name, 160-char intro (or a stock line), cover or default image.
- `/sitemap.xml` and `/feed.xml` are cached and flushed whenever a post is saved or deleted.

## Ops

- Docker Compose services: `app`, `worker` (queue), `scheduler`, `nginx`, `db` (MariaDB).
- **CI** (`.github/workflows/ci.yml`):
  - Every PR and push to main: composer audit, Pint (blocking), asset build, tests; `bash -n` on `scripts/deploy.sh`, `scripts/ci/*.sh` and `scripts/tests/*.sh`, the deploy-script simulation (`deploy_test.sh`), gate-decision tests (`should_deploy_test.sh`), rollback-decision tests (`rollback_decision_test.sh`), a Docker Compose smoke test, and prod image build. `docker-build` and `compose-smoke` share one GitHub Actions layer cache (scope `omnigeek-prod`).
  - Deploy only on push, after all check jobs pass (`test`, `docker-build`, `compose-smoke`) and the gate allows it. The gate allows when either:
    - a `v*` tag is pushed and its commit is on main (otherwise the gate fails), or
    - a push to main has a merged PR associated with the commit that carries the `deploy` label. A label on any other PR does not count.
  - Both paths pass the exact commit SHA (`GITHUB_SHA`) as the deploy ref.
  - Deploy runs on the self-hosted runner, one at a time, as one SSH call: `omnigeek <sha>`, with output captured to a log and the exit code saved.
  - Rollback is conditional. On failure, `scripts/ci/rollback_decision.sh` reads the deploy exit code and the last line starting with `DEPLOY STATUS: ` in the log (indented or prefixed lines, such as dumped app logs, are ignored):
    - exit code 4 (failed after activation started): roll back.
    - exit code 3 (failed before activation): no rollback. If a status line says `active=` something other than `none`, the status line decides (rules below).
    - `result=ok`: no rollback.
    - `result=failed` with `active=none` (failed before the new release went live, including a lock timeout): no rollback.
    - anything else, including no status line without exit code 3 or 4 (old wrapper, ssh died) or a failed decision step: roll back with `omnigeek rollback`.
- **Deploy wrapper** `/usr/local/bin/deploy-app` (on the server, outside the repo). **Contract assumed, not checked against the server.** The `DEPLOY STATUS:` line is kept permanently as a cross-check on the exit code: when the line reaches CI, it overrides a stray exit code 3. It does not catch a wrong 3 with no status line (no rollback), a wrong 0 (the decision step never runs), or a wrong 4 (exit code 4 always rolls back, even if the line says `result=ok`). The repo assumes the wrapper:
  - accepts `omnigeek <ref>` and runs `scripts/deploy.sh` with `DEPLOY_REF=<ref>`;
  - accepts `omnigeek rollback` and redeploys the previous code (code only, no DB restore);
  - exits with `deploy.sh`'s exit code unchanged (0 / 3 / 4, see below);
  - passes `deploy.sh` stdout/stderr through ssh, including the `DEPLOY STATUS:` line. Without the line or exit code 3 or 4, CI cannot tell where the deploy failed and rolls back.
- **`scripts/deploy.sh`**:
  - One deploy at a time (lock on `DEPLOY_LOCK_FILE`, default `/tmp/omnigeek-deploy.lock`; waits up to 10 min). If the wait times out it exits 3, leaves the state file untouched (it belongs to the deploy holding the lock), and prints `DEPLOY STATUS: result=failed … active=none failed_stage=lock` so CI does not roll back.
  - Refuses to run without `.env` or with hand-edited tracked files.
  - `DEPLOY_REF` checks out that exact ref (detached HEAD). Without it, fast-forwards to `origin/main`.
  - Records stage state as it goes to `DEPLOY_STATE_FILE` (default `/tmp/omnigeek-deploy.state`), rewritten after every stage as `key=value` lines:
    - `started`, `updated`, `ref`, `old`, `new` (SHAs), `stages` (completed, in order), `current` (stage in progress or the one that failed), `exit`;
    - `result`: `running`, `ok` or `failed`;
    - `active`: `none` (old containers untouched), `unknown` (compose up started, not confirmed), `new` (compose up succeeded, new release serving).
  - On exit it prints `DEPLOY STATUS: result=… exit=… active=… failed_stage=… stages=… state=…` to stderr.
  - Exit codes: `0` deployed; `3` failed before activation (`active=none`, old release still live; includes usage errors, missing `.env` and lock timeout); `4` failed after activation started (`active=unknown` or `new`), whatever the failing command returned. Any other code came from ssh or the wrapper, not `deploy.sh`.
  - Backup before migrate: dumps the DB to `backups/pre-deploy-*.sql.gz`, keeps the 10 newest.
    - If DB status can't be read or the dump fails, the partial file is removed and the deploy aborts before any build or migration.
    - Skipped when the `db` service isn't running (first deploy) or with `--no-backup`.
  - Then rebuild and recreate containers, migrate, refresh caches, check `/up` through nginx (5 retries).
  - Then prune stage (`docker image prune -f`) after the health check. A prune failure only warns, so CI does not roll back a healthy release.
  - Health check failure: exits 4 and prints the manual rollback command (`DEPLOY_REF=<old> bash scripts/deploy.sh --no-backup`). CI rolls back automatically per the rule in CI above (the failure leaves `active=new`).
- **Rollback path**: code rollback is automated (CI) or manual (printed command). A broken migration needs a manual restore from the newest pre-deploy dump.

## Out of scope

- Implementation details (classes, queries, component structure).
- Styling, layout, copy.
- The server's deploy wrapper internals, SSH keys, runner setup, backups outside `backups/`.
- Local dev setup and Docker override file.
- Future work.
