<?php

namespace Tests\Feature;

use App\Livewire\AdminPosts;
use App\Livewire\ComposePost;
use App\Livewire\PostEditor;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Env;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SiteTimezoneTest extends TestCase
{
    use RefreshDatabase;

    public static function typedDates(): array
    {
        return [
            'winter' => ['2027-01-15T09:00', '2027-01-15 16:00:00'],
            'summer' => ['2027-07-15T09:00', '2027-07-15 15:00:00'],
            'evening, next day in UTC' => ['2027-07-15T20:00', '2027-07-16 02:00:00'],
        ];
    }

    #[DataProvider('typedDates')]
    public function test_a_typed_date_is_stored_in_utc_and_shown_back_unchanged(string $typed, string $stored): void
    {
        $user = User::factory()->create();

        Livewire::actingAs($user)->test(ComposePost::class)
            ->set('form.body', 'Hello')
            ->set('form.publishedAt', $typed)
            ->call('save')
            ->assertHasNoErrors();

        $post = Post::sole();
        $this->assertSame($stored, $post->getRawOriginal('published_at'));

        Livewire::actingAs($user)->test(PostEditor::class, ['post' => $post])
            ->call('startEditing')
            ->assertSet('form.publishedAt', $typed);
    }

    public static function storedDates(): array
    {
        return [
            'winter, with seconds' => ['2027-01-15 16:00:42'],
            'summer, with seconds' => ['2027-07-15 15:00:42'],
            'first 1:30am when clocks go back' => ['2027-11-07 07:30:00'],
            'second 1:30am when clocks go back' => ['2027-11-07 08:30:00'],
            'no date' => [null],
        ];
    }

    #[DataProvider('storedDates')]
    public function test_saving_without_touching_the_date_leaves_it_alone(?string $stored): void
    {
        $post = Post::factory()->create(['published_at' => $stored]);

        Livewire::actingAs($post->user)->test(PostEditor::class, ['post' => $post])
            ->call('startEditing')
            ->set('form.body', 'Edited in the feed')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('Edited in the feed', $post->fresh()->body);
        $this->assertSame($stored, $post->fresh()->getRawOriginal('published_at'));

        Livewire::actingAs(User::factory()->admin()->create())->test(AdminPosts::class)
            ->call('edit', $post->id)
            ->set('form.body', 'Edited by an admin')
            ->call('update')
            ->assertHasNoErrors();

        $this->assertSame('Edited by an admin', $post->fresh()->body);
        $this->assertSame($stored, $post->fresh()->getRawOriginal('published_at'));
    }

    public function test_the_date_can_be_changed_and_clearing_a_scheduled_one_publishes_now(): void
    {
        $this->travelTo('2027-01-10 12:00:00');
        $post = Post::factory()->create(['published_at' => '2027-01-15 16:00:42']);
        $editor = Livewire::actingAs($post->user)->test(PostEditor::class, ['post' => $post]);

        $editor->call('startEditing')->set('form.publishedAt', '2027-01-15T09:01')->call('save');
        $this->assertSame('2027-01-15 16:01:00', $post->fresh()->getRawOriginal('published_at'));

        $editor->call('startEditing')->set('form.publishedAt', '')->call('save');
        $this->assertSame('2027-01-10 12:00:00', $post->fresh()->getRawOriginal('published_at'));
    }

    public function test_clearing_the_date_of_a_live_post_keeps_it(): void
    {
        $post = Post::factory()->create(['published_at' => '2026-01-15 16:00:42']);

        Livewire::actingAs($post->user)->test(PostEditor::class, ['post' => $post])
            ->call('startEditing')
            ->assertSee('leave blank to keep the current date')
            ->set('form.publishedAt', '')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('2026-01-15 16:00:42', $post->fresh()->getRawOriginal('published_at'));
    }

    public function test_a_time_skipped_when_clocks_go_forward_moves_an_hour_later(): void
    {
        Livewire::actingAs(User::factory()->create())->test(ComposePost::class)
            ->set('form.body', 'Hello')
            ->set('form.publishedAt', '2027-03-14T02:30')
            ->call('save')
            ->assertHasNoErrors();

        // 3:30am MDT.
        $this->assertSame('2027-03-14 09:30:00', Post::sole()->getRawOriginal('published_at'));
    }

    public function test_an_invalid_date_is_a_validation_error(): void
    {
        Livewire::actingAs(User::factory()->create())->test(ComposePost::class)
            ->set('form.body', 'Hello')
            ->set('form.publishedAt', 'not a date')
            ->call('save')
            ->assertHasErrors(['form.publishedAt' => 'date']);

        $this->assertDatabaseCount('posts', 0);
    }

    public function test_dates_are_shown_in_the_site_zone(): void
    {
        // Both are still the previous evening in Denver.
        $post = Post::factory()->create(['published_at' => '2026-01-16 02:00:00']);
        $post->edits()->create(['note' => 'Fixed a typo', 'edited_at' => '2026-07-16 02:00:00']);

        $this->get(route('posts.show', $post))
            ->assertOk()
            ->assertSee('<time datetime="2026-01-15T19:00:00-07:00">Jan 15, 2026</time>', false)
            ->assertSee('<time datetime="2026-07-15T20:00:00-06:00">Jul 15, 2026</time>', false)
            ->assertDontSee('Jul 16, 2026');
    }

    public function test_the_date_field_names_the_configured_zone(): void
    {
        config(['app.display_timezone' => 'Europe/Paris']);
        $post = Post::factory()->create();
        $admin = User::factory()->admin()->create();

        Livewire::actingAs($admin)->test(ComposePost::class)->assertSee('Post date, Europe/Paris time');
        Livewire::actingAs($admin)->test(AdminPosts::class)->call('edit', $post->id)->assertSee('Post date, Europe/Paris time');
        Livewire::actingAs($post->user)->test(PostEditor::class, ['post' => $post])
            ->call('startEditing')
            ->assertSee('Post date, Europe/Paris time');
    }

    public function test_the_invite_command_shows_its_expiry_in_the_site_zone(): void
    {
        $this->travelTo('2026-01-01 02:00:00');

        $this->artisan('invite:make', ['--days' => 14])
            ->expectsOutputToContain('Wed, Jan 14, 2026 7:00 PM America/Denver')
            ->assertSuccessful();
    }

    public function test_the_zone_defaults_to_denver_when_unset_or_empty(): void
    {
        $env = Env::getRepository();
        $previous = $env->get('SITE_TIMEZONE');

        try {
            $env->clear('SITE_TIMEZONE');
            $this->assertSame('America/Denver', (require config_path('app.php'))['display_timezone']);

            $env->set('SITE_TIMEZONE', '');
            $this->assertSame('America/Denver', (require config_path('app.php'))['display_timezone']);

            $env->set('SITE_TIMEZONE', 'Europe/Paris');
            $this->assertSame('Europe/Paris', (require config_path('app.php'))['display_timezone']);
        } finally {
            $previous === null ? $env->clear('SITE_TIMEZONE') : $env->set('SITE_TIMEZONE', $previous);
        }
    }
}
