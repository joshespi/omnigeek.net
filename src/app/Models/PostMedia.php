<?php

namespace App\Models;

use App\Models\Concerns\HasImageVariants;
use App\Models\Contracts\ImageOwner;
use App\Support\ImageProcessor;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

// Delete rows through the model, never by query or database cascade: HasImageVariants
// deletes the stored file, video or image, from the model's events.
class PostMedia extends Model implements ImageOwner
{
    use HasImageVariants;

    protected $fillable = ['post_id', 'path', 'type', 'caption', 'sort_order'];

    protected $casts = ['variants' => 'array'];

    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class);
    }

    public function imageDirectory(): string
    {
        return ImageProcessor::POST_DIRECTORY;
    }

    public function imageColumn(): string
    {
        return 'path';
    }

    public function variantsColumn(): string
    {
        return 'variants';
    }

    public function hasCopyableImage(): bool
    {
        return $this->type === 'image';
    }

    public function scopeAwaitingCopies(Builder $query): Builder
    {
        return $query->where('type', 'image')->whereNull('variants');
    }

    public function url(): string
    {
        return Storage::disk('public')->url($this->path);
    }

    public function isVideo(): bool
    {
        return $this->type === 'video';
    }
}
