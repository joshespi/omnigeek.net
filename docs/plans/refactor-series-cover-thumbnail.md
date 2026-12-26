> Delete this file once every section below is done (or moved elsewhere). Remove a section as soon as it's completed.

# Small cover variant for the series banner

**Why:** The series banner on post pages draws the cover at 96x56 CSS px (112x64 from the `sm` breakpoint) but downloads the full stored cover, which can be 1600 px wide. Every view of a post in a series with a cover pays for that, above the title.

**Where**

- `src/resources/views/components/series-banner.blade.php`: renders `$series->coverUrl()`. Used by `src/resources/views/livewire/show-post.blade.php` and `src/resources/views/partials/post-series.blade.php`.
- `src/app/Livewire/AdminSeries.php`: stores the cover with `ImageProcessor::compress(..., 'series', 1600, requireWrite: true)` and discards it if the save fails.
- `src/app/Models/Series.php`: `coverUrl()`, `discardUnsavedCover()`, and the `updated`/`deleted` hooks that delete retired cover files after commit.
- `src/app/Support/ImageProcessor.php`: `compressTo()` writes to a given path, but has no `requireWrite` option.
- `src/resources/views/livewire/admin-series.blade.php`: its list also shows covers as 96x56 thumbnails.

**Proposed approach:** On upload, also write a variant about 320 px wide at a path derived from the cover path, such as `series/<name>-thumb.<ext>`, so no migration is needed. Add `Series::coverThumbUrl()`, falling back to `coverUrl()` when there is no variant. Delete the variant wherever the cover is deleted or discarded. Backfill existing covers with an artisan command.

**Door:** One-way.

- **Hits:** cover upload, replace, remove and delete for every series, plus files on the public disk.
- **Worst case:** broken thumbnails on post pages, or orphaned files in `series/`. Broken images are visible; orphans are silent.
- **Way back:** revert the code, then delete the variant files by hand. Original covers are untouched.
- **Make it two-way:** keep the original and always fall back to it, and do the backfill as a separate step.

**Risks / open questions**

- Checking whether the variant exists costs a disk call per render. A nullable `cover_thumb_path` column avoids that but needs a migration. Which is preferred?
- If the variant fails to write, should the cover save be refused, or continue with the fallback?

**Suggested scope:** In: variant creation, URL helper, cleanup, backfill, the banner, the admin list, tests (`src/tests/Feature/SeriesPagesTest.php` holds the cover tests), and the cover rules in `docs/spec.md`. Out: post media, avatars, the series page hero and the series index.
