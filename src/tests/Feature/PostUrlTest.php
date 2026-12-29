<?php

namespace Tests\Feature;

use App\Enums\Feed;
use App\Livewire\AdminPosts;
use App\Livewire\Feed as FeedPage;
use App\Livewire\MemeFeed;
use App\Livewire\ShowPost;
use App\Models\Post;
use App\Models\Series;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PostUrlTest extends TestCase
{
    use RefreshDatabase;

    private function titled(array $attributes = []): Post
    {
        return Post::factory()->create(['title' => 'My Title', ...$attributes]);
    }

    public function test_links_carry_the_title_and_open_without_a_redirect(): void
    {
        $post = $this->titled();
        $url = url("/post/{$post->id}-my-title");

        $this->assertSame($url, route('posts.show', $post));
        $this->get($url)
            ->assertOk()
            ->assertSee('<meta property="og:url"         content="'.$url.'"', false)
            ->assertSee('<link rel="canonical" href="'.$url.'"', false)
            ->assertSee(json_encode(['@type' => 'WebPage', '@id' => $url]), false);
        $this->assertSame(1, $post->fresh()->view_count);
    }

    public static function staleEndings(): array
    {
        return [
            'old link' => [''],
            'wrong title' => ['-something-else'],
            'bare dash' => ['-'],
            'uppercase' => ['-My-Title'],
            'encoded text' => ['-caf%C3%A9%20%3Cb%3E'],
        ];
    }

    #[DataProvider('staleEndings')]
    public function test_any_other_ending_redirects_once_without_counting_a_view(string $ending): void
    {
        $post = $this->titled();

        $response = $this->get("/post/{$post->id}{$ending}")
            ->assertStatus(301)
            ->assertRedirect(route('posts.show', $post));

        $this->assertStringContainsString('no-cache', $response->headers->get('Cache-Control'));
        $this->assertSame(0, $post->fresh()->view_count);

        $this->get($response->headers->get('Location'))->assertOk();
        $this->assertSame(1, $post->fresh()->view_count);
    }

    public function test_the_redirect_keeps_the_query_string(): void
    {
        $post = $this->titled();

        $this->get("/post/{$post->id}?utm_source=mail&x=a%20b")
            ->assertStatus(301)
            ->assertRedirect(route('posts.show', $post).'?utm_source=mail&x=a%20b');
    }

    public function test_a_percent_encoded_current_url_does_not_loop(): void
    {
        $post = $this->titled();

        $this->get("/post/{$post->id}%2Dmy%2Dt%69tle")->assertOk();
    }

    public function test_untitled_and_unsluggable_posts_use_the_bare_id(): void
    {
        foreach ([null, '', '🎉🎉'] as $title) {
            $post = $this->titled(['title' => $title]);

            $this->assertSame(url("/post/{$post->id}"), route('posts.show', $post));
            $this->get("/post/{$post->id}")->assertOk();
            $this->get("/post/{$post->id}-my-title")->assertStatus(301)->assertRedirect("/post/{$post->id}");
        }
    }

    public function test_a_long_title_is_capped_and_still_opens(): void
    {
        // The cap lands on a dash, which must not be left dangling.
        $post = $this->titled(['title' => str_repeat('a', 79).' '.str_repeat('b', 100)]);

        $this->assertSame($post->id.'-'.str_repeat('a', 79), $post->getRouteKey());
        $this->get(route('posts.show', $post))->assertOk();
    }

    public function test_memes_get_the_same_urls(): void
    {
        $meme = $this->titled(['feed' => Feed::Memes]);

        $this->get("/post/{$meme->id}")->assertStatus(301)->assertRedirect("/post/{$meme->id}-my-title");
        $this->get("/post/{$meme->id}-my-title")->assertOk();
    }

    public function test_a_scheduled_post_is_a_404_that_does_not_leak_its_title(): void
    {
        $post = $this->titled(['published_at' => now()->addDay()]);

        foreach (['', '-wrong', '-my-title'] as $ending) {
            $response = $this->get("/post/{$post->id}{$ending}")
                ->assertNotFound()
                ->assertHeaderMissing('Location')
                ->assertDontSee('My Title');

            if ($ending !== '-my-title') {
                $response->assertDontSee('my-title');
            }
        }

        $this->actingAs($post->user)->get("/post/{$post->id}")->assertStatus(301);
    }

    public function test_malformed_and_oversized_ids_are_404s(): void
    {
        $post = $this->titled();

        foreach (["{$post->id}abc", "{$post->id}.5", "{$post->id}%0A", "-{$post->id}", 'my-title', str_repeat('9', 40), str_repeat('9', 40).'-my-title'] as $key) {
            $this->get("/post/{$key}")->assertNotFound();
        }
    }

    public function test_a_post_loaded_without_its_title_still_links(): void
    {
        $post = $this->titled();

        $this->assertSame(url("/post/{$post->id}"), route('posts.show', Post::select('id')->find($post->id)));
    }

    public function test_series_navigation_and_sitemap_link_straight_to_the_current_url(): void
    {
        $series = Series::create(['name' => 'A series']);
        $first = $this->titled(['series_id' => $series->id, 'series_part' => 1]);
        $second = $this->titled(['title' => 'Second Part', 'series_id' => $series->id, 'series_part' => 2]);

        $this->get(route('posts.show', $first))->assertSee("/post/{$second->id}-second-part", false);
        $this->get(route('sitemap'))->assertSee('<loc>'.url("/post/{$first->id}-my-title").'</loc>', false);
    }

    public function test_the_rss_link_is_new_but_the_guid_is_unchanged(): void
    {
        $post = $this->titled();

        $this->get(route('feed'))
            ->assertSee('<link>'.url("/post/{$post->id}-my-title").'</link>', false)
            ->assertSee('<guid isPermaLink="false">'.url("/post/{$post->id}").'</guid>', false);
    }

    public function test_retitling_an_open_page_does_not_redirect_it(): void
    {
        $post = $this->titled();
        $page = Livewire::actingAs($post->user)->test(ShowPost::class, ['post' => $post]);

        $post->update(['title' => 'Renamed']);

        $page->dispatch('post-edited')->assertOk()->assertNoRedirect();
        $this->get("/post/{$post->id}-my-title")->assertStatus(301)->assertRedirect("/post/{$post->id}-renamed");
    }

    public function test_actions_still_resolve_a_titled_post_by_its_id(): void
    {
        $admin = User::factory()->admin()->create();
        $post = $this->titled();
        $meme = $this->titled(['feed' => Feed::Memes]);

        Livewire::actingAs($admin)->test(AdminPosts::class)->call('edit', $post->id)->assertSet('editingId', $post->id);
        Livewire::actingAs($admin)->test(ShowPost::class, ['post' => $post])->call('moveToOtherFeed', $post->id);
        $this->assertSame(Feed::Memes, $post->refresh()->feed);

        Livewire::actingAs($admin)->test(MemeFeed::class)->call('deletePost', $meme->id);
        $this->assertModelMissing($meme);

        $post->update(['feed' => Feed::Main]);
        Livewire::actingAs($admin)->test(FeedPage::class)->call('deletePost', $post->id);
        $this->assertModelMissing($post);
    }
}
