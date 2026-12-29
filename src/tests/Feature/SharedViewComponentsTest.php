<?php

namespace Tests\Feature;

use App\Livewire\AdminPosts;
use App\Livewire\ComposePost;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class SharedViewComponentsTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_post_date_hint_says_what_a_blank_date_does(): void
    {
        $admin = User::factory()->admin()->create();
        $live = Post::factory()->create(['published_at' => now()->subDay()]);
        $scheduled = Post::factory()->create(['published_at' => now()->addDay()]);
        $draft = Post::factory()->create()->forceFill(['is_draft' => true, 'published_at' => null]);
        $draft->save();

        Livewire::actingAs($admin)->test(ComposePost::class)->assertSee('(optional — leave blank to publish now)');

        foreach ([
            [$live, '(leave blank to keep the current date)'],
            [$scheduled, '(leave blank to publish now)'],
            [$draft, '(optional — leave blank to use the time you publish)'],
        ] as [$post, $hint]) {
            Livewire::actingAs($admin)->test(AdminPosts::class)->call('edit', $post->id)->assertSee($hint);
        }
    }

    public function test_a_responsive_image_has_srcset_and_sizes_only_when_there_are_copies(): void
    {
        $this->blade('<x-responsive-image src="/a.jpg" :alt="$alt" sizes="50vw" :fetchpriority="null" class="big" />', ['alt' => 'Tom & "Jerry"'])
            ->assertSee('src="/a.jpg"', false)
            ->assertSee('alt="Tom &amp; &quot;Jerry&quot;"', false)
            ->assertSee('class="big"', false)
            ->assertDontSee('srcset', false)
            ->assertDontSee('sizes', false)
            ->assertDontSee('fetchpriority', false);

        $this->blade('<x-responsive-image src="/a.jpg" srcset="/a-480.webp 480w" sizes="50vw" alt="" />')
            ->assertSee('srcset="/a-480.webp 480w" sizes="50vw"', false)
            ->assertSee('alt=""', false);

        $this->blade('<x-responsive-image src="/a.jpg" srcset="/a-480.webp 480w" alt="" />')
            ->assertSee('sizes="(min-width: 1280px) 392px', false);
    }
}
