<?php

namespace App\Models;

use App\Models\Concerns\HasSlug;
use App\Support\Markdown;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

class Series extends Model
{
    use HasFactory;
    use HasSlug;

    protected $table = 'series';

    protected $fillable = ['name', 'slug', 'description', 'cover_path'];

    // Drop the cover file once the row no longer points at it: after a replace or
    // remove is saved, and after the series is deleted.
    protected static function booted(): void
    {
        static::updated(function (Series $series) {
            if ($series->wasChanged('cover_path')) {
                $series->deleteCoverFile($series->getOriginal('cover_path'));
            }
        });

        static::deleted(fn (Series $series) => $series->deleteCoverFile($series->cover_path));
    }

    private function deleteCoverFile(?string $path): void
    {
        if ($path) {
            Storage::disk('public')->delete($path);
        }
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
        return $query->whereHas('posts', fn ($q) => $q->published())->orderBy('name');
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
