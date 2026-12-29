<?php

namespace Tests\Feature;

use App\Livewire\AdminMedia;
use App\Livewire\AdminSeries;
use App\Livewire\AdminUsers;
use App\Livewire\ComposePost;
use App\Livewire\PostMediaEditor;
use App\Models\ActivityLog;
use App\Models\Post;
use App\Models\PostMedia;
use App\Models\Series;
use App\Models\User;
use App\Rules\UploadedImage;
use App\Support\ImageProcessor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use League\Flysystem\UnableToWriteFile;
use Livewire\Features\SupportFileUploads\FileUploadConfiguration;
use Livewire\Livewire;
use Livewire\Volt\Volt;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ImageFixtures;
use Tests\TestCase;

class UploadLimitTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
    }

    private function hugeImage(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('huge.png', ImageFixtures::pngHeader(8000, 5001));
    }

    public function test_livewire_accepts_temporary_uploads_up_to_50_mb(): void
    {
        $this->assertSame(['required', 'file', 'max:51200'], FileUploadConfiguration::rules());
        $this->assertSame(15, FileUploadConfiguration::maxUploadTime());
    }

    public function test_the_livewire_upload_config_has_every_key_of_the_installed_version(): void
    {
        // Nested keys aren't merged with the package defaults, so a missing one is lost.
        $package = require base_path('vendor/livewire/livewire/config/livewire.php');
        $ours = require config_path('livewire.php');

        $this->assertSame(array_keys($package['temporary_file_upload']), array_keys($ours['temporary_file_upload']));
    }

    public function test_the_pixel_limit_allows_exactly_40_megapixels(): void
    {
        // Header only, so both are refused, but only the second one for its size.
        $error = fn (int $width, int $height) => Validator::make(
            ['image' => UploadedFile::fake()->createWithContent('a.png', ImageFixtures::pngHeader($width, $height))],
            ['image' => UploadedImage::Processable],
        )->errors()->first('image');

        $this->assertSame(40_000_000, ImageProcessor::MAX_PIXELS);
        $this->assertStringContainsString('could not be read', $error(8000, 5000));
        $this->assertStringContainsString('too large', $error(8000, 5001));
    }

    public function test_composing_with_a_too_large_image_saves_nothing_and_says_to_resize(): void
    {
        $component = Livewire::actingAs(User::factory()->create())
            ->test(ComposePost::class)
            ->set('form.body', 'hello')
            ->set('media', [UploadedFile::fake()->image('ok.jpg'), $this->hugeImage()])
            ->call('save')
            ->assertHasErrors('media.1')
            ->assertHasNoErrors('media.0');

        $this->assertStringContainsString('Resize it to 40 megapixels', $component->errors()->first('media.1'));
        $this->assertSame(0, Post::count());
        $this->assertEmpty(Storage::disk('public')->allFiles());
    }

    public function test_adding_a_too_large_image_to_a_post_attaches_nothing(): void
    {
        $post = Post::factory()->create();

        Livewire::actingAs($post->user)
            ->test(PostMediaEditor::class, ['post' => $post])
            ->set('uploads', [UploadedFile::fake()->image('ok.jpg'), $this->hugeImage()])
            ->call('addMedia')
            ->assertHasErrors('uploads.1');

        $this->assertSame(0, PostMedia::count());
    }

    public function test_a_too_large_inline_image_is_refused(): void
    {
        Livewire::actingAs(User::factory()->create())
            ->test(ComposePost::class)
            ->set('inlineImage', $this->hugeImage())
            ->assertHasErrors('inlineImage')
            ->assertNotDispatched('inline-image-uploaded');
    }

    public function test_a_too_large_series_cover_says_to_resize(): void
    {
        $series = Series::factory()->create();

        $component = Livewire::actingAs(User::factory()->create(['is_admin' => true]))
            ->test(AdminSeries::class)
            ->call('edit', $series->id)
            ->set('editingCover', $this->hugeImage())
            ->call('update')
            ->assertHasErrors('editingCover');

        $this->assertStringContainsString('Resize it', $component->errors()->first('editingCover'));
        $this->assertNull($series->fresh()->cover_path);
    }

    public function test_a_gif_that_cannot_be_decoded_is_refused_before_the_post_is_saved(): void
    {
        // Valid header and size, then junk instead of a frame.
        $fake = UploadedFile::fake()->createWithContent('a.gif', "GIF89a\x0A\0\x0A\0\0\0\0<?php echo 1;");

        Livewire::actingAs(User::factory()->create())
            ->test(ComposePost::class)
            ->set('form.body', 'hello')
            ->set('media', [$fake])
            ->call('save')
            ->assertHasErrors('media.0');

        $this->assertSame(0, Post::count());
    }

    public function test_an_animated_gif_uploaded_to_a_post_or_inline_stays_animated(): void
    {
        $gif = ImageFixtures::animatedGif();

        Livewire::actingAs(User::factory()->create())
            ->test(ComposePost::class)
            ->set('inlineImage', UploadedFile::fake()->createWithContent('inline.gif', $gif))
            ->assertHasNoErrors()
            ->set('form.body', 'hello')
            ->set('media', [UploadedFile::fake()->createWithContent('dance.gif', $gif)])
            ->call('save')
            ->assertHasNoErrors();

        $files = Storage::disk('public')->files('uploads');
        // The post image also gets a still copy for cards.
        $copies = array_filter($files, fn (string $file) => str_ends_with($file, '-480.webp'));
        $this->assertCount(1, $copies);
        $files = array_diff($files, $copies);
        $this->assertCount(2, $files);

        foreach ($files as $file) {
            $this->assertStringEndsWith('.gif', $file);
            $this->assertSame($gif, Storage::disk('public')->get($file));
        }
    }

    public static function uploads(): array
    {
        return [
            'image' => [fn () => UploadedFile::fake()->image('a.jpg')],
            'animated GIF' => [fn () => UploadedFile::fake()->createWithContent('a.gif', ImageFixtures::animatedGif())],
            'video' => [fn () => UploadedFile::fake()->create('clip.mp4', 10, 'video/mp4')],
        ];
    }

    #[DataProvider('uploads')]
    public function test_a_file_that_cannot_be_written_saves_no_post(\Closure $upload): void
    {
        $disk = \Mockery::mock(Storage::disk('public'));
        $disk->shouldReceive('put', 'putFileAs')->andReturnFalse();
        Storage::set('public', $disk);

        $form = Livewire::actingAs(User::factory()->create())
            ->test(ComposePost::class)
            ->set('form.body', 'hello')
            ->set('media', [$upload()]);

        try {
            $form->call('save');
            $this->fail('The failed write went unnoticed.');
        } catch (UnableToWriteFile) {
            $this->assertSame(0, Post::count());
        }
    }

    public function test_a_failed_save_rolls_back_and_deletes_the_stored_files(): void
    {
        ActivityLog::creating(fn () => throw new \RuntimeException('save failed'));

        $form = Livewire::actingAs(User::factory()->create())
            ->test(ComposePost::class)
            ->set('form.body', 'hello')
            ->set('media', [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->create('clip.mp4', 10, 'video/mp4')]);

        try {
            $form->call('save');
            $this->fail('The save should have failed.');
        } catch (\RuntimeException $e) {
            $this->assertSame('save failed', $e->getMessage());
        }

        $this->assertSame(0, Post::count());
        $this->assertSame(0, PostMedia::count());
        $this->assertEmpty(Storage::disk('public')->allFiles());
    }

    public function test_a_failure_after_the_commit_keeps_the_saved_posts_files(): void
    {
        Post::created(fn () => DB::afterCommit(fn () => throw new \RuntimeException('cache down')));

        $form = Livewire::actingAs(User::factory()->create())
            ->test(ComposePost::class)
            ->set('form.body', 'hello')
            ->set('media', [UploadedFile::fake()->image('a.jpg')]);

        try {
            $form->call('save');
            $this->fail('The failure went unnoticed.');
        } catch (\RuntimeException $e) {
            $this->assertSame('cache down', $e->getMessage());
        }

        $this->assertSame(1, Post::count());
        Storage::disk('public')->assertExists(PostMedia::sole()->path);
    }

    public function test_an_avif_image_gets_a_message_on_every_image_field(): void
    {
        $avif = fn () => UploadedFile::fake()->createWithContent('a.avif', ImageFixtures::avif());
        $file = $avif();
        $this->assertNotFalse(getimagesize($file->getRealPath()));
        $admin = User::factory()->admin()->create();
        $series = Series::factory()->create();
        $this->actingAs($admin);

        $results = [
            'avatar' => Volt::test('profile.update-avatar-form')->set('avatar', $avif())->call('updateAvatar'),
            'editingAvatar' => Livewire::test(AdminUsers::class)->call('edit', $admin->id)->set('editingAvatar', $avif())->call('update'),
            'logo' => Livewire::test(AdminMedia::class)->set('logo', $avif())->call('saveLogo'),
            'ogImage' => Livewire::test(AdminMedia::class)->set('ogImage', $avif())->call('saveOgImage'),
            'editingCover' => Livewire::test(AdminSeries::class)->call('edit', $series->id)->set('editingCover', $avif())->call('update'),
            'inlineImage' => Livewire::test(ComposePost::class)->set('inlineImage', $avif()),
        ];

        foreach ($results as $field => $component) {
            $this->assertStringContainsString('could not be read', (string) $component->errors()->first($field), $field);
        }

        $this->assertEmpty(Storage::disk('public')->allFiles());
    }

    public static function unreadableImages(): array
    {
        return [
            'truncated PNG' => ['a.png', fn () => substr(ImageFixtures::blankPng(50, 50), 0, 60)],
            'truncated WebP' => ['a.webp', fn () => substr(ImageFixtures::transparentWebp(50, 50), 0, 40)],
            'animated WebP' => ['a.webp', fn () => ImageFixtures::animatedWebp()],
        ];
    }

    #[DataProvider('unreadableImages')]
    public function test_an_image_with_a_good_header_but_unreadable_pixels_gets_a_message(string $name, \Closure $bytes): void
    {
        $file = UploadedFile::fake()->createWithContent($name, $bytes());
        $this->assertNotFalse(getimagesize($file->getRealPath()));

        $component = Livewire::actingAs(User::factory()->create())
            ->test(ComposePost::class)
            ->set('form.body', 'hello')
            ->set('media', [$file])
            ->call('save')
            ->assertHasErrors('media.0');

        $this->assertStringContainsString('could not be read', $component->errors()->first('media.0'));
        $this->assertSame(0, Post::count());
    }

    public function test_avatars_and_site_images_have_the_same_pixel_limit(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        Volt::test('profile.update-avatar-form')
            ->set('avatar', $this->hugeImage())->call('updateAvatar')->assertHasErrors('avatar');
        Livewire::test(AdminUsers::class)->call('edit', $admin->id)
            ->set('editingAvatar', $this->hugeImage())->call('update')->assertHasErrors('editingAvatar');
        Livewire::test(AdminMedia::class)
            ->set('logo', $this->hugeImage())->call('saveLogo')->assertHasErrors('logo');
        Livewire::test(AdminMedia::class)
            ->set('ogImage', $this->hugeImage())->call('saveOgImage')->assertHasErrors('ogImage');

        $this->assertNull($admin->fresh()->avatar_path);
        $this->assertEmpty(Storage::disk('public')->allFiles());
    }

    public function test_a_failed_avatar_write_keeps_the_old_avatar(): void
    {
        $user = User::factory()->create();
        $user->setAvatar(UploadedFile::fake()->image('old.jpg'));
        $old = $user->avatar_path;
        $disk = \Mockery::mock(Storage::disk('public'));
        $disk->shouldReceive('put')->andReturnFalse();
        Storage::set('public', $disk);

        try {
            $user->setAvatar(UploadedFile::fake()->image('new.jpg'));
            $this->fail('The failed write went unnoticed.');
        } catch (UnableToWriteFile) {
            $this->assertSame($old, $user->fresh()->avatar_path);
            $this->assertTrue($disk->exists($old));
        }
    }
}
