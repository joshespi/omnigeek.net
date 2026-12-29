<?php

namespace Tests\Feature;

use App\Jobs\GenerateImageVariants;
use App\Livewire\AdminSeries;
use App\Models\Post;
use App\Models\PostMedia;
use App\Models\Series;
use App\Models\User;
use App\Support\ImageVariants;
use App\Support\PostMediaHandler;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\ImageFixtures;
use Tests\TestCase;

class ImageVariantsTest extends TestCase
{
    use RefreshDatabase;

    private Filesystem $disk;

    protected function setUp(): void
    {
        parent::setUp();

        $this->disk = Storage::fake('public');
    }

    /** Create a row without running the job that makes its copies. */
    private function withoutCopies(callable $create): mixed
    {
        $queue = Queue::getFacadeRoot();
        Queue::fake([GenerateImageVariants::class]);

        try {
            return $create();
        } finally {
            Queue::swap($queue);
        }
    }

    /** A stored image with no copies yet. */
    private function media(int $width = 1600, int $height = 900, string $name = 'photo.jpg', ?Post $post = null): PostMedia
    {
        $this->disk->put("uploads/{$name}", UploadedFile::fake()->image($name, $width, $height)->getContent());

        return $this->withoutCopies(fn () => ($post ?? Post::factory()->create())->media()->create(['path' => "uploads/{$name}", 'type' => 'image', 'sort_order' => 0]));
    }

    private function gifMedia(Post $post): PostMedia
    {
        $this->disk->put('uploads/fun.gif', ImageFixtures::animatedGif());

        return $this->withoutCopies(fn () => $post->media()->create(['path' => 'uploads/fun.gif', 'type' => 'image', 'sort_order' => 0]));
    }

    private function series(string $path = 'series/cover.jpg'): Series
    {
        $this->disk->put($path, UploadedFile::fake()->image('c.jpg', 1000, 500)->getContent());

        return $this->withoutCopies(fn () => Series::factory()->create(['cover_path' => $path]));
    }

    /** Run $callback just before the first copy is written, as if another process did it. */
    private function duringGeneration(callable $callback): void
    {
        $mock = \Mockery::mock($this->disk);
        $mock->shouldReceive('put')->andReturnUsing(function (string $path, string $data) use (&$callback) {
            if ($run = $callback) {
                $callback = null;
                $run();
            }

            return $this->disk->put($path, $data);
        });
        Storage::set('public', $mock);
    }

    public function test_uploading_a_post_image_makes_smaller_webp_copies(): void
    {
        $post = Post::factory()->create();
        $media = PostMediaHandler::attach($post, UploadedFile::fake()->image('a.jpg', 2000, 1000))->fresh();
        $stem = substr($media->path, 0, -4);

        $this->assertSame(
            [480 => "{$stem}-480.webp", 960 => "{$stem}-960.webp", 1600 => "{$stem}-1600.webp"],
            $media->variants,
        );

        foreach ([480, 960, 1600] as $width) {
            $size = getimagesize($this->disk->path("{$stem}-{$width}.webp"));
            $this->assertSame([$width, $width / 2, IMAGETYPE_WEBP], array_slice($size, 0, 3));
        }
    }

    public function test_a_webp_original_is_not_copied_at_its_own_width(): void
    {
        $this->disk->put('uploads/w.webp', ImageFixtures::transparentWebp(960, 100));
        $media = Post::factory()->create()->media()->create(['path' => 'uploads/w.webp', 'type' => 'image']);

        ImageVariants::generate($media);

        $this->assertSame([480 => 'uploads/w-480.webp', 960 => 'uploads/w.webp'], $media->fresh()->variants);
    }

    public function test_an_original_wider_than_1600_gets_all_three_copies(): void
    {
        $media = $this->media(1700, 100);

        $this->assertTrue(ImageVariants::generate($media));
        $this->assertSame([480, 960, 1600, 1700], array_keys($media->fresh()->variants));
    }

    public function test_a_copy_too_tall_for_webp_is_left_out(): void
    {
        // At 960 wide this would be 17280 high; WebP stops at 16383.
        $media = $this->media(1000, 18000);

        $this->assertTrue(ImageVariants::generate($media));
        $this->assertSame([480, 1000], array_keys($media->fresh()->variants));
    }

    public function test_a_small_image_is_marked_done_without_copies(): void
    {
        $media = $this->media(400, 300);

        $this->assertTrue(ImageVariants::generate($media));
        $this->assertSame([], $media->fresh()->variants);
        $this->assertCount(1, $this->disk->allFiles());
        $this->assertNull($media->fresh()->cardSrcset());
        $this->assertNull($media->fresh()->fullSrcset());
        $this->assertSame($media->url(), $media->fresh()->thumbUrl());
    }

