# OmniGeek.net

Invite-only-to-post mini-blog. Public to read; posting + accounts are invite-only.

## Stack

Laravel · PHP · Livewire · MariaDB · nginx · Vite · Docker Compose. App code in `src/`; Docker config at repo root.

## Editorial theme

- Colours are CSS variables in `src/resources/css/app.css` (`:root` / `:root.dark`), exposed to Tailwind as `editorial-*`. Dark is the default theme.
- Shared UI lives in Blade components: `editorial-card`, `post-byline`, `post-categories`, `category-filter`, `series-banner`, `site-logo`, `site-footer`, `site-date`, `responsive-image`, `post-date-field`, `draft-badge`, `unsaved-text-prompt`, plus `partials/editorial-pagination`.

## First-time setup

```bash
cp .env.example .env            # set APP_URL, DB creds, INITIAL_USER_*
docker compose build
docker compose run --rm --no-deps --entrypoint php app artisan key:generate --show
```

Set `APP_KEY` in root `.env` to the value printed by Artisan. Keep the existing key when rebuilding a deployment.

```bash
docker compose up -d
docker compose exec app php artisan migrate --seed
```

Runs at <http://localhost:8084> (change the `8084:80` mapping if it clashes; match `APP_URL`). Admin login is `INITIAL_USER_EMAIL` / `INITIAL_USER_PASSWORD` from the root `.env`. Log in at `/login`.

Docker Compose injects values from root `.env` into the containers. Set `APP_URL` to the address users open so media URLs work outside the host.

## Features

- **Feed** — public read, auth-gated posting. Markdown body, optional title/image/video (≤50 MB)/YouTube. Images compressed on upload, with smaller WebP copies for cards. Each image or video can carry a caption (added from the post's own page by its author), shown under it and used as its alt text. Scheduled/backdated posts via post date field, in the site time zone (`SITE_TIMEZONE`).
- **Drafts** (`/drafts`) — save unfinished posts privately and publish later.
- **Likes** — one per browser on post pages, no account needed.
- **RSS** — `/feed.xml`, plus one feed per category and series.
- **Geeks** (`/geeks/{user}`) — per-user profile: avatar, bio, posts.
- **Categories** — admin-curated; chips link to `/categories/{slug}`.
- **Tags** — freeform, lowercased. `/tags` filters by selected tags (shareable URL).
- **Series** — type a series name and part number on a post to group a multi-part read. `/series` lists series with published posts and shows their optional covers. `/series/{slug}` shows the cover, introduction, and parts in order. Feed cards link to the series. Each post shows its reading position and links to the previous and next posts.
- **Removal requests** (`/removal-request`) — anyone named, quoted or pictured in a post can ask for it to be changed or taken down; every post page links to the form. No login, name and email optional, honeypot plus 5 requests an hour per address.
- **Search** — `/search?q=` across title, body, author.
- **Admin** — `/admin`: post + category management, series names, introductions and covers, the removal-request queue, user list, activity log, site media. Gate: `is_admin = true`.
- **Email subscribe** (`/subscribe`) — double opt-in, no login. Filter by category/geek/tag/series; a series page's "Follow this series by email" link pre-selects it. Delivery: `instant` or `digest` (daily/weekly/monthly).
- **Dark mode** — nav toggle, persisted.

## Inviting people

```bash
docker compose exec app php artisan invite:make [--email=friend@example.com] [--days=7]
```

`--email` locks to one address; `--days` sets expiry (`0` = never, default `14`). Prints a single-use `/register?invite=<token>`; invitees auto-verified.

## Seeding

`migrate --seed` runs: categories → admin user → demo content. All idempotent. Individual seeders:

```bash
docker compose exec app php artisan db:seed --class=InitialUserSeeder
docker compose exec app php artisan db:seed --class=DemoPostsSeeder
```

Demo accounts use `@omnigeek.test` / `password`.

## Local dev vs. production

The `Dockerfile` has two targets: **prod** (`--no-dev`, what deploys) and **dev** (adds the test toolchain so `php artisan test` runs in-container). `docker-compose.override.yml` (auto-merged locally) points `app` at the `dev` target and bind-mounts `src/resources` + `src/routes` for live view/route edits. Prod has no override, so it runs the lean image.

Rebuild (`docker compose build app`) on Dockerfile/dependency changes or PHP edits outside `resources`/`routes`.

No `npm` in containers — build assets via a throwaway node container:

```bash
docker run --rm -v "$PWD/src":/app -w /app node:24-alpine sh -c "npm run build"   # or: npm run dev
```

## Day-to-day

```bash
docker compose up -d
docker compose exec app php artisan test
docker run --rm -v "$PWD/src":/app -w /app node:24-alpine sh -c "npm ci && npm test"   # JavaScript tests
docker compose exec app php artisan queue:work     # subscription emails
```

Tests use in-memory sqlite; overrides in `src/.env.testing`.

Run CI's lint, audit and test checks locally with `scripts/check.sh` (`--fix` corrects code style). To run them before every push, enable the hook once per clone:

```bash
git config core.hooksPath .githooks
```
