<?php

namespace Tests\Feature;

use App\Enums\Feed;
use App\Livewire\ComposePost;
use App\Livewire\PostEditor;
use App\Livewire\ShowPost;
use App\Models\Post;
use App\Models\Series;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class SeriesTest extends TestCase
{
    use RefreshDatabase;

    public function test_composing_with_a_series_name_creates_and_attaches_it(): void
    {
        Livewire::actingAs(User::factory()->create())
            ->test(ComposePost::class)
            ->set('form.body', 'Part one of my deep dive')
            ->set('form.series', 'Rust Deep Dive')
            ->set('form.seriesPart', 1)
            ->call('save');

        $post = Post::firstOrFail();

        $this->assertSame('Rust Deep Dive', $post->series->name);
        $this->assertSame(1, $post->series_part);
        $this->assertSame('rust-deep-dive', $post->series->slug);
    }

    public function test_two_authors_using_the_same_name_share_one_series(): void
    {
        foreach (['Alice', 'Bob'] as $name) {
            Livewire::actingAs(User::factory()->create(['name' => $name]))
                ->test(ComposePost::class)
                ->set('form.body', "Post by {$name}")
                ->set('form.series', 'Homelab Saga')
                ->call('save');
        }

        $this->assertSame(1, Series::count());
        $this->assertSame(2, Series::first()->posts()->count());
    }

    public function test_a_meme_post_never_gets_a_series(): void
    {
        Livewire::actingAs(User::factory()->create())
            ->test(ComposePost::class)
            ->set('form.body', 'a meme with a series name typed')
            ->set('form.series', 'Should Be Ignored')
            ->set('form.seriesPart', 3)
            ->set('form.toMemes', true)
            ->call('save');

        $post = Post::anyFeed()->firstOrFail();

        $this->assertNull($post->series_id);
        $this->assertNull($post->series_part);
        $this->assertSame(0, Series::count());
    }

    public function test_series_page_lists_published_posts_in_part_order(): void
    {
        $series = Series::factory()->create();
        Post::factory()->inSeries($series, 2)->create(['title' => 'Second']);
        Post::factory()->inSeries($series, 1)->create(['title' => 'First']);
        Post::factory()->inSeries($series, 3)->create([
            'title' => 'Unpublished',
            'published_at' => now()->addWeek(),
        ]);

        $html = $this->get(route('series.show', $series))
            ->assertOk()
            ->assertSee('First')
            ->assertSee('Second')
            ->assertDontSee('Unpublished')
            ->getContent();

        $this->assertLessThan(strpos($html, 'Second'), strpos($html, 'First'));
    }

    public function test_single_post_shows_its_position_and_neighbours(): void
    {
        $series = Series::factory()->create();
        $first = Post::factory()->inSeries($series, 1)->create(['title' => 'Intro']);
        $second = Post::factory()->inSeries($series, 2)->create(['title' => 'Middle']);
        $third = Post::factory()->inSeries($series, 3)->create(['title' => 'Finale']);

        Livewire::test(ShowPost::class, ['post' => $second])
            ->assertViewHas('series', function ($ctx) use ($first, $third) {
                return $ctx['position'] === 2
                    && $ctx['total'] === 3
                    && $ctx['prev']->is($first)
                    && $ctx['next']->is($third);
            })
            ->assertSee('Part 2 of 3')
            ->assertSee('Intro')   // prev label
            ->assertSee('Finale'); // next label
    }

    public function test_single_post_names_its_series_above_the_title(): void
    {
        $series = Series::factory()->create(['name' => 'Journal of Espi']);
        Post::factory()->inSeries($series, 1)->create(['title' => 'Intro']);
        $second = Post::factory()->inSeries($series, 7)->create(['title' => 'Middle']);

        Livewire::test(ShowPost::class, ['post' => $second])
            ->assertSeeInOrder(['href="'.route('series.show', $series).'"', 'Series · Part 2 of 2', 'Journal of Espi', '<h1', 'Middle'], false);
    }

    public function test_series_banner_shows_the_cover_only_when_the_series_has_one(): void
    {
        $series = Series::factory()->create(['cover_path' => 'series/cover.jpg']);
        $post = Post::factory()->inSeries($series, 1)->create();

        Livewire::test(ShowPost::class, ['post' => $post])
            ->assertSee('src="'.$series->coverUrl().'"', false);

        $series->update(['cover_path' => null]);

        Livewire::test(ShowPost::class, ['post' => $post->fresh()])
            ->assertSee('View series')
            ->assertDontSee('series/cover.jpg');
    }

    public function test_series_box_links_only_to_neighbours_that_exist(): void
    {
        $series = Series::factory()->create();
        $first = Post::factory()->inSeries($series, 1)->create();

        Livewire::test(ShowPost::class, ['post' => $first])
            ->assertDontSee('‹ Previous')
            ->assertDontSee('Next ›');

        $second = Post::factory()->inSeries($series, 2)->create();

        Livewire::test(ShowPost::class, ['post' => $first])
            ->assertDontSee('‹ Previous')
            ->assertSee('Next ›');

        Livewire::test(ShowPost::class, ['post' => $second])
            ->assertSee('‹ Previous')
            ->assertDontSee('Next ›');
    }

    public function test_a_post_outside_a_series_has_no_series_banner(): void
    {
        $post = Post::factory()->create(['title' => 'Standalone']);

        Livewire::test(ShowPost::class, ['post' => $post])
            ->assertViewHas('series', fn ($context) => $context === null)
            ->assertDontSee('View series')
            ->assertDontSee('Part 1 of');
    }

    public function test_the_home_feed_links_a_post_to_its_series_with_its_saved_part_number(): void
    {
        $series = Series::factory()->create(['name' => 'Journal of Espi']);
        Post::factory()->inSeries($series, 7)->create(['title' => 'A late chapter']);

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('href="'.route('series.show', $series).'"', false)
            ->assertSeeTextInOrder(['Journal of Espi · Part 7', 'A late chapter']);

        $this->get(route('series.show', $series))
            ->assertOk()
            ->assertSeeTextInOrder(['Part 7 ·', 'A late chapter'])
            ->assertDontSeeText('Journal of Espi · Part 7');
    }

    public function test_an_unpublished_post_has_no_series_context(): void
    {
        $series = Series::factory()->create();
        Post::factory()->inSeries($series, 1)->create();
        $scheduled = Post::factory()->inSeries($series, 2)->create([
            'published_at' => now()->addWeek(),
        ]);

        // Scheduled posts are author/admin-only, so view it as the author.
        Livewire::actingAs($scheduled->user)->test(ShowPost::class, ['post' => $scheduled])
            ->assertViewHas('series', null);
    }

    public function test_moving_a_series_post_to_memes_clears_its_series(): void
    {
        $series = Series::factory()->create();
        $post = Post::factory()->inSeries($series, 2)->create();

        // A direct feed flip (as moveToOtherFeed does) must not leave a meme in a series —
        // the invariant is enforced in the model, not just the compose form.
        $post->update(['feed' => Feed::Memes]);

        $this->assertNull($post->refresh()->series_id);
        $this->assertNull($post->series_part);
    }

    public function test_a_part_number_without_a_series_is_dropped(): void
    {
        $post = Post::factory()->create(['series_part' => 7]);

        $this->assertNull($post->refresh()->series_part);
    }

    public function test_editing_a_post_can_change_its_series(): void
    {
        $user = User::factory()->create();
        $series = Series::factory()->create(['name' => 'Old Series']);
        $post = Post::factory()->for($user)->inSeries($series, 1)->create();

        Livewire::actingAs($user)
            ->test(PostEditor::class, ['post' => $post])
            ->call('startEditing')
            ->set('form.series', 'New Series')
            ->set('form.seriesPart', 5)
            ->call('save');

        $post->refresh();

        $this->assertSame('New Series', $post->series->name);
        $this->assertSame(5, $post->series_part);
    }
}
