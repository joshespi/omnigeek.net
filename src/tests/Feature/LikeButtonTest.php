<?php

namespace Tests\Feature;

use App\Livewire\LikeButton;
use App\Models\Post;
use App\Models\PostLike;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class LikeButtonTest extends TestCase
{
    use RefreshDatabase;

    private function button(Post $post, ?string $visitor = null): Testable
    {
        return Livewire::withCookies([LikeButton::COOKIE => $visitor ?? (string) Str::uuid()])
            ->test(LikeButton::class, ['post' => $post]);
    }

    public function test_a_visitor_can_like_and_undo(): void
    {
        $post = Post::factory()->create();

        $this->button($post)
            ->assertSeeHtml('aria-pressed="false"')
            ->assertSeeHtml('wire:click="like"')
            ->assertSee('this post, 0 likes')
            ->call('like')
            ->assertSeeHtml('aria-pressed="true"')
            ->assertSeeHtml('wire:click="unlike"')
            ->assertSee('this post, 1 like')
            ->call('unlike')
            ->assertSeeHtml('aria-pressed="false"')
            ->assertSee('this post, 0 likes');

        $this->assertDatabaseCount('post_likes', 0);
    }

    public function test_a_double_click_counts_once(): void
    {
        $post = Post::factory()->create();

        $this->button($post)->call('like')->call('like')
            ->assertSeeHtml('aria-pressed="true"')
            ->assertSee('this post, 1 like');

        $this->assertDatabaseCount('post_likes', 1);
    }

    public function test_each_browser_counts_once_and_undo_only_removes_its_own_like(): void
    {
        $post = Post::factory()->create();
        $visitor = (string) Str::uuid();

        $this->button($post, $visitor)->call('like');
        $this->button($post)->call('like')->assertSee('this post, 2 likes')->call('unlike');

        $this->assertSame([hash('sha256', $visitor)], PostLike::pluck('visitor_hash')->all());
    }

    public function test_the_first_like_issues_a_private_year_long_cookie(): void
    {
        config(['session.secure' => true]);
        $this->app->forgetInstance('cookie');
        Cookie::clearResolvedInstance('cookie');

        Livewire::test(LikeButton::class, ['post' => Post::factory()->create()])->call('like');

        $cookie = Cookie::queued(LikeButton::COOKIE);
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertTrue($cookie->isSecure());
        $this->assertSame('lax', $cookie->getSameSite());
        $this->assertEqualsWithDelta(now()->addDays(365)->timestamp, $cookie->getExpiresTime(), 5);
        // Only the hash is stored.
        $this->assertSame(hash('sha256', $cookie->getValue()), PostLike::sole()->visitor_hash);
    }

    public function test_an_invalid_cookie_is_replaced(): void
    {
        $this->button(Post::factory()->create(), 'not-an-id')
            ->assertSeeHtml('aria-pressed="false"')
            ->call('like');

        $id = Cookie::queued(LikeButton::COOKIE)->getValue();
        $this->assertTrue(Str::isUuid($id));
        $this->assertSame(hash('sha256', $id), PostLike::sole()->visitor_hash);
    }

    public function test_viewing_and_undoing_without_a_cookie_sets_none(): void
    {
        $post = Post::factory()->create();

        $this->get(route('posts.show', $post))
            ->assertOk()
            ->assertSeeLivewire(LikeButton::class)
            ->assertCookieMissing(LikeButton::COOKIE);

        Livewire::test(LikeButton::class, ['post' => $post])->call('unlike');

        $this->assertNull(Cookie::queued(LikeButton::COOKIE));
    }

    public function test_clicks_are_limited_to_thirty_a_minute_per_address(): void
    {
        $post = Post::factory()->create();
        $button = $this->button($post);

        foreach (range(1, 15) as $ignored) {
            $button->call('like')->call('unlike')->assertHasNoErrors();
        }

        $button->call('like')->assertHasErrors('like')->assertSee('Too many clicks');
        $this->assertDatabaseCount('post_likes', 0);

        // A new cookie from the same address doesn't get a fresh allowance.
        $this->button($post)->call('like')->assertHasErrors('like');

        $this->travel(61)->seconds();
        $button->call('like')->assertHasNoErrors();
        $this->assertDatabaseCount('post_likes', 1);
    }

    public function test_an_unpublished_post_cannot_be_liked(): void
    {
        $author = User::factory()->create();
        $post = Post::factory()->for($author)->create(['published_at' => now()->addDay()]);

        $this->actingAs($author)->get(route('posts.show', $post))->assertOk()->assertDontSeeLivewire(LikeButton::class);
        $this->button($post)->call('like')->assertNotFound();

        $this->assertDatabaseCount('post_likes', 0);
    }

    public function test_publication_is_checked_again_on_each_click(): void
    {
        $post = Post::factory()->create();
        $button = $this->button($post);

        $post->update(['published_at' => now()->addDay()]);

        $button->call('like')->assertNotFound();
        $this->assertDatabaseCount('post_likes', 0);
    }

    public function test_the_post_id_cannot_be_swapped_by_the_client(): void
    {
        $this->expectException(CannotUpdateLockedPropertyException::class);

        $this->button(Post::factory()->create())->set('postId', Post::factory()->create()->id);
    }

    public function test_memes_can_be_liked(): void
    {
        $meme = Post::factory()->memes()->create();

        $this->get(route('posts.show', $meme))->assertSeeLivewire(LikeButton::class);
        $this->button($meme)->call('like')->assertSee('this post, 1 like')->call('unlike')->assertSee('this post, 0 likes');
    }

    public function test_liking_does_not_touch_the_post(): void
    {
        $post = Post::factory()->create(['updated_at' => now()->subWeek()]);
        $before = $post->fresh()->getAttributes();

        $this->button($post)->call('like')->call('unlike')->call('like');

        $this->assertSame($before, $post->fresh()->getAttributes());
    }

    public function test_deleting_a_post_deletes_its_likes(): void
    {
        $post = Post::factory()->create();
        $this->button($post)->call('like');

        $post->delete();

        $this->assertDatabaseCount('post_likes', 0);
    }
}
