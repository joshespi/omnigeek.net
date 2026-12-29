<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Post;
use App\Models\Series;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Response;

class FeedController extends Controller
{
    public const CACHE_KEY = 'feed.rss';

    public function __invoke(): Response
    {
        return $this->rss(self::CACHE_KEY, config('app.name'), route('home'), route('feed'), Post::query());
    }

    // The category and series feeds are not flushed by PostObserver; they just expire.
    // Keyed by id, so no user text ends up in a cache key.
    public function category(Category $category): Response
    {
        return $this->rss(
            self::CACHE_KEY.'.category.'.$category->id,
            $category->name.' — '.config('app.name'),
            route('categories.show', $category),
            route('categories.feed', $category),
            $category->posts(),
        );
    }

    public function series(Series $series): Response
    {
        return $this->rss(
            self::CACHE_KEY.'.series.'.$series->id,
            $series->name.' — '.config('app.name'),
            route('series.show', $series),
            route('series.feed', $series),
            // Not postsInOrder(): feed readers expect newest first, not reading order.
            $series->posts(),
        );
    }

    // $posts keeps the default main-feed scope — memes are opt-in/NSFW-gated and don't
    // belong pushed into a reader or inbox.
    private function rss(string $cacheKey, string $title, string $link, string $selfUrl, Builder|Relation $posts): Response
    {
        return $this->cachedXmlResponse($cacheKey, now()->addMinutes(15), 'feed', fn () => [
            'title' => $title,
            'link' => $link,
            'selfUrl' => $selfUrl,
            // Only the relations feed.blade.php actually reads — tags/media/series
            // would be wasted eager-loading here.
            'posts' => $posts->with('user', 'categories')
                ->published()
                ->latestForFeed()
                ->limit(30)
                ->get(),
        ], 'application/rss+xml; charset=UTF-8');
    }
}