    public function test_copies_keep_transparency_and_follow_photo_rotation(): void
    {
        $this->disk->put('uploads/clear.png', ImageFixtures::blankPng(600, 300));
        $this->disk->put('uploads/side.jpg', ImageFixtures::sidewaysJpeg(300, 600));
        $post = Post::factory()->create();
        $clear = $post->media()->create(['path' => 'uploads/clear.png', 'type' => 'image']);
        $side = $post->media()->create(['path' => 'uploads/side.jpg', 'type' => 'image']);

        ImageVariants::generate($clear);
        ImageVariants::generate($side);

        $copy = imagecreatefromwebp($this->disk->path('uploads/clear-480.webp'));
        $this->assertSame(127, imagecolorsforindex($copy, imagecolorat($copy, 5, 5))['alpha']);
        $this->assertSame([480, 240], array_slice(getimagesize($this->disk->path('uploads/side-480.webp')), 0, 2));
        $this->assertSame([480, 600], array_keys($side->fresh()->variants));
    }

    public function test_videos_are_not_queued(): void
    {
        Queue::fake();
        $post = Post::factory()->create();

        PostMediaHandler::attach($post, UploadedFile::fake()->create('clip.mp4', 10, 'video/mp4'));
        Queue::assertNothingPushed();

        PostMediaHandler::attach($post, UploadedFile::fake()->image('a.jpg'));
        Queue::assertPushed(GenerateImageVariants::class, 1);
    }

    public function test_a_new_or_replaced_image_is_queued_however_the_row_is_saved(): void
    {
        Queue::fake();
        $post = Post::factory()->create();
        $series = Series::factory()->create();
        $media = $post->media()->create(['path' => 'uploads/a.jpg', 'type' => 'image']);
        Queue::assertPushed(GenerateImageVariants::class, 1);

        $series->update(['cover_path' => 'series/a.jpg']);
        Queue::assertPushed(GenerateImageVariants::class, 2);

        $media->update(['path' => 'uploads/b.jpg']);
        Queue::assertPushed(GenerateImageVariants::class, 3);

        $media->update(['caption' => 'Same image']);
        $series->update(['description' => 'Same cover']);
        $series->update(['cover_path' => null]);
        $post->media()->create(['path' => 'uploads/clip.mp4', 'type' => 'video'])->update(['path' => 'uploads/other.mp4']);
        Queue::assertPushed(GenerateImageVariants::class, 3);
    }

    public function test_a_rolled_back_image_is_not_queued(): void
    {
        Queue::fake();
        $post = Post::factory()->create();

        try {
            DB::transaction(function () use ($post) {
                $post->media()->create(['path' => 'uploads/a.jpg', 'type' => 'image']);

                throw new \RuntimeException('undo');
            });
        } catch (\RuntimeException $e) {
            $this->assertSame('undo', $e->getMessage());
        }

        Queue::assertNothingPushed();
    }

    public function test_a_queue_failure_does_not_block_saving(): void
    {
        Exceptions::fake();
        $this->mock(Dispatcher::class)->shouldReceive('dispatch')->andThrow(new \RuntimeException('queue down'));

        $media = DB::transaction(fn () => PostMediaHandler::attach(Post::factory()->create(), UploadedFile::fake()->image('a.jpg', 800, 400)));

        $this->assertModelExists($media);
        $this->disk->assertExists($media->path);
        Exceptions::assertReported(fn (\RuntimeException $e) => $e->getMessage() === 'queue down');
    }

    public function test_a_failed_copy_is_logged_and_leaves_no_files(): void
    {
        Log::spy();
        $media = $this->media();
        $mock = \Mockery::mock($this->disk);
        $mock->shouldReceive('put')->twice()->andReturnUsing(
            fn (string $path, string $data) => str_ends_with($path, '-1600.webp') && $this->disk->put($path, $data),
        );
        Storage::set('public', $mock);

        (new GenerateImageVariants($media))->handle();

        Log::shouldHaveReceived('warning')->once();
        $this->assertNull($media->fresh()->variants);
        $this->assertSame(['uploads/photo.jpg'], $this->disk->allFiles());
    }

    public function test_the_job_fails_softly_before_the_migration_has_run(): void
    {
        Log::spy();
        $media = $this->media();
        Schema::table('post_media', fn ($table) => $table->dropColumn('variants'));

        (new GenerateImageVariants($media->fresh()))->handle();

        Log::shouldHaveReceived('warning')->once();
        $this->assertSame(['uploads/photo.jpg'], $this->disk->allFiles());

        $this->get(route('home'))->assertOk()->assertSee($media->url(), false);
        $media->fresh()->delete();
        $this->assertSame([], $this->disk->allFiles());
    }

