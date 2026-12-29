<?php

namespace Tests\Feature;

use App\Enums\DigestCadence;
use App\Livewire\Subscribe;
use App\Models\Post;
use App\Models\Subscription;
use App\Models\User;
use App\Notifications\DigestNotification;
use Illuminate\Contracts\Notifications\Dispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class DigestTest extends TestCase
{
    use RefreshDatabase;

    public function test_digest_command_sends_to_digest_subscribers(): void
    {
        Notification::fake();

        $user = User::factory()->create();
        Post::factory()->for($user)->create(['announced_at' => now()->subDays(3)]);

        $sub = Subscription::factory()->create([
            'frequency' => 'digest',
            'confirmed_at' => now(),
            'last_notified_at' => null,
        ]);

        $this->artisan('digest:send')->assertSuccessful();

        Notification::assertSentOnDemand(DigestNotification::class, function ($n, $channels, $notifiable) use ($sub) {
            return $notifiable->routes['mail'] === $sub->email;
        });
    }

    public function test_digest_skips_instant_subscribers(): void
    {
        Notification::fake();

        $user = User::factory()->create();
        Post::factory()->for($user)->create(['announced_at' => now()->subHour()]);

        Subscription::factory()->create([
            'frequency' => 'instant',
            'confirmed_at' => now(),
        ]);

        $this->artisan('digest:send')->assertSuccessful();

        Notification::assertNothingSent();
    }

    public function test_digest_reaches_subscribers_regardless_of_admin_cadence(): void
    {
        DigestCadence::Daily->store();
        Notification::fake();

        $user = User::factory()->create();
        Post::factory()->for($user)->create(['announced_at' => now()->subHours(6)]);

        Subscription::factory()->create([
            'frequency' => 'digest',
            'confirmed_at' => now(),
            'last_notified_at' => null,
        ]);

        $this->artisan('digest:send')->assertSuccessful();

        Notification::assertSentOnDemand(
            DigestNotification::class,
            fn ($n) => $n->cadence === DigestCadence::Daily,
        );
    }

    public function test_daily_cadence_only_covers_the_last_day_for_new_subscribers(): void
    {
        DigestCadence::Daily->store();
        Notification::fake();

        $user = User::factory()->create();
        Post::factory()->for($user)->create(['announced_at' => now()->subDays(3)]);

        Subscription::factory()->create([
            'frequency' => 'digest',
            'confirmed_at' => now(),
            'last_notified_at' => null,
        ]);

        $this->artisan('digest:send')->assertSuccessful();

        Notification::assertNothingSent();
    }

    public function test_digest_skips_if_no_posts_since_last_notified(): void
    {
        Notification::fake();

        $user = User::factory()->create();
        Post::factory()->for($user)->create(['announced_at' => now()->subDays(10)]);

        Subscription::factory()->create([
            'frequency' => 'digest',
            'confirmed_at' => now(),
            'last_notified_at' => now()->subDays(5),
        ]);

        $this->artisan('digest:send')->assertSuccessful();

        Notification::assertNothingSent();
    }

    public function test_digest_updates_last_notified_at(): void
    {
        Notification::fake();

        $user = User::factory()->create();
        Post::factory()->for($user)->create(['announced_at' => now()->subDays(3)]);

        $sub = Subscription::factory()->create([
            'frequency' => 'digest',
            'confirmed_at' => now(),
            'last_notified_at' => null,
        ]);

        $this->artisan('digest:send');

        $this->assertNotNull($sub->fresh()->last_notified_at);
    }

    public function test_digest_leaves_out_posts_that_are_not_live(): void
    {
        Notification::fake();

        // Announced under the old rules, when it was written, but still scheduled.
        Post::factory()->create(['announced_at' => now()->subDay(), 'published_at' => now()->addDay()]);
        Post::factory()->create(['announced_at' => null]);
        Subscription::factory()->create(['frequency' => 'digest', 'confirmed_at' => now()]);

        $this->artisan('digest:send')->assertSuccessful();

        Notification::assertNothingSent();
    }

    public function test_digest_includes_a_post_written_before_the_window_that_went_live_in_it(): void
    {
        Notification::fake();

        $post = Post::factory()->create([
            'created_at' => now()->subDays(30),
            'published_at' => now()->subDay(),
            'announced_at' => now()->subDay(),
        ]);
        Subscription::factory()->create([
            'frequency' => 'digest',
            'confirmed_at' => now(),
            'last_notified_at' => now()->subDays(7),
        ]);

        $this->artisan('digest:send')->assertSuccessful();

        Notification::assertSentOnDemand(DigestNotification::class, fn ($n) => $n->posts->modelKeys() === [$post->id]);
    }

    public function test_a_post_announced_in_the_same_second_as_a_digest_goes_in_the_next_one_only(): void
    {
        $this->travelTo(now()->startOfSecond()->addMilliseconds(500));
        Notification::fake();

        Post::factory()->create(['announced_at' => now()->subDay()]);
        $boundary = Post::factory()->create(['announced_at' => now()]);
        Subscription::factory()->create(['frequency' => 'digest', 'confirmed_at' => now()]);

        $this->artisan('digest:send')->assertSuccessful();
        Notification::assertSentOnDemand(DigestNotification::class, fn ($n) => ! $n->posts->contains($boundary));

        Notification::fake();
        $this->travel(7)->days();
        $this->artisan('digest:send')->assertSuccessful();
        Notification::assertSentOnDemand(DigestNotification::class, fn ($n) => $n->posts->modelKeys() === [$boundary->id]);

        Notification::fake();
        $this->travel(7)->days();
        $this->artisan('digest:send')->assertSuccessful();
        Notification::assertNothingSent();
    }

    public function test_subscribe_form_saves_digest_frequency(): void
    {
        Livewire::test(Subscribe::class)
            ->set('email', 'digest@example.com')
            ->set('frequency', 'digest')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('subscriptions', [
            'email' => 'digest@example.com',
            'frequency' => 'digest',
        ]);
    }

    public function test_a_new_subscriber_gets_a_post_announced_as_the_last_digest_started(): void
    {
        Notification::fake();
        Post::factory()->create(['announced_at' => '2026-06-01 14:00:01']);
        Subscription::factory()->create([
            'frequency' => 'digest',
            'confirmed_at' => '2026-05-01 00:00:00',
            'last_notified_at' => null,
        ]);

        $this->travelTo('2026-06-01 14:00:01');
        $this->artisan('digest:send')->assertSuccessful();
        Notification::assertNothingSent();

        // The scheduler starts a second later the next week.
        $this->travelTo('2026-06-08 14:00:02');
        $this->artisan('digest:send')->assertSuccessful();
        Notification::assertSentOnDemandTimes(DigestNotification::class, 1);
    }

    public function test_the_first_run_covers_the_whole_minute_the_last_digest_started_in(): void
    {
        Notification::fake();
        Post::factory()->create(['announced_at' => '2026-06-01 14:00:01']);
        Subscription::factory()->create([
            'frequency' => 'digest',
            'confirmed_at' => '2026-06-02 00:00:00',
            'last_notified_at' => null,
        ]);

        $this->travelTo('2026-06-08 14:00:02');
        $this->artisan('digest:send')->assertSuccessful();

        Notification::assertSentOnDemandTimes(DigestNotification::class, 1);
    }

    public function test_a_missed_run_loses_no_posts_for_someone_never_sent_a_digest(): void
    {
        Notification::fake();
        $sub = Subscription::factory()->create([
            'frequency' => 'digest',
            'confirmed_at' => '2026-05-01 00:00:00',
            'last_notified_at' => null,
        ]);

        $this->travelTo('2026-06-01 14:00:00');
        $this->artisan('digest:send')->expectsOutput('Digest queued for 0 subscriber(s).')->assertSuccessful();
        Notification::assertNothingSent();
        $this->assertSame('2026-06-01 14:00:00', $sub->fresh()->last_notified_at->toDateTimeString());

        // The run of June 8 never happened, so by June 15 this post is outside the weekly window.
        $post = Post::factory()->create(['announced_at' => '2026-06-03 12:00:00']);
        $this->travelTo('2026-06-15 14:00:00');
        $this->artisan('digest:send')->assertSuccessful();

        Notification::assertSentOnDemand(DigestNotification::class, fn ($n) => $n->posts->modelKeys() === [$post->id]);
    }

    public function test_a_failed_send_does_not_mark_the_subscriber_as_covered(): void
    {
        Post::factory()->create(['announced_at' => now()->subDay()]);
        $sub = Subscription::factory()->create(['frequency' => 'digest', 'confirmed_at' => now(), 'last_notified_at' => null]);
        $this->mock(Dispatcher::class)->shouldReceive('send')->once()->andThrow(new \RuntimeException('mail down'));

        $this->artisan('digest:send')->expectsOutput('Digest queued for 0 subscriber(s).')->assertSuccessful();

        $this->assertNull($sub->fresh()->last_notified_at);
    }
}
