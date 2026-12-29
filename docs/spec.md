# omnigeek.net spec

Current behavior, written as rules. Every behavior in code and tests is a deliberate rule.
Sources: `src/routes`, `src/app`, `src/tests/Feature/*`, `scripts/deploy.sh`, `.github/workflows/ci.yml`.

## Roles

- **Guest**: reads published posts, feeds, series, tags, categories, search, profiles; likes posts; subscribes; files removal requests.
- **User** (registered via invite link): everything a guest can, plus compose posts, save drafts, edit own posts inline, delete or move own posts, manage own avatar.
- **Admin** (`is_admin`, `admin` gate): everything a user can, plus all `/admin/*` pages, deleting or moving anyone's post. Admins do not edit other people's posts inline; they use admin posts.

## Visibility

- A post is published when it is not a draft and `published_at` is null or in the past. Future `published_at` = scheduled.
- Every public list (feeds, search, series, related, sitemap, RSS) shows published posts only. Any new public query on posts must use `published()`.
- Public tag and author lists include only those with a published main-feed post. Public tag and category counts are of published main-feed posts.
- A draft or scheduled post page returns 404 to everyone except its author and admins.
- Indexable = published and not NSFW. Non-indexable posts get `noindex,nofollow` and stay out of the sitemap and related posts.
- Views are counted only on published posts and not for crawler user agents.

## Dates

- Dates are stored in UTC, and shown and typed in the site zone (`SITE_TIMEZONE`, default `America/Denver`). The post date field names the zone.
- Clearing the date of a live post keeps its current date. Clearing the date of a scheduled post publishes it now.
- Saving a post without changing its date keeps the stored moment exactly. A time skipped in spring moves an hour later. A repeated autumn hour means the first one.

## Post URLs

- `/post/<id>-<title-slug>` (slug max 80 characters). A post with no usable title is `/post/<id>`.
- Only the leading number finds the post; it must match `^\d+(-.*)?$`, anything else is a 404. Any other ending gets a 301 to the current URL, keeping the query string, without counting a view.
- Visibility is checked before that redirect, so a hidden post is a plain 404 and never reveals its title.
- The 301 is sent with `Cache-Control: no-cache`, so changing a title and changing it back can't trap browsers in a loop.
- `getRouteKey()` is for URLs only. Use `getKey()` where a bare id is needed.

## Feeds

- Home (`/`): main-feed posts. Memes (`/memes`): meme-feed posts. Also category, tag, author (`/geeks/{user}`), search, series feeds.
- Ordering: `COALESCE(published_at, created_at)` newest first, then id descending.
- Pagination: 15 per page on public feeds. Home is the exception: 18 per page, plus the featured post on page one (19). Admin lists: posts 25, users 25, removal requests 20, activity log 50.
- Lists show main-feed posts by default. A single post URL resolves whichever feed it is in.
- Feed cards link to the post's series and show its saved part number when set.
- Search: full-text on MariaDB, LIKE fallback on sqlite.

## Posts

- Compose: logged-in users only. A post needs a body, media, or a YouTube link. Title optional (max 255). Body max 10,000 chars.
- Body is Markdown, including pipe tables, strikethrough and auto-links. Bare `http://`, `https://`, `ftp://` and `www.` addresses and email addresses become links (`www.` ones as https); bare domains without `www.` stay text. Raw HTML is stripped and `javascript:` links are blocked. Wide tables scroll sideways inside the body.
- Invalid YouTube URLs are rejected. Valid ones are stored as an id.
- Meme-feed posts never have a series or part number. NSFW applies only to memes. A part number without a series is dropped.
- Inline edit: owner only. Optional edit note (max 255). A note creates a public changelog entry. No note, no entry.
- Delete or move between feeds: owner or admin. Moving to memes clears the series.
- Single-post page:
  - Series context shows "Part N of M", where N is the post's position among the series' **published** posts. This can differ from the saved part number. An unpublished post has no series context.
  - Up to 3 related posts that share a category or tag. Indexable only, never the post itself.
  - "Edited" badge and the public changelog when edits exist.
  - Link to the removal request form for that post.
- Saving a post sends no email. `posts:announce` notifies subscribers once the post is live (see Email).

## Drafts

