<?php

namespace App\Models\Concerns;

use App\Support\ImageVariants;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * A model's stored file and the smaller copies of it: see App\Support\ImageVariants. The
 * map is written only there, so it is not fillable. The model implements ImageOwner.
 */
trait HasImageVariants
{
    /** @var array<string> read before the row is deleted */
    private array $recordedCopies = [];

    // Widest copy worth loading for a card. The full original adds weight, not detail.
    private const CARD_WIDTH = 960;

    // The one place that queues an image's copies, and that deletes an image and its copies,
    // on every path that adds, replaces or removes it. Bulk queries and database cascades skip these events.
    protected static function bootHasImageVariants(): void
    {
        static::created(fn (self $model) => $model->queueCopies());

        // The new path is on the row by now, so the job can no longer save copies of the old one.
        static::updated(function (self $model) {
            if ($model->wasChanged($model->imageColumn())) {
                $recorded = ImageVariants::clearMap($model);
                $model->{$model->variantsColumn()} = null;
                $model->deleteImageAfterCommit($model->getOriginal($model->imageColumn()), $recorded);
                $model->queueCopies();
            }
        });

        static::deleting(function (self $model) {
            $model->recordedCopies = ImageVariants::recordedFiles($model);
        });

        // Only after the row is gone, or the job could still save copies to it.
        static::deleted(fn (self $model) => $model->deleteImageAfterCommit($model->imagePath(), $model->recordedCopies));
    }

    /** The stored file (for post media, maybe a video), or null when there is none. */
    public function imagePath(): ?string
    {
        return $this->{$this->imageColumn()};
    }

    /** For cards: a still copy of an animated GIF, and nothing wider than a card needs. */
    public function cardSrcset(): ?string
    {
        return $this->srcset(array_filter(
            $this->imageVariants(),
            fn (int $width) => $width <= self::CARD_WIDTH,
            ARRAY_FILTER_USE_KEY,
        ));
    }

    /** For full-size display: null for an animated GIF, which has to stay animated. */
    public function fullSrcset(): ?string
    {
        // Uploads are stored as .gif only when they are animated; still ones become PNG.
        return str_ends_with((string) $this->imagePath(), '.gif') ? null : $this->srcset($this->imageVariants());
    }

    /** The smallest copy, for thumbnails; the original when there are no copies. */
    public function thumbUrl(): ?string
    {
        $path = collect($this->imageVariants())->sortKeys()->first() ?? $this->imagePath();

        return $path === null ? null : Storage::disk('public')->url($path);
    }

    /** @return array<int, string> width => path */
    private function imageVariants(): array
    {
        $path = $this->imagePath();
        $variants = $this->{$this->variantsColumn()};

        if ($path === null || ! is_array($variants)) {
            return [];
        }

        // A version of the site without this column can replace an image and leave the old map.
        return array_filter($variants, fn ($file) => $file === $path || ImageVariants::isCopyOf($path, $file));
    }

    /** @param  array<int, string>  $variants */
    private function srcset(array $variants): ?string
    {
        ksort($variants);

        return collect($variants)
            ->map(fn (string $path, int $width) => Storage::disk('public')->url($path).' '.$width.'w')
            ->implode(', ') ?: null;
    }

    private function queueCopies(): void
    {
        if ($this->hasCopyableImage()) {
            ImageVariants::queue($this);
        }
    }

    /**
     * Waits for the commit, so a rollback never leaves a row without its files.
     *
     * @param  array<string>  $recorded
     */
    private function deleteImageAfterCommit(?string $path, array $recorded): void
    {
        DB::afterCommit(fn () => ImageVariants::deleteImage($this->imageDirectory(), $path, $recorded));
    }
}