    public function test_making_copies_does_not_touch_timestamps(): void
    {
        $series = $this->series();
        $media = $this->media();
        $stamps = [$series->fresh()->updated_at, $media->fresh()->updated_at, $media->post->fresh()->updated_at];
        $this->travel(1)->hours();

        ImageVariants::generate($series);
        ImageVariants::generate($media);

        $this->assertNotEmpty($series->fresh()->cover_variants);
        $this->disk->assertExists('series/cover.jpg');
        $this->assertEquals($stamps, [$series->fresh()->updated_at, $media->fresh()->updated_at, $media->post->fresh()->updated_at]);
    }

    public function test_deleting_media_loaded_before_the_job_ran_still_deletes_the_copies(): void
    {
        $media = $this->media();
        ImageVariants::generate($media);
        $this->assertNull($media->variants);
        $this->assertCount(4, $this->disk->allFiles());

        // A copy at a width this version no longer makes.
        $this->disk->put('uploads/photo-320.webp', 'x');
        DB::table('post_media')->update(['variants' => json_encode([320 => 'uploads/photo-320.webp', 1600 => 'uploads/photo.jpg'])]);

        $media->delete();

        $this->assertSame([], $this->disk->allFiles());
    }

    public function test_a_rolled_back_change_keeps_the_row_the_original_and_the_copies(): void
    {
        $media = $this->media();
        $series = $this->series();
        ImageVariants::generate($media);
        ImageVariants::generate($series);
        $files = $this->disk->allFiles();
        $rows = [$media->fresh()->getAttributes(), $series->fresh()->getAttributes()];

        foreach ([
            fn () => $media->fresh()->delete(),
            fn () => $series->fresh()->delete(),
            fn () => $series->fresh()->update(['cover_path' => 'series/new.jpg']),
        ] as $change) {
            try {
                DB::transaction(function () use ($change) {
                    $change();

                    throw new \RuntimeException('undo');
                });
            } catch (\RuntimeException $e) {
                $this->assertSame('undo', $e->getMessage());
            }

            $this->assertSame($files, $this->disk->allFiles());
            $this->assertSame($rows, [$media->fresh()->getAttributes(), $series->fresh()->getAttributes()]);
        }
    }

    public function test_files_are_deleted_only_once_the_transaction_commits(): void
    {
        $media = $this->media();
        ImageVariants::generate($media);

        DB::transaction(function () use ($media) {
            $media->delete();
            $this->assertCount(4, $this->disk->allFiles());
        });

        $this->assertSame([], $this->disk->allFiles());
    }

    public function test_replacing_an_image_deletes_the_original_and_leaves_no_map_on_the_model(): void
    {
        $media = $this->media();
        ImageVariants::generate($media);
        $media = $media->fresh();
        $this->disk->put('uploads/new.jpg', 'new');

        $media->update(['path' => 'uploads/new.jpg']);

        $this->assertNull($media->variants);
        $this->assertFalse($media->isDirty());
        $this->assertNull($media->fresh()->variants);
        $this->assertSame(['uploads/new.jpg'], $this->disk->allFiles());
    }

    public function test_deleting_a_video_deletes_its_file(): void
    {
        $this->disk->put('uploads/clip.mp4', 'x');

        Post::factory()->create()->media()->create(['path' => 'uploads/clip.mp4', 'type' => 'video'])->delete();

        $this->assertSame([], $this->disk->allFiles());
    }

    public function test_an_original_that_cannot_be_deleted_is_logged_and_its_copies_still_go(): void
    {
        Log::spy();

        foreach ([fn () => false, fn () => throw new \RuntimeException('disk error')] as $fail) {
            $media = $this->media();
            ImageVariants::generate($media);
            $mock = \Mockery::mock($this->disk);
            $mock->shouldReceive('delete')->andReturnUsing(
                fn (string $path) => $path === 'uploads/photo.jpg' ? $fail() : $this->disk->delete($path),
            );
            Storage::set('public', $mock);

            $media->delete();

            $this->assertModelMissing($media);
            $this->assertSame(['uploads/photo.jpg'], $this->disk->allFiles());
            Storage::set('public', $this->disk);
        }

        Log::shouldHaveReceived('warning')->twice();
    }

