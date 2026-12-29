> Delete this file once every section below is done (or moved elsewhere) and reviewed. Mark finished sections [done]; don't remove them.

# Post save mode and the animated GIF check

## Context

Found while reviewing 1.2.0. Nothing here is broken; both items make the code easier to follow. Paths are relative to `src/`. The sections are independent. Run the tests with `docker compose exec app php artisan test` after rebuilding the dev image, and lint with `vendor/bin/pint --test`.

## 1. Name the ways a post can be saved

**Why:** `PostForm::save()` takes `?bool $draft`, where true saves a draft, false publishes and null keeps the post as it is. Only a comment says so. It is then turned into two more booleans, `$wasDraft` and `$isDraft`, that travel together into `persist()`.

**Where:** `app/Livewire/Forms/PostForm.php` (`save()`, `persist()`, `publishDate()`), `app/Livewire/ComposePost.php` (`save()`, `saveDraft()`), `app/Livewire/PostEditor.php` (`store()`), and the admin posts component that calls `PostForm::save()`.

**Proposed approach:** Add an enum in `app/Enums` with three cases, for example `SaveDraft`, `Publish` and `Keep`, and pass it instead of the nullable boolean. Let the enum answer whether the result is a draft, given the existing post.

**Door:** Two-way.

**Risks / open questions:** The choice must keep coming from the server-side action, never from a client-writable property. The check for a stale tab (saving a draft over a published post) must stay. `tests/Feature/DraftTest.php` covers both.

**Suggested scope:** In: the files above. Out: the validation rules, the publish date rules.

## 2. Move the animated GIF check to its own class

**Why:** `ImageProcessor` holds encoding, storage, memory limits and a parser for GIF blocks. The parser is self-contained and unrelated to the rest.

**Where:** `app/Support/ImageProcessor.php` (`isAnimatedGif()`, `skipGifColorTable()`), and its callers in `ImageProcessor::storeForPost()` and `app/Support/ImageVariants.php`.

**Proposed approach:** Move both methods to a small class in `app/Support`, with one public method that takes a file path. Move their tests with them.

**Door:** Two-way.

**Risks / open questions:** None known.

**Suggested scope:** In: the move. Out: any change to how GIFs are detected, decoded or stored.
