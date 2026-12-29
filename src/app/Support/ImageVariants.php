<?php

namespace App\Support;

use App\Jobs\GenerateImageVariants;
use App\Models\Contracts\ImageOwner;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\UnableToWriteFile;
use RuntimeException;
use Throwable;

/**
 * Makes and deletes the smaller WebP copies of post images and series covers.
 *
 * File names follow from the original's name, so every copy can be found and deleted
 * without knowing whether the row's map was ever written.
 */
class ImageVariants
{
    public const WIDTHS = [480, 960, 1600];

    // A rough figure for photos as WebP; used only for estimates.
    private const BYTES_PER_PIXEL = 0.25;

    /** Queue the copies once the row is committed. Never fails the save that asked for them. */
    public static function queue(Model&ImageOwner $owner): void
    {
        DB::afterCommit(function () use ($owner) {
            try {
                app(Dispatcher::class)->dispatch(new GenerateImageVariants($owner));
            } catch (Throwable $e) {
                report($e);
            }
        });
    }

    /**
     * Make the copies and save their map on the row.
     *
     * @return bool false when there was nothing to do: already made, or the image was
     *              deleted or replaced in the meantime
     */
    public static function generate(Model&ImageOwner $owner): bool
    {
        $path = $owner->imagePath();
        $row = self::row($owner);

        if ($path === null || ! self::isPending($owner, $row, $path)) {
            return false;
        }

        if (! OwnedFile::isOwned($owner->imageDirectory(), $path)) {
            throw new RuntimeException("Not one of our image paths: {$path}");
        }

        $saved = false;

        try {
            $variants = self::write($path);

            // Lock the row so a delete or replace lands either before this (the check
            // fails and the copies go) or after it (that change deletes the copies).
            $saved = DB::transaction(function () use ($owner, $path, $variants): bool {
                if (! self::isPending($owner, self::row($owner, lock: true), $path)) {
                    return false;
                }

                foreach ($variants as $file) {
                    if (! Storage::disk('public')->exists($file)) {
                        throw new RuntimeException("Image copy disappeared: {$file}");
                    }
                }

                // Query builder: no updated_at bump (sitemap lastmod) and no model events.
                self::query($owner)->update([$owner->variantsColumn() => json_encode((object) $variants)]);

                return true;
            });
        } finally {
            if (! $saved) {
                self::deleteUnlessInUse($owner, $path);
            }
        }

        return $saved;
    }

    /** Pages keep using the original, so a failed copy is only logged. */
    public static function logFailure(Model&ImageOwner $owner, Throwable $e): void
    {
        Log::warning('Could not make smaller image copies.', [
            'type' => $owner->getTable(),
            'id' => $owner->getKey(),
            'error' => $e->getMessage(),
        ]);
    }

    /** Estimated size in bytes of the copies of one image, or null if it can't be read. */
    public static function estimate(string $path): ?int
    {
        $file = Storage::disk('public')->path($path);
        $size = ImageProcessor::displaySize($file);

        if ($size === null) {
            return null;
        }

        [$width, $height] = $size;

        return (int) array_sum(array_map(
            fn (int $w) => $w * $w * $height / $width * self::BYTES_PER_PIXEL,
            self::plan($file, $width, $height),
        ));
    }

    /**
     * The files in the row's map. Reads the row, not the model: the job may have finished
     * since the model was loaded.
     *
     * @return array<string>
     */
    public static function recordedFiles(Model&ImageOwner $owner): array
    {
        return self::filesIn($owner, self::row($owner));
    }

    /**
     * Empty the row's map and return the files it listed.
     *
     * @return array<string>
     */
    public static function clearMap(Model&ImageOwner $owner): array
    {
        $row = self::row($owner);

        // New code runs briefly before the migration that adds the column.
        if ($row !== null && property_exists($row, $owner->variantsColumn())) {
            self::query($owner)->update([$owner->variantsColumn() => null]);
        }

        return self::filesIn($owner, $row);
    }

    /**
     * Delete an original and its copies. A file that can't be deleted is only logged.
     *
     * @param  array<string>  $recorded  paths from the row's map, in case WIDTHS changed since
     */
    public static function deleteImage(string $directory, ?string $path, array $recorded = []): void
    {
        if (OwnedFile::isOwned($directory, $path)) {
            self::deleteFiles($directory, [$path, ...self::copiesOf($path, $recorded)]);
        }
    }