    public function test_replacing_a_cover_works_before_the_migration_has_run(): void
    {
        $series = $this->series();
        $this->disk->put('series/new.jpg', 'new');
        Schema::table('series', fn ($table) => $table->dropColumn('cover_variants'));

        $series = $series->fresh();
        $series->update(['cover_path' => 'series/new.jpg']);
        $series->update(['description' => 'Saved again.']);

        $this->assertSame('Saved again.', $series->fresh()->description);
        $this->assertSame(['series/new.jpg'], $this->disk->allFiles());
    }

    public function test_media_deleted_while_the_job_runs_leaves_no_copies(): void
    {
        $media = $this->media();
        $this->duringGeneration(fn () => $media->fresh()->delete());

        $this->assertFalse(ImageVariants::generate($media));
        $this->assertSame([], $this->disk->allFiles());
    }

    public function test_a_cover_replaced_while_the_job_runs_leaves_no_copies_of_the_old_one(): void
    {
        $series = $this->series();
        $this->disk->put('series/new.jpg', 'new');
        $this->duringGeneration(fn () => $series->fresh()->update(['cover_path' => 'series/new.jpg']));

        $this->assertFalse(ImageVariants::generate($series));
        $this->assertSame(['series/new.jpg'], $this->disk->allFiles());
        $this->assertNull($series->fresh()->cover_variants);
    }

    public function test_a_run_that_loses_to_another_one_keeps_its_copies(): void
    {
        $media = $this->media();
        $this->duringGeneration(fn () => $this->assertTrue(ImageVariants::generate($media->fresh())));

        $this->assertFalse(ImageVariants::generate($media));
        $this->assertCount(4, $this->disk->allFiles());
        $this->assertCount(3, $media->fresh()->variants);
    }

    public function test_replacing_a_cover_through_a_stale_model_clears_the_old_map_and_copies(): void
    {
        $series = $this->series();
        ImageVariants::generate($series);
        $this->assertNull($series->cover_variants);
        $this->disk->put('series/new.jpg', 'new');

        $series->update(['cover_path' => 'series/new.jpg']);

        $this->assertNull($series->fresh()->cover_variants);
        $this->assertSame(['series/new.jpg'], $this->disk->allFiles());
    }

    public function test_series_admin_makes_replaces_and_removes_cover_copies(): void
    {
        $series = Series::factory()->create();
        $admin = User::factory()->admin()->create();
        $upload = fn () => Livewire::actingAs($admin)->test(AdminSeries::class)
            ->call('edit', $series->id)
            ->set('editingCover', UploadedFile::fake()->image('a.jpg', 1000, 500))
            ->call('update')
            ->assertHasNoErrors();

        $upload();
        $first = $series->fresh();
        $this->assertSame([480, 960, 1000], array_keys($first->cover_variants));

        $upload();
        $second = $series->fresh();
        $this->assertNotSame($first->cover_path, $second->cover_path);
        $this->assertEqualsCanonicalizing(array_values($second->cover_variants), $this->disk->allFiles('series'));

        Livewire::actingAs($admin)->test(AdminSeries::class)
            ->call('edit', $series->id)->set('removeCover', true)->call('update');

        $this->assertNull($series->fresh()->cover_variants);
        $this->assertSame([], $this->disk->allFiles('series'));

        $upload();
        Livewire::actingAs($admin)->test(AdminSeries::class)->call('delete', $series->id);
        $this->assertSame([], $this->disk->allFiles('series'));
    }

    public function test_cards_use_the_copies_and_the_lightbox_and_previews_keep_the_original(): void
    {
        $media = $this->media();

        $this->get(route('home'))->assertOk()
            ->assertSee('src="'.$media->url().'"', false)
            ->assertDontSee('srcset=', false);

        ImageVariants::generate($media);
        $url = fn (string $file) => $this->disk->url("uploads/{$file}");

        $this->get(route('home'))->assertOk()
            ->assertSee('src="'.$media->url().'"', false)
            ->assertSee('srcset="'.$url('photo-480.webp').' 480w, '.$url('photo-960.webp').' 960w"', false)
            ->assertSee(e(json_encode($media->url())), false);

        $this->get(route('posts.show', $media->post))->assertOk()
            ->assertSee('srcset="'.$url('photo-480.webp').' 480w, '.$url('photo-960.webp').' 960w, '.$url('photo-1600.webp').' 1600w"', false)
            ->assertSee('<meta property="og:image" content="'.$media->url().'">', false);
    }

