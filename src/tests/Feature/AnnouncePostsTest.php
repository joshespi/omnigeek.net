<?php

namespace Tests\Feature;

use App\Jobs\NotifySubscribersOfNewPost;
use App\Models\Post;
use App\Models\Subscription;
use App\Notifications\NewPostPublished;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AnnouncePostsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        Subscription::factory()->create(['confirmed_at' => now()]);
    }

    private function announce(): void
    {
        $this->artisan('posts:announce')->assertSuccessful();
    }

    public function test_a_scheduled_post_is_emailed_once_and_only_after_it_goes_live(): void
    {
        $post = Post::factory()->create(['published_at' => now()->addHour()]);

        $this->announce();
        Notification::assertNothingSent();
        $this->assertNull($post->fresh()->announced_at);

        $this->travel(61)->minutes();
        $this->announce();
        $this->announce();

        Notification::assertSentOnDemandTimes(NewPostPublished::class, 1);
    }

    public function test_announcing_does_not_touch_updated_at(): void
    {
        $post = Post::factory()->create(['updated_at' => now()->subDay()]);
        $updatedAt = $post->fresh()->updated_at;

        $this->announce();

        $this->assertNotNull($post->fresh()->announced_at);
        $this->assertEquals($updatedAt, $post->fresh()->updated_at);
    }

    public function test_memes_are_marked_without_an_email(): void
    {
        $meme = Post::factory()->memes()->create();

        $this->announce();

        $this->assertNotNull($meme->fresh()->announced_at);
        Notification::assertNothingSent();
    }

    public function test_job_stops_when_the_post_is_no_longer_published(): void
    {
        $post = Post::factory()->create(['published_at' => now()->addHour()]);

        NotifySubscribersOfNewPost::dispatchSync($post);

        Notification::assertNothingSent();
    }

    public function test_job_stops_when_the_post_was_moved_to_memes(): void
    {
        $post = Post::factory()->memes()->create();

        NotifySubscribersOfNewPost::dispatchSync($post);

        Notification::assertNothingSent();
    }

    public function test_job_for_a_deleted_post_is_dropped_without_failing(): void
    {
        config(['queue.default' => 'database']);
        $post = Post::factory()->create();
        $this->announce();
        $this->assertSame(1, Queue::size());

        $post->delete();
        $this->artisan('queue:work', ['--once' => true]);

        $this->assertSame(0, Queue::size());
        $this->assertDatabaseCount('failed_jobs', 0);
        Notification::assertNothingSent();
    }

    public function test_migration_marks_every_existing_post_as_announced(): void
    {
        $migration = require database_path('migrations/2026_12_28_000000_add_announced_at_to_posts_table.php');
        $migration->down();
        $this->assertFalse(Schema::hasColumn('posts', 'announced_at'));

        $times = ['user_id' => Post::factory()->make()->user_id, 'created_at' => '2026-01-02 03:04:05', 'updated_at' => '2026-02-03 04:05:06'];
        DB::table('posts')->insert([...$times, 'body' => 'live', 'published_at' => null]);
        DB::table('posts')->insert([...$times, 'body' => 'scheduled', 'published_at' => $goesLive = now()->addHour()->toDateTimeString()]);
        DB::table('posts')->insert([...$times, 'body' => 'undated', 'created_at' => null]);

        $migration->up();

        $rows = DB::table('posts')->orderBy('id')->get();
        $this->assertSame(['2026-01-02 03:04:05', $goesLive, '2000-01-01 00:00:00'], $rows->pluck('announced_at')->all());
        $this->assertSame(['2026-02-03 04:05:06'], $rows->pluck('updated_at')->unique()->all());

        $this->travel(2)->hours();
        $this->announce();
        Notification::assertNothingSent();

        // The placeholder default must be gone, or new posts would never be announced.
        $this->assertNull(Post::factory()->create()->fresh()->announced_at);
        $this->announce();
        Notification::assertSentOnDemandTimes(NewPostPublished::class, 1);
    }
}
