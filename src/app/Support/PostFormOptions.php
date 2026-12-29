<?php

namespace App\Support;

use App\Models\Category;
use App\Models\Series;
use App\Models\Tag;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class PostFormOptions
{
    /**
     * The category/tag/series option sets shared by the compose and edit post forms.
     *
     * @return array{categories: Collection, tagHints: Collection, seriesHints: Collection}
     */
    public static function forRender(): array
    {
        return [
            'categories' => Category::orderBy('name')->get(),
            'tagHints' => self::visibleNames(Tag::query()),
            'seriesHints' => self::visibleNames(Series::query()),
        ];
    }

    /**
     * The same sets, empty, for a form that isn't open yet.
     *
     * @return array{categories: Collection, tagHints: Collection, seriesHints: Collection}
     */
    public static function none(): array
    {
        return ['categories' => collect(), 'tagHints' => collect(), 'seriesHints' => collect()];
    }

    // Names on published posts or the author's own. A name used only in someone else's
    // draft or scheduled post would give it away.
    private static function visibleNames(Builder $query): Collection
    {
        return $query
            ->whereHas('posts', fn (Builder $posts) => $posts->anyFeed()->where(
                fn (Builder $q) => $q->published()->orWhere('user_id', auth()->id())
            ))
            ->orderBy('name')
            ->pluck('name');
    }
}
