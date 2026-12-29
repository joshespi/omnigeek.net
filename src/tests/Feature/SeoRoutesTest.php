<?php

namespace Tests\Feature;

use App\Enums\Feed;
use App\Http\Controllers\FeedController;
use App\Http\Controllers\SitemapController;
use App\Models\Category;
use App\Models\Post;
use App\Models\Tag;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SeoRoutesTest extends TestCase
{
    use RefreshDatabase;

    public function test_robots_txt_points_at_the_sitemap(): void
    {
        $response = $this->get('/robots.txt');

        $response->assertOk();
        $response->assertHeader('Content-Type', 'text/plain; charset=UTF-8');
        $response->assertSee(route('sitemap'));
    }

    public function test_sitemap_lists_published_posts_categories_and_tags(): void
    {
        $post = Post::factory()->create(['title' => 'Sitemap post']);
        $category = Category::create(['name' => 'Sitemap category']);
        $post->categories()->attach($category);
        $tag = Tag::fromText('sitemaptag')->first();
        $post->tags()->attach($tag);

        $response = $this->get(route('sitemap'));

        $response->assertOk();
        $response->assertHeader('Content-Type', 'text/xml; charset=UTF-8');
        $response->assertSee(route('posts.show', $post), false);
        $response->assertSee(route('categories.show', $category), false);
        $response->assertSee(route('tags.show', $tag), false);
    }

    public function test_sitemap_excludes_nsfw_memes(): void
    {
        $meme = Post::factory()->create(['feed' => Feed::Memes, 'nsfw' => true]);

        $response = $this->get(route('sitemap'));

        $response->assertOk();
        $response->assertDontSee(route('posts.show', $meme), false);
    }

    public function test_rss_feed_lists_published_posts(): void
    {
        $post = Post::factory()->create(['title' => 'Feed post', 'body' => 'Some **markdown** body.']);

        $response = $this->get(route('feed'));

        $response->assertOk();
        $response->assertHeader('Content-Type', 'application/rss+xml; charset=UTF-8');
        $response->assertSee('Feed post');
        $response->assertSee(route('posts.show', $post), false);
    }

    public function test_rss_feed_excludes_memes(): void
    {
        $meme = Post::factory()->create(['feed' => Feed::Memes, 'title' => 'A meme post']);

        $response = $this->get(route('feed'));

        $response->assertOk();
        $response->assertDontSee(route('posts.show', $meme), false);
    }

    public function test_saving_a_draft_keeps_the_public_caches_and_publishing_it_clears_them(): void
    {
        $draft = Post::factory()->draft()->create();
        $paths = ['/feed.xml', '/sitemap.xml'];
        $keys = [FeedController::CACHE_KEY, SitemapController::CACHE_KEY];

        foreach ($paths as $path) {
            $this->get($path)->assertOk();
        }

        $draft->update(['title' => 'Still secret']);

        foreach ($keys as $key) {
            $this->assertTrue(Cache::has($key), $key);
        }

        $draft->forceFill(['is_draft' => false])->save();

        foreach ($keys as $key) {
            $this->assertFalse(Cache::has($key), $key);
        }

        foreach ($paths as $path) {
            $this->get($path)->assertSee(route('posts.show', $draft));
        }
    }

    public function test_cached_feeds_and_sitemap_run_no_post_queries(): void
    {
        Post::factory()->create();

        foreach (['/feed.xml', '/sitemap.xml'] as $path) {
            $first = $this->get($path)->assertOk()->getContent();

            DB::enableQueryLog();
            $this->assertSame($first, $this->get($path)->getContent());
            $queries = array_column(DB::getQueryLog(), 'query');
            DB::disableQueryLog();
            DB::flushQueryLog();

            $this->assertSame([], array_values(array_filter($queries, fn (string $sql) => str_contains($sql, '"posts"'))));
        }
    }

    public function test_saving_a_post_clears_the_feed_only_once_committed(): void
    {
        $this->get('/feed.xml');

        DB::transaction(function () {
            Post::factory()->create(['title' => 'Just committed']);

            // Another request here would still read, and could cache, the old rows.
            $this->assertTrue(cache()->has(FeedController::CACHE_KEY));
        });

        $this->assertFalse(cache()->has(FeedController::CACHE_KEY));
        $this->get('/feed.xml')->assertSee('Just committed');
    }
}