- A draft needs a title, body, media or a YouTube link; a title alone is enough. Publishing needs a body, media or a YouTube link.
- Save draft from compose opens the draft's own page. The page returns 404 to everyone except its author and admins, is noindex, and shows a Draft badge.
- Publishing an undated draft sets `published_at` to now. A future date schedules it. A past date is kept.
- A published post can't be turned back into a draft.
- Editing or publishing a draft writes no public changelog entry.
- Admin edits and feed moves keep a draft a draft. Only its author can publish it.
- `/drafts` ("My drafts" in the user menu): login required, own drafts from both feeds, last updated first, 15 per page, delete, noindex.
- Unsaved title and body text in the compose form and the inline editor is kept in the browser (localStorage, per user and post) one second after typing stops. Files and other fields are not kept, and the admin posts panel does not do this.
  - When stored text differs from the form, the author is offered Restore or Discard. Stored text is never overwritten or restored silently, and new typing is not kept until they choose.
  - Stored text is removed after a confirmed save, on Discard, on logout or account deletion (that user's only), and after 30 days. A failed save, Cancel or an expired session keeps it. So does a save while Restore or Discard is unanswered: the text is offered again.
- Tag and series suggestions in the post form show only names used on published posts or the author's own.
- The compose form is on every signed-in page. Its categories and suggestions load when it is first opened.
- Activity log: `post.draft` when a draft is created, `post.publish` when it is published. Author edits to a draft are not logged.
- A draft's media files have random names but no access check: anyone with the exact file URL can open one.

## Likes

- Published posts and memes show a like button and count on the post page only. Share buttons also appear only once a post is published.
- One like per browser per post, and it can be undone. Repeating the same action changes nothing.
- The browser is identified by a random id in an encrypted, HTTP-only, SameSite=Lax cookie lasting one year, set only on the first like. An invalid cookie is replaced on the next like. Clearing cookies allows another like (accepted).
- Only a hash of that id is stored with the like; no address or account.
- Like and undo share a limit of 30 clicks per minute per address, keyed by a hash of the address.
- Publication is checked on every click. Liking never changes the post's `updated_at`. Deleting a post deletes its likes.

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
  - Covers over 40 megapixels are refused with a message to resize.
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
- Series covers and avatars: PNG stays PNG, everything else becomes JPEG. Site images are always PNG. All are still images.
- Post media and inline images: animated GIFs are stored unchanged (random name, `.gif`, not scaled); still GIFs become PNG; WebP stays WebP; PNG stays PNG; everything else becomes JPEG.
- Every uploaded image over 40 megapixels is refused before decoding, with a message to resize, and nothing is saved. An image that can't be decoded (damaged, or an animated WebP) is refused too. A file that can't be written to disk is an error, never a silent loss.
- **Effective upload limit is 50 MB.** The layers:
  - nginx: `client_max_body_size 72M`.
  - PHP (Dockerfile): `upload_max_filesize 64M`, `post_max_size 72M`, `memory_limit 256M`. The memory limit is raised while a single image is decoded, because a 40-megapixel PNG needs about 305 MB.
  - Livewire temporary upload (`src/config/livewire.php`): `required|file|max:51200`, 15 minutes per upload.

### Smaller copies

- Post images and series covers get WebP copies at 480, 960 and 1600 px, never wider than the original. A copy that would be over 16383 px high (the WebP limit) is left out. A WebP original gets no copy at its own width. The original is never changed.
- A queued job makes the copies after the save. A failed copy is logged and never blocks saving. Pages use the original until copies exist.
- The copies are recorded in `post_media.variants` and `series.cover_variants`. Null = not made yet; an empty map = the image is too small to need any. Setting the column to null returns pages to the original.
- Cards load a copy up to 960 px wide. The post page, series page and meme cards choose between the copies and the original. The lightbox and social previews always use the original.
- An animated GIF shows a still copy on cards and stays animated on the post page and meme cards.
- `images:variants` makes missing copies for existing images, memes included. It is safe to run again and exits with an error if any image failed. `--dry-run` only prints the image count, estimated size and free disk space.

## File cleanup

- Every file delete goes through `OwnedFile` (`src/app/Support/OwnedFile.php`). A path is deleted only when it is under the owning dir (`uploads/`, `avatars/`, `series/`, `site/`) and has no absolute (leading `/`), backslash, NUL, `.`, `..` or empty segment. Any other path is left on disk.
- Deleting or replacing a post image, video or series cover deletes the original and its smaller copies together, only after the database change is committed. A rolled-back change keeps the row and all its files. A file that can't be deleted is logged and doesn't stop the others or fail the request.
- Removing a media item deletes its file. Deleting a post deletes all its media files.
- Deleting a post or user is all or nothing: if it fails, the rows and every file stay.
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
- A new request emails every admin (queued) with the kind, the post title and a link to `/admin/removal-requests`; never the requester's name, email or message. A mail or queue failure is logged and does not fail the form.
- A filled honeypot stores and sends nothing but shows success. Rate limit: 5 per hour per address.
- Removing an uploaded file on request includes purging its URL and its smaller copies from Cloudflare, because files are cached for 30 days. The admin page says so.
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
- `posts:announce` runs every minute. It claims each live post with a null `announced_at` by setting it, then queues the notification. Each post is announced at most once; a crash in between loses that email rather than repeating it. Memes are marked without an email.
- Instant: a queued job per announced post. It does nothing if the post was deleted, is no longer published, or was moved to memes. Retries skip subscribers already sent.
- Digest: `digest:send` runs on the admin-chosen cadence (daily 8am, weekly Mondays 8am, monthly 1st 8am, in the site zone; default weekly). Covers live main-feed posts whose `announced_at` is at or after the subscriber's `last_notified_at` (or the start of the cadence window, to the minute, on their first run) and before the second the digest started. Skips subscribers with nothing new. Every run sets `last_notified_at` for each subscriber it handled without an error, sent or not, so a late or missed run loses no posts.
- The cadence is stored in the `settings` table (key `digest_cadence`), so it survives deploys and cache clears. Weekly if missing, invalid or unreadable.

## OG and SEO

- Every page: `og:title`, `og:description`, `og:url`, `og:type`, `og:image` and Twitter card tags.
- Default image = admin-uploaded `site/og-default.png`, else the 512 px app icon.
- Post: title (or "author on site"), 160-char plain-text description, first image as OG image, type `article`. NSFW posts never expose an image.
- Series: name, 160-char intro (or a stock line), cover or default image.
- Social image dimensions are stated only for the built-in icon.
- `/sitemap.xml` and `/feed.xml` are cached. They are flushed whenever a post other than a draft is saved, or any post is deleted.
- Each category and series has an RSS feed at `/categories/{slug}/feed.xml` and `/series/{slug}/feed.xml`: up to 30 published main-feed posts, newest first (series too, not part order). Unknown names are a 404; a series with nothing published has an empty feed. Their pages show an RSS link and advertise the feed.
- Category and series feeds are cached 15 minutes and not flushed, so a deleted post can linger that long.
- The RSS `guid` stays `/post/<id>` with `isPermaLink="false"` and must never change, or readers would show every post as new.

## Ops

- Docker Compose services: `app`, `worker` (queue), `scheduler`, `nginx`, `db` (MariaDB).
- nginx sends `X-Content-Type-Options: nosniff` and `Referrer-Policy: strict-origin-when-cross-origin` on every response. PHP does not send `X-Powered-By`.
- `X-Forwarded-Host` and `X-Forwarded-Port` are ignored, so the proxy must pass the right `Host`. `X-Forwarded-For` and `X-Forwarded-Proto` are trusted.
- `/build/assets/` files are cached for a year (`immutable`); `/storage/uploads/`, `/storage/series/` and `/storage/avatars/` files for 30 days. `/storage/site/` gets no cache header because its names are reused. 404s are not cached long.
- A URL under `/storage/` ending in `.php` returns 404 and is never executed.
- **CI** (`.github/workflows/ci.yml`):
  - Every PR and push to main: composer audit, Pint (blocking), asset build, PHP and JavaScript tests; `bash -n` on `scripts/deploy.sh`, `scripts/ci/*.sh` and `scripts/tests/*.sh`, the deploy-script simulation (`deploy_test.sh`), gate-decision tests (`should_deploy_test.sh`), rollback-decision tests (`rollback_decision_test.sh`), a Docker Compose smoke test, and prod image build. `docker-build` and `compose-smoke` share one GitHub Actions layer cache (scope `omnigeek-prod`).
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
  - **Before a manual rollback to a version without drafts** (before `posts.is_draft`), run this, or every draft becomes public. The automatic CI rollback does not run it. Don't roll the migration back. Dates set on drafts are lost.

    ```sql
    UPDATE posts SET published_at = '2037-12-31 00:00:00' WHERE is_draft = 1;
    ```

    After returning to a version with drafts, before anyone publishes:

    ```sql
    UPDATE posts SET published_at = NULL WHERE is_draft = 1 AND published_at = '2037-12-31 00:00:00';
    ```

  - **After a rollback to a version without `posts:announce`**, posts made in the meantime were already emailed. Mark them before redeploying, or subscribers get them twice. Fill in the UTC time of the rollback: posts scheduled before it were never emailed, so they must stay unmarked:

    ```sql
    UPDATE posts SET announced_at = created_at WHERE announced_at IS NULL AND is_draft = 0
      AND created_at >= '<UTC time of the rollback>';
    ```

## Out of scope

- Implementation details (classes, queries, component structure).
- Styling, layout, copy.
- The server's deploy wrapper internals, SSH keys, runner setup, backups outside `backups/`.
- Local dev setup and Docker override file.
- Future work.