    public function test_an_animated_gif_is_still_on_cards_and_animated_on_the_post_page(): void
    {
        $media = $this->gifMedia(Post::factory()->create());
        ImageVariants::generate($media);

        // Narrower than the smallest copy, so the still keeps the GIF's own width.
        $this->assertSame([10 => 'uploads/fun-480.webp'], $media->fresh()->variants);
        $this->assertSame(10, getimagesize($this->disk->path('uploads/fun-480.webp'))[0]);

        $this->get(route('home'))->assertSee('fun-480.webp 10w"', false);
        $this->get(route('posts.show', $media->post))
            ->assertSee('src="'.$media->url().'"', false)
            ->assertDontSee('fun-480.webp', false);
    }

    public function test_series_views_use_the_cover_copies(): void
    {
        $series = $this->series();
        $post = Post::factory()->inSeries($series, 1)->create();
        ImageVariants::generate($series);
        $small = $this->disk->url('series/cover-480.webp');

        $this->get(route('series.index'))->assertSee('srcset="'.$small.' 480w', false);
        $this->get(route('series.show', $series))
            ->assertSee('srcset="'.$small.' 480w', false)
            ->assertSee('<meta property="og:image" content="'.$series->coverUrl().'">', false);
        $this->get(route('posts.show', $post))->assertSee('src="'.$small.'"', false);
        $this->actingAs(User::factory()->admin()->create())
            ->get(route('admin.series'))->assertSee('src="'.$small.'"', false);
    }

    public function test_a_map_left_from_another_image_is_ignored(): void
    {
        $series = $this->series();
        DB::table('series')->update(['cover_variants' => json_encode([480 => 'series/older-480.webp', 1600 => 'series/older.jpg'])]);
        $series = $series->fresh();

        $this->assertNull($series->cardSrcset());
        $this->assertSame($series->coverUrl(), $series->thumbUrl());
    }

    public function test_views_do_not_need_the_column_and_it_is_not_mass_assignable(): void
    {
        $media = $this->media();
        ImageVariants::generate($media);

        $this->assertNull(PostMedia::select('id', 'path')->first()->cardSrcset());
        $this->assertNull((new PostMedia(['variants' => ['x']]))->variants);
        $this->assertNull((new Series(['cover_variants' => ['x']]))->cover_variants);
    }

    public function test_the_command_covers_memes_and_series_and_can_run_again(): void
    {
        $meme = $this->media(name: 'meme.jpg', post: Post::factory()->memes()->create());
        $series = $this->series();
        Post::factory()->create()->media()->create(['path' => 'uploads/clip.mp4', 'type' => 'video']);

        $this->artisan('images:variants')->expectsOutput('Processed 2 image(s), 0 failed.')->assertSuccessful();

        $files = $this->disk->allFiles();
        $maps = [$meme->fresh()->variants, $series->fresh()->cover_variants];
        $this->assertCount(7, $files);

        $this->artisan('images:variants')->expectsOutput('Processed 0 image(s), 0 failed.')->assertSuccessful();

        $this->assertSame($files, $this->disk->allFiles());
        $this->assertSame($maps, [$meme->fresh()->variants, $series->fresh()->cover_variants]);
    }

    public function test_the_command_goes_on_after_a_bad_image(): void
    {
        $post = Post::factory()->create();
        $this->disk->put('uploads/huge.png', ImageFixtures::pngHeader(10000, 5000));
        $this->disk->put('uploads/broken.png', ImageFixtures::pngHeader(1000, 500));

        foreach (['huge.png', 'broken.png', 'missing.jpg'] as $name) {
            $post->media()->create(['path' => "uploads/{$name}", 'type' => 'image']);
        }

        $good = $this->media(name: 'good.jpg');

        $this->artisan('images:variants')->expectsOutput('Processed 1 image(s), 3 failed.')->assertFailed();

        $this->assertCount(3, $good->fresh()->variants);
        $this->assertSame(3, PostMedia::whereNull('variants')->count());
    }

    public function test_the_dry_run_reports_and_changes_nothing(): void
    {
        $media = $this->media(1600, 800);

        // (480x240 + 960x480 + 1600x800) pixels at a quarter byte each.
        $this->artisan('images:variants --dry-run')
            ->expectsOutput('Images to process: 1')
            ->expectsOutput('Estimated size of the copies: 453.1 KB')
            ->expectsOutputToContain('Free disk space: ')
            ->assertSuccessful();

        $this->assertNull($media->fresh()->variants);
        $this->assertSame(['uploads/photo.jpg'], $this->disk->allFiles());
    }

    public function test_social_image_dimensions_are_only_claimed_for_the_built_in_icon(): void
    {
        $this->get(route('home'))->assertSee('<meta property="og:image:width"  content="512">', false);

        $this->get(route('posts.show', $this->media()->post))->assertDontSee('og:image:width', false);
    }
}
