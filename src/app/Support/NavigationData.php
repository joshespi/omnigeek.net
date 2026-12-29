<?php

namespace App\Support;

use App\Models\Category;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * The lists behind the nav menus and the category chips, read on every page load
 * (memoized, so repeat reads within a request skip the cache store).
 * Flushed when a category, tag, user or post is saved or deleted; geeks and tags also
 * expire after a few minutes, because attaching a tag to a post fires no model event.
 *
 * Only plain attribute arrays are cached: config/cache.php disallows unserializing
 * objects, so models are hydrated back from the arrays on read.
 */
class NavigationData
{
    private const CATEGORIES = 'nav:categories';

    private const GEEKS = 'nav:geeks';

    private const TAGS = 'nav:tags';

    private const TTL_MINUTES = 5;

    public static function categories(): Collection
    {
        return Category::hydrate(Cache::memo()->rememberForever(self::CATEGORIES,
            fn () => self::rows(Category::orderBy('name')->get(['slug', 'name']))));
    }

    public static function geeks(): Collection
    {
        return User::hydrate(Cache::memo()->remember(self::GEEKS, now()->addMinutes(self::TTL_MINUTES),
            fn () => self::rows(User::hasPublishedPosts()->orderBy('name')->get(['id', 'name', 'avatar_path']))));
    }

    public static function tags(): Collection
    {
        return Tag::hydrate(Cache::memo()->remember(self::TAGS, now()->addMinutes(self::TTL_MINUTES),
            fn () => self::rows(Tag::hasPublishedPosts()
                ->withPublishedPostsCount()
                ->orderByDesc('posts_count')->limit(10)->get(['slug', 'name']))));
    }

    // After commit: clearing earlier would let another request cache the old data again.
    public static function flush(): void
    {
        DB::afterCommit(function () {
            foreach ([self::CATEGORIES, self::GEEKS, self::TAGS] as $key) {
                Cache::memo()->forget($key);
            }
        });
    }

    /** @return list<array<string, mixed>> */
    private static function rows(EloquentCollection $models): array
    {
        return $models->map(fn (Model $model) => $model->getAttributes())->all();
    }
}
