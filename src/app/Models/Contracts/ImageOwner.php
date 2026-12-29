<?php

namespace App\Models\Contracts;

use Illuminate\Database\Eloquent\Builder;

/**
 * A model with one stored image and smaller copies of it. HasImageVariants does the work;
 * the model names its folder and columns.
 */
interface ImageOwner
{
    public function imageDirectory(): string;

    public function imageColumn(): string;

    public function variantsColumn(): string;

    /** The stored file, or null when there is none. */
    public function imagePath(): ?string;

    /** Whether the stored file is an image to make copies of, not a video. */
    public function hasCopyableImage(): bool;

    /** The rows whose copies have not been made yet. */
    public function scopeAwaitingCopies(Builder $query): Builder;
}
