<?php

namespace App\Models;

use App\Models\Concerns\HasImageVariants;
use App\Models\Concerns\HasPublishedPosts;
use App\Models\Concerns\HasSlug;
use App\Models\Contracts\ImageOwner;
use App\Support\ImageVariants;
use App\Support\Markdown;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

class Series extends Model implements ImageOwner
{
    use HasFactory;
    use HasImageVariants;
    use HasPublishedPosts;
    use HasSlug;

    public const COVER_DIRECTORY = 'series';

    protected $table = 'series';

    protected $fillable = ['name', 'slug', 'description', 'cover_path'];

    protected $casts = ['cover_variants' => 'array'];

    // Reload a series under a row lock. Call inside a transaction.
    public static function lockedOrFail(int $id): self
    {
        return static::whereKey($id)->lockForUpdate()->firstOrFail();
    }

    // The cover path to save: a new upload wins over "remove", otherwise keep the current one.
    public function nextCoverPath(?string $newPath, bool $remove): ?string
    {
        return $newPath ?? ($remove ? null : $this->cover_path);
    }

    // Drop a freshly stored upload that never made it onto a row.
    public static function discardUnsavedCover(?string $path): void
    {
        ImageVariants::deleteImage(self::COVER_DIRECTORY, $path);
    }

    public function imageDirectory(): string
    {
        return self::COVER_DIRECTORY;
    }

    public function imageColumn(): string
    {
        return 'cover_path';
    }

    public function variantsColumn(): string
    {
        return 'cover_variants';
    }

    public function hasCopyableImage(): bool
    {
        return $this->cover_path !== null;
    }

    public function scopeAwaitingCopies(Builder $query): Builder
    {
        return $query->whereNotNull('cover_path')->whereNull('cover_variants');
    }

    // The slug is set once, from the first name. Renaming must not move the URL or
    // orphan subscriptions, which store series by slug.
    protected function slugSource(): string
    {
        return $this->slug ?: $this->name;
    }

    public function posts(): HasMany
    {
        return $this->hasMany(Post::class);
    }

    // Series with something published to read, by name.
    public function scopeListed(Builder $query): Builder
    {
        return $query->hasPublishedPosts()->orderBy('name');
    }

    // The introduction as plain text, cut to $limit characters.
    public function excerpt(int $limit): string
    {
        return $this->description ? str(Markdown::plain($this->description))->limit($limit)->toString() : '';
    }

    public function coverUrl(): ?string
    {
        return $this->cover_path ? Storage::disk('public')->url($this->cover_path) : null;
    }

    // Posts in reading order: by part number, unnumbered last, then by date.
    public function postsInOrder(): HasMany
    {
        return $this->posts()
            ->orderByRaw('series_part IS NULL, series_part')
            ->orderByRaw('COALESCE(published_at, created_at)');
    }

    // Resolve a series by its display name, creating it if new. Series are shared,
    // so two authors typing the same name land on the same series.
    public static function firstByName(string $name): self
    {
        return static::firstOrCreateByName(trim($name));
    }
}
