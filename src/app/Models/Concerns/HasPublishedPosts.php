<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;

/**
 * For models with a posts() relation. Public lists use these instead of has('posts') and
 * withCount('posts'), which would reveal a name used only on drafts or scheduled posts.
 */
trait HasPublishedPosts
{
    public function scopeHasPublishedPosts(Builder $query): Builder
    {
        return $query->whereHas('posts', fn (Builder $posts) => $posts->published());
    }

    /** Sets posts_count, like withCount('posts'). */
    public function scopeWithPublishedPostsCount(Builder $query): Builder
    {
        return $query->withCount(['posts' => fn (Builder $posts) => $posts->published()]);
    }
}
