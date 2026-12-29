> Delete this file once every section below is done (or moved elsewhere) and reviewed. Mark finished sections [done]; don't remove them.

# Tests for the unsaved-text script

## Context

`src/resources/js/unsaved-text.js` (added in 1.2.0) keeps a post's title and body in localStorage until the server has saved them. The rules are in `docs/spec.md`, section Drafts ("Unsaved title and body text..."). `src/tests/Feature/UnsavedTextTest.php` checks only the server side: the form's keys, and that `text-saved` and `logged-out` are dispatched at the right moments. Nothing runs the script itself, so a bug that loses or overwrites an author's text would pass CI.

The repo has no JavaScript test tooling. `src/package.json` has only `build` and `dev`. CI already runs `npm ci` with Node 24 in the `test` job of `.github/workflows/ci.yml`.

Do section 1 before section 2. Section 3 is optional.

## [done] 1. Add a JavaScript test runner

**Why:** There is no way to run a test against the script today.

**Where:** `src/package.json`, `src/package-lock.json`, `.github/workflows/ci.yml` (`test` job, after "Build assets"), `README.md` (where the PHP test command is), a new `src/tests/js/` folder.

**Proposed approach:** Add Vitest with jsdom as dev dependencies and a `test` script that runs once and exits. Vitest fits because the project already uses Vite. Use a separate Vitest config, so the Laravel Vite plugin is not loaded in tests. Run it in CI as a step of the `test` job.

**Door:** Two-way.

**Risks / open questions:**
- Check that the Vitest version supports the installed Vite 8.
- New dev dependencies must not reach the prod image. Check how the `Dockerfile` installs npm packages.

**Suggested scope:** In: the runner, one passing test, the CI step, one README line. Out: linting, coverage reports, tests for other scripts.

**Verify:** `npm test` in `src/`, and `npm run build` still works.

## [done] 2. Test the script's rules

**Why:** The rules protect an author's writing, and several depend on timing or on a second tab.

**Where:** `src/resources/js/unsaved-text.js`, a new `src/tests/js/unsaved-text.test.js`.

**Proposed approach:** Import the script, call `window.unsavedText(user, post)` and put stand-ins for `$wire`, `$refs` and `$event` on the returned object. Use fake timers. The script sweeps old entries and adds window listeners when it is imported, so reset modules, listeners and localStorage for each test. No change to the script should be needed.

**Cases to cover:**
- Keeping text:
  - Typing stores the title and body after one second, not before, and only once for a burst of typing.
  - `pagehide` and `destroy()` store the last words without waiting.
  - Text typed back to what the server had removes the entry. Outer spaces and `\r\n` line endings alone do not count as a change.
- Offering text:
  - Stored text that differs from the form is offered on open. Identical text is not.
  - While an offer is open, typing does not overwrite the stored text.
  - Text stored by another tab is offered, not overwritten.
  - Text this form stored itself is not offered back.
- Restore and Discard:
  - Restore fills the title and body, clears the offer and moves focus to the title.
  - Discard removes the stored text, then keeps what was typed while the offer was open.
- Clearing:
  - `text-saved` removes only the entry for that user and post, including when the form is already gone.
  - A pending save timer does not write the text back after `text-saved` or `logged-out`.
  - `logged-out` removes all of that user's entries and no one else's. Include users 1 and 12, whose keys start alike.
  - Entries older than 30 days, broken JSON and entries with missing fields are removed on load. Other localStorage keys are left alone.
- Storage problems: when localStorage throws on read or write (blocked or full), nothing breaks and typing still works.

**Door:** Two-way.

**Risks / open questions:** The stand-ins for Livewire and Alpine can drift from the real ones. Section 3 covers that. If a case fails because the script is wrong, stop and ask before changing the script.

**Suggested scope:** In: the script's own behavior. Out: the Blade prompt's markup and wording.

**Verify:** `npm test` in `src/`. Break one rule on purpose, such as the one-second delay, to check that a test fails.

## 3. Optional: one real browser test

**Why:** Only a real browser shows that the script, Alpine, Livewire and the Blade prompt work together, for example that Restore reaches the server's copy of the form.

**Where:** `src/resources/views/livewire/compose-post.blade.php`, `src/resources/views/livewire/post-editor.blade.php`, `src/resources/views/components/unsaved-text-prompt.blade.php`.

**Proposed approach:** One Playwright or Laravel Dusk test in Chromium: sign in, open New post, type, reload, reopen, choose Restore, publish, reload, and check that nothing is offered. A second one: type, log out, sign in again, and check that nothing is offered.

**Door:** Two-way.

**Risks / open questions:**
- Is this worth a slower CI run and a browser download? Decide after section 2.
- It needs a running app and database. `scripts/tests/compose_smoke.sh` already starts a disposable one, but with the prod image, which has no test tooling.

**Suggested scope:** In: those two flows. Out: other pages, other browsers.

**Verify:** The new browser test command, run locally and in CI.
