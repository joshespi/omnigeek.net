<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Post;
use App\Models\Tag;
use App\Support\NavigationData;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class NavigationDataTest extends TestCase
{
    use RefreshDatabase;

    public function test_categories_are_cached_and_flushed_when_one_changes(): void
    {
        Category::create(['name' => 'Games']);
        $this->assertSame(['Games'], NavigationData::categories()->pluck('name')->all());

        Category::create(['name' => 'Anime']);

        $this->assertSame(['Anime', 'Games'], NavigationData::categories()->pluck('name')->all());
    }

    public function test_a_change_flushes_only_once_committed(): void
    {
        NavigationData::categories();

        DB::transaction(function () {
            Category::create(['name' => 'Games']);

            // Another request here would still read, and could cache, the old rows.
            $this->assertTrue(Cache::has('nav:categories'));
        });

        $this->assertFalse(Cache::has('nav:categories'));
    }

    public function test_geeks_are_flushed_when_a_post_is_saved(): void
    {
        $this->assertCount(0, NavigationData::geeks());

        Post::factory()->create();

        $this->assertCount(1, NavigationData::geeks());
    }

    public function test_tags_are_cached_until_flushed(): void
    {
        $post = Post::factory()->create();
        $post->tags()->attach(Tag::create(['name' => 'retro']));
        NavigationData::flush();
        $this->assertSame(['retro'], NavigationData::tags()->pluck('name')->all());

        $later = Tag::create(['name' => 'later']);
        $this->assertSame(['retro'], NavigationData::tags()->pluck('name')->all());
        $later->posts()->attach($post);
        $this->assertSame(['retro'], NavigationData::tags()->pluck('name')->all());

        NavigationData::flush();
        $this->assertCount(2, NavigationData::tags());
    }

    public function test_geeks_are_flushed_when_a_user_is_renamed(): void
    {
        $post = Post::factory()->create();
        $user = $post->user;
        NavigationData::geeks();

        $user->update(['name' => 'Zed Renamed']);

        $this->assertSame(['Zed Renamed'], NavigationData::geeks()->pluck('name')->all());
    }

    public function test_cached_values_hold_no_objects(): void
    {
        // config/cache.php sets serializable_classes => false, so a cached model
        // would come back from a real store as __PHP_Incomplete_Class.
        Category::create(['name' => 'Games']);
        Tag::firstOrCreate(['name' => 'rpg'])->posts()->attach(Post::factory()->create());

        NavigationData::categories();
        NavigationData::geeks();
        NavigationData::tags();

        foreach (['nav:categories', 'nav:geeks', 'nav:tags'] as $key) {
            $this->assertNotEmpty(Cache::get($key), $key);
            $this->assertStringNotContainsString('O:', serialize(Cache::get($key)), $key);
        }

        $this->assertSame('Games', NavigationData::categories()->first()->name);
    }
}