    public static function isCopyOf(string $path, mixed $file): bool
    {
        return is_string($file) && str_starts_with($file, self::stem($path).'-');
    }

    /** @return array<string> */
    private static function filesIn(Model&ImageOwner $owner, ?object $row): array
    {
        return array_values((array) json_decode($row?->{$owner->variantsColumn()} ?? '[]', true));
    }

    /**
     * @param  array<string>  $recorded
     * @return array<string>
     */
    private static function copiesOf(string $path, array $recorded = []): array
    {
        return array_unique([
            ...array_map(fn (int $width) => self::pathFor($path, $width), self::WIDTHS),
            ...array_filter($recorded, fn ($file) => self::isCopyOf($path, $file)),
        ]);
    }

    /** @param  array<string>  $files */
    private static function deleteFiles(string $directory, array $files): void
    {
        foreach ($files as $file) {
            // One failure must not keep the other files.
            OwnedFile::deleteOrLog($directory, $file);
        }
    }

    /** @return array<int, string> width => path */
    private static function write(string $path): array
    {
        $disk = Storage::disk('public');
        $file = $disk->path($path);
        $size = ImageProcessor::displaySize($file);

        if ($size === null || $size[0] * $size[1] > ImageProcessor::MAX_PIXELS) {
            throw new RuntimeException("Image is unreadable or too large: {$path}");
        }

        $plan = self::plan($file, ...$size);

        if ($plan === []) {
            return [];
        }

        $variants = [];

        foreach (ImageProcessor::webpCopies($file, $plan) as $slot => $webp) {
            $copy = self::pathFor($path, $slot);

            if (! $disk->put($copy, $webp)) {
                throw UnableToWriteFile::atLocation($copy);
            }

            $variants[$plan[$slot]] = $copy;
        }

        // The original is the largest choice in a srcset, unless there is a copy of the same
        // width or it would bring the animation back.
        if (! ImageProcessor::isAnimatedGif($file)) {
            $variants[$size[0]] ??= $path;
        }

        ksort($variants);

        return $variants;
    }

    /**
     * Which copies to make, as {width in the file name: real width}. They only differ
     * for a small animated GIF, whose still copy keeps the GIF's own width.
     *
     * @return array<int, int>
     */
    private static function plan(string $file, int $originalWidth, int $originalHeight): array
    {
        // A copy as wide as the original is worth it only when that isn't WebP already.
        $isWebp = pathinfo($file, PATHINFO_EXTENSION) === 'webp';
        $widths = array_filter(
            self::WIDTHS,
            fn (int $width) => $width < $originalWidth || ($width === $originalWidth && ! $isWebp),
        );

        $plan = $widths === [] && ImageProcessor::isAnimatedGif($file)
            ? [self::WIDTHS[0] => $originalWidth]
            : array_combine($widths, $widths);

        // One copy too tall to encode would fail them all.
        return array_filter($plan, fn (int $width) => ceil($width * $originalHeight / $originalWidth) <= ImageProcessor::WEBP_MAX_SIDE);
    }

    /** Another run may have finished the same image first; its files share our names. */
    private static function deleteUnlessInUse(Model&ImageOwner $owner, string $path): void
    {
        DB::transaction(function () use ($owner, $path) {
            $row = self::row($owner, lock: true);

            if ($row?->{$owner->imageColumn()} === $path && ! self::isPending($owner, $row, $path)) {
                return;
            }

            self::deleteFiles($owner->imageDirectory(), self::copiesOf($path));
        });
    }

    private static function isPending(Model&ImageOwner $owner, ?object $row, string $path): bool
    {
        return $row !== null
            && $row->{$owner->imageColumn()} === $path
            && $row->{$owner->variantsColumn()} === null;
    }

    private static function row(Model&ImageOwner $owner, bool $lock = false): ?object
    {
        return self::query($owner)->when($lock, fn ($q) => $q->lockForUpdate())->first();
    }

    private static function query(Model&ImageOwner $owner): Builder
    {
        return $owner->newQueryWithoutScopes()->whereKey($owner->getKey())->toBase();
    }

    private static function pathFor(string $path, int $width): string
    {
        return self::stem($path).'-'.$width.'.webp';
    }

    private static function stem(string $path): string
    {
        return dirname($path).'/'.pathinfo($path, PATHINFO_FILENAME);
    }
}
