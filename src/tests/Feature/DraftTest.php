<?php

namespace Tests\Feature;

use App\Enums\Feed as FeedEnum;
use App\Livewire\AdminPosts;
use App\Livewire\ComposePost;
use App\Livewire\Drafts;
use App\Livewire\PostEditor;
use App\Livewire\PostMediaEditor;
use App\Livewire\RequestRemoval;
use App\Livewire\ShowPost;
use App\Livewire\Subscribe;
use App\Models\ActivityLog;
use App\Models\Category;
use App\Models\Post;
use App\Models\Series;
use App\Models\Subscription;
use App\Models\Tag;
use App\Models\User;
use App\Notifications\NewPostPublished;
use App\Support\NavigationData;
use App\Support\PostFormOptions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class DraftTest extends TestCase
{
    use RefreshDatabase;

    private const TITLE = 'Zebra secret';

    // A draft that would show up everywhere if it were published.
    private function filedDraft(array $attributes = []): Post
    {
        $draft = Post::factory()->draft()
            ->for(User::factory()->create(['name' => 'Hidden Author']))
            ->inSeries(Series::firstByName('Hidden Series'))
            ->create(['title' => self::TITLE, ...$attributes]);
        $draft->categories()->attach(Category::firstOrCreateByName('Games'));
        $draft->tags()->attach(Tag::firstOrCreateByName('hiddentag'));
        NavigationData::flush();

        return $draft;
    }

    public function test_public_pages_do_not_show_a_draft(): void
    {
        $draft = $this->filedDraft();
        $meme = Post::factory()->draft()->memes()->create(['title' => self::TITLE]);

        // A live post in the same category, so related posts and lists have something to show.
        $live = Post::factory()->create(['title' => 'Live one']);
        $live->categories()->attach($draft->categories);
        $live->tags()->attach($draft->tags);
        $live->update(['series_id' => $draft->series_id]);

        $pages = [
            route('home'), route('memes'), route('search', ['q' => 'Zebra']), route('posts.show', $live),
            route('geeks.show', $draft->user), route('categories.index'), route('categories.show', $draft->categories->first()),
            route('tags.index'), route('tags.index', ['tags' => ['hiddentag']]), route('tags.show', 'hiddentag'),
            route('series.index'), route('series.show', $draft->series), route('subscribe'),
            route('feed'), route('sitemap'), route('removal-request', ['post' => $draft->id]),
        ];

        foreach ($pages as $url) {
            $this->get($url)->assertOk()->assertDontSee(self::TITLE)->assertDontSee('zebra-secret');
        }

        foreach ([$draft, $meme] as $post) {
            $this->get(route('posts.show', $post))->assertNotFound();
            $this->get('/post/'.$post->id)->assertNotFound();
        }
    }

    public function test_a_tag_author_or_series_used_only_in_a_draft_is_not_listed(): void
    {
        $draft = $this->filedDraft();

        $this->assertCount(0, NavigationData::geeks());
        $this->assertCount(0, NavigationData::tags());

        foreach (['home', 'tags.index', 'series.index', 'subscribe', 'sitemap'] as $name) {
            $this->get(route($name))->assertOk()
                ->assertDontSee('Hidden Author')
                ->assertDontSee('hiddentag')
                ->assertDontSee('Hidden Series')
                ->assertDontSee('hidden-series');
        }

        $this->get(route('categories.index'))->assertSee('0 posts');
        Livewire::test(Subscribe::class)->assertViewHas('allGeeks', fn ($geeks) => $geeks->isEmpty());

        // Only the author gets the names suggested in the post form.
        $this->actingAs(User::factory()->create());
        $this->assertEmpty(PostFormOptions::forRender()['tagHints']);
        $this->assertEmpty(PostFormOptions::forRender()['seriesHints']);

        $this->actingAs($draft->user);
        $this->assertSame(['hiddentag'], PostFormOptions::forRender()['tagHints']->all());
        $this->assertSame(['Hidden Series'], PostFormOptions::forRender()['seriesHints']->all());
    }

    public function test_form_hints_include_names_used_on_published_memes(): void
    {
        Post::factory()->memes()->create()->tags()->attach(Tag::firstOrCreateByName('dank'));

        $this->actingAs(User::factory()->create());

        $this->assertSame(['dank'], PostFormOptions::forRender()['tagHints']->all());
    }

    public function test_only_the_author_and_admins_can_open_a_draft(): void
    {
        $draft = $this->filedDraft();
        $url = route('posts.show', $draft);

        $this->get($url)->assertNotFound();
        $this->actingAs(User::factory()->create())->get($url)->assertNotFound();

        foreach ([$draft->user, User::factory()->admin()->create()] as $viewer) {
            $response = $this->actingAs($viewer)->get($url)
                ->assertOk()
                ->assertSee('edited-badge">Draft', false)
                ->assertSee('noindex,nofollow')
                ->assertDontSee('Share this post');

            $this->assertStringNotContainsString('public', $response->headers->get('Cache-Control'));
        }

        $this->assertSame(0, $draft->fresh()->view_count);
    }

    public function test_a_stranger_cannot_attach_a_removal_request_to_a_draft(): void
    {
        $draft = $this->filedDraft();

        Livewire::withQueryParams(['post' => $draft->id])->test(RequestRemoval::class)->assertSet('postId', null);
    }

    public function test_compose_saves_a_draft_and_opens_it(): void
    {
        $user = User::factory()->create();

        Livewire::actingAs($user)->test(ComposePost::class)
            ->set('form.title', 'Half an idea')
            ->set('form.tags', 'rust')
            ->call('saveDraft')
            ->assertHasNoErrors()
            ->assertNotDispatched('post-created')
            ->assertRedirect(route('posts.show', Post::sole()));

        $draft = Post::sole();
        $this->assertTrue($draft->is_draft);
        $this->assertNull($draft->published_at);
        $this->assertSame(['rust'], $draft->tags->pluck('name')->all());
        $this->assertSame(['post.draft'], ActivityLog::pluck('action')->all());
    }

    public function test_an_empty_draft_is_refused_and_a_title_alone_cannot_be_published(): void
    {
        $user = User::factory()->create();

        Livewire::actingAs($user)->test(ComposePost::class)->call('saveDraft')->assertHasErrors('form.body');
        Livewire::actingAs($user)->test(ComposePost::class)->set('form.title', 'Only a title')->call('save')->assertHasErrors('form.body');
        $this->assertDatabaseCount('posts', 0);

        $draft = Post::factory()->for($user)->draft()->create(['title' => 'Only a title', 'body' => null]);
        Livewire::actingAs($user)->test(PostEditor::class, ['post' => $draft])
            ->call('startEditing')->call('publish')->assertHasErrors('form.body');
        $this->assertTrue($draft->fresh()->is_draft);
    }

    public function test_a_guest_cannot_save_a_draft(): void
    {
        Livewire::test(ComposePost::class)->set('form.body', 'x')->call('saveDraft')->assertForbidden();
    }

    public function test_publishing_an_undated_draft_dates_it_now_and_emails_once(): void
    {
        Notification::fake();
        Subscription::factory()->create(['confirmed_at' => now()]);
        $draft = $this->filedDraft();
        $this->artisan('posts:announce');
        Notification::assertNothingSent();

        $this->travel(3)->days();
        Post::factory()->create(['title' => 'Newer than the draft', 'announced_at' => now()]);
        $this->travel(1)->hours();
        $this->get(route('feed'))->assertDontSee(self::TITLE);

        Livewire::actingAs($draft->user)->test(PostEditor::class, ['post' => $draft])
            ->call('startEditing')
            ->assertDontSee('Edit note')
            ->set('form.editNote', 'not for readers')
            ->call('publish')
            ->assertHasNoErrors()
            ->assertSet('editing', false);

        $draft->refresh();
        $this->assertFalse($draft->is_draft);
        $this->assertSame(now()->timestamp, $draft->published_at->timestamp);
        $this->assertSame($draft->id, Post::published()->latestForFeed()->first()->id);
        $this->get(route('feed'))->assertSee(self::TITLE);
        $this->assertDatabaseCount('post_edits', 0);
        $this->assertSame(['post.publish'], ActivityLog::pluck('action')->all());

        $this->artisan('posts:announce');
        $this->artisan('posts:announce');
        Notification::assertSentOnDemandTimes(NewPostPublished::class, 1);
    }

    public function test_a_future_date_schedules_and_a_past_date_backdates(): void
    {
        $user = User::factory()->create();

        foreach ([now()->addDay(), now()->subYear()] as $date) {
            $draft = Post::factory()->for($user)->draft()->create(['published_at' => $date]);

            Livewire::actingAs($user)->test(PostEditor::class, ['post' => $draft])
                ->call('startEditing')->call('publish')->assertHasNoErrors();

            $this->assertFalse($draft->fresh()->is_draft);
            $this->assertSame($date->timestamp, $draft->fresh()->published_at->timestamp);
            $this->assertSame($date->isPast(), $draft->fresh()->isPublished());
        }
    }

    public function test_editing_a_draft_keeps_it_a_draft_and_logs_nothing(): void
    {
        $draft = $this->filedDraft();

        foreach (['saveDraft', 'save'] as $action) {
            Livewire::actingAs($draft->user)->test(PostEditor::class, ['post' => $draft])
                ->call('startEditing')
                ->set('form.body', 'via '.$action)
                ->set('form.editNote', 'note')
                ->call($action)
                ->assertHasNoErrors();

            $this->assertSame('via '.$action, $draft->fresh()->body);
            $this->assertTrue($draft->fresh()->is_draft);
        }

        $this->assertDatabaseCount('post_edits', 0);
        $this->assertDatabaseCount('activity_log', 0);
    }

    public function test_a_published_post_cannot_become_a_draft(): void
    {
        $post = Post::factory()->create(['body' => 'original']);

        Livewire::actingAs($post->user)->test(PostEditor::class, ['post' => $post])
            ->call('startEditing')
            ->assertDontSee('Save draft')
            ->set('form.body', 'changed')
            ->call('saveDraft')
            ->assertHasErrors('form.body');

        $this->assertFalse($post->fresh()->is_draft);
        $this->assertSame('original', $post->fresh()->body);

        $post->update(['is_draft' => true]);
        $this->assertFalse($post->fresh()->is_draft);
    }

    public function test_a_form_opened_before_publishing_does_not_clear_the_publish_date(): void
    {
        $draft = $this->filedDraft();
        $admin = Livewire::actingAs(User::factory()->admin()->create())->test(AdminPosts::class)->call('edit', $draft);
        $author = Livewire::actingAs($draft->user)->test(PostEditor::class, ['post' => $draft])->call('startEditing');

        $draft->forceFill(['is_draft' => false, 'published_at' => now()])->save();

        $author->call('publish')->assertHasErrors('form.body');
        $this->actingAs(User::where('is_admin', true)->sole());
        $admin->call('update')->assertHasNoErrors();

        $this->assertNotNull($draft->fresh()->published_at);
        $this->assertFalse($draft->fresh()->is_draft);
    }

    public function test_others_cannot_save_or_publish_a_draft(): void
    {
        $draft = $this->filedDraft();

        foreach ([User::factory()->create(), User::factory()->admin()->create()] as $user) {
            foreach (['saveDraft', 'publish'] as $action) {
                Livewire::actingAs($user)->test(PostEditor::class, ['post' => $draft])->call($action)->assertForbidden();
            }
        }

        $this->assertTrue($draft->fresh()->is_draft);
    }

    public function test_an_admin_edit_does_not_publish_a_draft(): void
    {
        $draft = $this->filedDraft();

        Livewire::actingAs(User::factory()->admin()->create())->test(AdminPosts::class)
            ->assertSee('edited-badge">Draft', false)
            ->call('edit', $draft)
            ->set('form.body', 'tidied')
            ->call('update')
            ->assertHasNoErrors();

        $this->assertSame('tidied', $draft->fresh()->body);
        $this->assertTrue($draft->fresh()->is_draft);
        $this->assertNull($draft->fresh()->published_at);
    }

    public function test_moving_a_draft_keeps_it_a_draft(): void
    {
        $draft = $this->filedDraft();

        Livewire::actingAs($draft->user)->test(ShowPost::class, ['post' => $draft])->call('moveToOtherFeed', $draft);

        $this->assertSame(FeedEnum::Memes, $draft->fresh()->feed);
        $this->assertTrue($draft->fresh()->is_draft);
    }

    public function test_the_author_can_add_media_to_a_draft(): void
    {
        Storage::fake('public');
        $draft = $this->filedDraft();

        Livewire::actingAs($draft->user)->test(PostMediaEditor::class, ['post' => $draft])
            ->set('uploads', [UploadedFile::fake()->image('a.jpg')])
            ->call('addMedia')
            ->assertHasNoErrors();

        $this->assertCount(1, $draft->fresh()->media);
        $this->assertTrue($draft->fresh()->is_draft);
    }

    public function test_drafts_page_lists_only_own_drafts_from_both_feeds(): void
    {
        $this->get(route('drafts.index'))->assertRedirect(route('login'));

        $user = User::factory()->create();
        $this->actingAs($user)->get(route('drafts.index'))->assertOk()->assertSee('No drafts.');

        config(['app.display_timezone' => 'America/New_York']);
        Post::factory()->for($user)->draft()->create(['title' => 'Older draft', 'updated_at' => '2026-03-02 02:00:00']);
        Post::factory()->for($user)->draft()->memes()->create(['title' => 'Newer meme draft']);
        Post::factory()->for($user)->create(['title' => 'Published thing']);
        $this->filedDraft();

        $response = $this->get(route('drafts.index'))
            ->assertOk()
            ->assertSeeInOrder(['Newer meme draft', 'Older draft'])
            ->assertSee('Mar 1, 2026')
            ->assertSee('noindex,nofollow')
            ->assertDontSee('Published thing')
            ->assertDontSee(self::TITLE);

        $this->assertStringNotContainsString('public', $response->headers->get('Cache-Control'));
        $this->get(route('home'))->assertSee(route('drafts.index'));
    }

    public function test_drafts_page_is_paginated_and_can_delete(): void
    {
        $user = User::factory()->create();
        Post::factory()->count(16)->for($user)->draft()->create();
        $foreign = $this->filedDraft();

        Livewire::actingAs($user)->test(Drafts::class)
            ->assertViewHas('posts', fn ($posts) => $posts->count() === 15 && $posts->total() === 16)
            ->call('deletePost', $user->posts()->first())
            ->assertViewHas('posts', fn ($posts) => $posts->total() === 15);

        Livewire::actingAs($user)->test(Drafts::class)->call('deletePost', $foreign)->assertForbidden();
        $this->assertModelExists($foreign);
    }

    public function test_rolling_back_the_migration_keeps_drafts_private(): void
    {
        $draft = $this->filedDraft();
        $live = Post::factory()->create();
        $migration = require database_path('migrations/2026_12_28_000400_add_is_draft_to_posts_table.php');

        $migration->down();

        $this->assertFalse(Schema::hasColumn('posts', 'is_draft'));
        $this->assertSame('2037-12-31 00:00:00', DB::table('posts')->where('id', $draft->id)->value('published_at'));
        $this->assertNull(DB::table('posts')->where('id', $live->id)->value('published_at'));

        $migration->up();
        $this->assertFalse($live->fresh()->is_draft);
    }

    public function test_changing_only_tags_or_media_moves_a_draft_up_the_list(): void
    {
        Storage::fake('public');
        $user = User::factory()->create();
        $this->travelTo('2026-06-01 12:00:00');
        $post = Post::factory()->for($user)->draft()->create();

        $this->travelTo('2026-06-02 12:00:00');
        Livewire::actingAs($user)->test(PostEditor::class, ['post' => $post])
            ->call('startEditing')->set('form.tags', 'retro')->call('saveDraft')->assertHasNoErrors();
        $this->assertSame('2026-06-02 12:00:00', $post->fresh()->getRawOriginal('updated_at'));

        $this->travelTo('2026-06-03 12:00:00');
        Livewire::actingAs($user)->test(PostMediaEditor::class, ['post' => $post->fresh()])
            ->set('uploads', [UploadedFile::fake()->image('a.jpg')])->call('addMedia')->assertHasNoErrors();
        $this->assertSame('2026-06-03 12:00:00', $post->fresh()->getRawOriginal('updated_at'));
    }

    public function test_share_buttons_appear_only_once_a_post_is_live(): void
    {
        $user = User::factory()->create();
        $scheduled = Post::factory()->for($user)->create(['published_at' => now()->addDay()]);
        $live = Post::factory()->for($user)->create();

        $this->actingAs($user)->get(route('posts.show', $scheduled))->assertOk()->assertDontSee('navigator.share', false);
        $this->get(route('posts.show', $live))->assertOk()->assertSee('navigator.share', false);
    }

    public function test_publishing_closes_the_compose_form_so_its_options_are_not_loaded_again(): void
    {
        Livewire::actingAs(User::factory()->create())->test(ComposePost::class)
            ->dispatch('open-compose')
            ->assertSet('opened', true)
            ->set('form.body', 'hello')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('opened', false);
    }
}
