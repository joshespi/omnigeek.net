<?php

namespace App\Observers;

use App\Http\Controllers\FeedController;
use App\Http\Controllers\SitemapController;
use App\Models\Post;
use App\Support\NavigationData;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;
use Illuminate\Support\Facades\Cache;

// After commit: clearing earlier would let another request cache the old data again.
class PostObserver implements ShouldHandleEventsAfterCommit
{
    // Cheap to invalidate eagerly rather than wait out the sitemap/RSS cache
    // window — a freshly published or deleted post should show up right away.
    public function saved(Post $post): void
    {
        // Nothing public shows a draft, and a live post never becomes one again.
        if ($post->is_draft) {
            return;
        }

        $this->forgetPublicCaches();
    }

    public function deleted(Post $post): void
    {
        $this->forgetPublicCaches();
    }

    protected function forgetPublicCaches(): void
    {
        Cache::forget(SitemapController::CACHE_KEY);
        Cache::forget(FeedController::CACHE_KEY);
        NavigationData::flush();
    }
}
