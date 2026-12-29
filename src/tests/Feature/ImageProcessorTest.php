<?php

namespace Tests\Feature;

use App\Support\ImageProcessor;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\ImageManager;
use Tests\Support\ImageFixtures;
use Tests\TestCase;

class ImageProcessorTest extends TestCase
{
    private function storedWidth(string $path): int
    {
        return (new ImageManager(Driver::class))
            ->decode(Storage::disk('public')->get($path))
            ->width();
    }

    public function test_it_downscales_an_oversized_image_to_the_max_width(): void
    {
        Storage::fake('public');
        $file = UploadedFile::fake()->image('big.jpg', 2400, 1800);

        $path = ImageProcessor::compress($file, 'uploads', 1600);

        $this->assertSame(1600, $this->storedWidth($path));
    }

    public function test_it_leaves_a_small_image_at_its_own_size(): void
    {
        Storage::fake('public');
        $file = UploadedFile::fake()->image('small.jpg', 400, 300);

        $path = ImageProcessor::compress($file, 'uploads', 1600);

        $this->assertSame(400, $this->storedWidth($path));
    }

    public function test_png_stays_png_and_jpeg_stays_jpg(): void
    {
        Storage::fake('public');

        $png = ImageProcessor::compress(UploadedFile::fake()->image('a.png', 100, 100), 'uploads', 512);
        $jpg = ImageProcessor::compress(UploadedFile::fake()->image('b.jpg', 100, 100), 'uploads', 512);

        $this->assertStringEndsWith('.png', $png);
        $this->assertStringEndsWith('.jpg', $jpg);
    }

    public function test_compress_to_writes_the_exact_path(): void
    {
        Storage::fake('public');

        ImageProcessor::compressTo(UploadedFile::fake()->image('x.png', 1000, 600), 'site/og-default.png', 1200);

        Storage::disk('public')->assertExists('site/og-default.png');
    }

    public function test_an_animated_gif_is_stored_unchanged_for_posts(): void
    {
        Storage::fake('public');
        $gif = ImageFixtures::animatedGif();

        $path = ImageProcessor::storeForPost(UploadedFile::fake()->createWithContent('evil.php', $gif));

        $this->assertMatchesRegularExpression('#^uploads/[A-Za-z0-9]{40}\.gif$#', $path);
        $this->assertSame($gif, Storage::disk('public')->get($path));
        $this->assertTrue(ImageProcessor::isAnimatedGif(Storage::disk('public')->path($path)));
    }

    public function test_a_still_gif_becomes_a_png_for_posts_and_keeps_transparency(): void
    {
        Storage::fake('public');
        $file = UploadedFile::fake()->createWithContent('still.gif', ImageFixtures::stillGif());

        $path = ImageProcessor::storeForPost($file);

        $this->assertStringEndsWith('.png', $path);
        $this->assertSame(127, $this->storedAlpha($path));
    }

    public function test_a_transparent_webp_stays_webp_for_posts_and_keeps_its_alpha(): void
    {
        Storage::fake('public');
        $file = UploadedFile::fake()->createWithContent('clear.webp', ImageFixtures::transparentWebp(2000, 20));

        $path = ImageProcessor::storeForPost($file);

        $this->assertStringEndsWith('.webp', $path);
        $this->assertSame('image/webp', Storage::disk('public')->mimeType($path));
        $this->assertSame(1600, $this->storedWidth($path));
        $this->assertSame(127, $this->storedAlpha($path));
    }

    public function test_compress_turns_an_animated_gif_into_a_still_jpeg(): void
    {
        Storage::fake('public');
        $file = UploadedFile::fake()->createWithContent('a.gif', ImageFixtures::animatedGif());

        $path = ImageProcessor::compress($file, 'avatars', 512);

        $this->assertStringEndsWith('.jpg', $path);
        $this->assertSame('image/jpeg', Storage::disk('public')->mimeType($path));
    }

    public function test_a_truncated_or_fake_gif_is_not_animated(): void
    {
        $gif = ImageFixtures::animatedGif();

        foreach (['', 'GIF89a', 'GIF89a<?php echo 1;', substr($gif, 0, 30), ImageFixtures::stillGif()] as $contents) {
            $file = UploadedFile::fake()->createWithContent('a.gif', $contents);
            $this->assertFalse(ImageProcessor::isAnimatedGif($file->getRealPath()));
        }
    }

    public function test_a_sideways_photo_is_turned_upright_and_scaled_by_its_final_width(): void
    {
        Storage::fake('public');
        $file = UploadedFile::fake()->createWithContent('phone.jpg', ImageFixtures::sidewaysJpeg(400, 200));

        $path = ImageProcessor::compress($file, 'uploads', 100);

        [$width, $height] = getimagesize(Storage::disk('public')->path($path));
        $this->assertSame([100, 200], [$width, $height]);
    }

    public function test_the_memory_limit_is_raised_only_while_processing(): void
    {
        Storage::fake('public');
        $before = ini_get('memory_limit');
        ini_set('memory_limit', '256M');

        try {
            // About 39 megapixels. Reading this PNG needs more than 256 MB.
            $file = UploadedFile::fake()->createWithContent('big.png', ImageFixtures::blankPng(7300, 5400));
            $path = ImageProcessor::storeForPost($file);

            $this->assertSame(1600, $this->storedWidth($path));
            $this->assertSame('256M', ini_get('memory_limit'));
        } finally {
            ini_set('memory_limit', $before);
        }
    }

    private function storedAlpha(string $path): int
    {
        $image = imagecreatefromstring(Storage::disk('public')->get($path));

        return imagecolorsforindex($image, imagecolorat($image, 0, 0))['alpha'];
    }
}
