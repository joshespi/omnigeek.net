<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\Exceptions\DecoderException;
use Intervention\Image\ImageManager;
use Intervention\Image\Interfaces\ImageInterface;
use League\Flysystem\UnableToWriteFile;

class ImageProcessor
{
    // Tallest or widest image the WebP format can hold.
    public const WEBP_MAX_SIDE = 16383;

    // Enforced by the UploadedImage rule before anything is decoded.
    public const MAX_PIXELS = 40_000_000;

    // What this PHP's GD can read. Anything else (AVIF) is a fatal error, not an exception.
    private const READABLE_TYPES = [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF, IMAGETYPE_WEBP, IMAGETYPE_BMP];

    private const QUALITY = 82;

    // Post media and inline images.
    public const POST_DIRECTORY = 'uploads';

    private const POST_WIDTH = 1600;

    // GD holds 4 bytes per pixel, and 8 while reading a PNG: about 305 MB at
    // MAX_PIXELS, which doesn't fit in the site's normal 256 MB.
    private const DECODE_MEMORY = 340 * 1024 * 1024;

    /** Always produces a still image: PNG stays PNG, everything else becomes JPEG. */
    public static function compress(UploadedFile $file, string $dir, int $maxWidth): string
    {
        $extension = $file->getMimeType() === 'image/png' ? 'png' : 'jpg';
        $path = self::randomPath($dir, $extension);

        self::compressTo($file, $path, $maxWidth);

        return $path;
    }

    /** For post media and inline images: keeps GIF animation and transparency. */
    public static function storeForPost(UploadedFile $file): string
    {
        if (self::isAnimatedGif($file->getRealPath()) && self::canDecodeGif($file->getRealPath())) {
            return self::storeUnchanged($file, self::randomPath(self::POST_DIRECTORY, 'gif'));
        }

        $path = self::randomPath(self::POST_DIRECTORY, match ($file->getMimeType()) {
            'image/png', 'image/gif' => 'png',
            'image/webp' => 'webp',
            default => 'jpg',
        });

        self::compressTo($file, $path, self::POST_WIDTH);

        return $path;
    }

    /**
     * Width and height as displayed, from the file's header. Null if it isn't an image.
     *
     * @return array{int, int}|null
     */
    public static function displaySize(string $file): ?array
    {
        $size = @getimagesize($file);

        if (! $size || $size[0] < 1 || $size[1] < 1) {
            return null;
        }

        $exif = $size[2] === IMAGETYPE_JPEG ? @exif_read_data($file) : false;
        $sideways = (int) ($exif['Orientation'] ?? 0) >= 5;

        return $sideways ? [$size[1], $size[0]] : [$size[0], $size[1]];
    }

    /**
     * Still WebP copies at the given widths, decoding the file only once.
     *
     * @param  array<int, int>  $widths
     * @return array<int, string> encoded images, under the same keys as $widths
     */
    public static function webpCopies(string $file, array $widths): array
    {
        arsort($widths);

        return self::withDecodeMemory(function () use ($file, $widths): array {
            $image = self::decodeScaled($file, max($widths));

            // Widest first: each copy is scaled down from the one before.
            return array_map(
                fn (int $width) => (string) $image->scaleDown(width: $width)->encodeUsingFileExtension('webp', quality: self::QUALITY),
                $widths,
            );
        });
    }

    /** Whether the processor can read the pixels, not just the header. Check MAX_PIXELS first. */
    public static function canDecode(string $file): bool
    {
        $type = @exif_imagetype($file);

        if (! in_array($type, self::READABLE_TYPES, true)) {
            return false;
        }

        if ($type === IMAGETYPE_GIF) {
            return self::canDecodeGif($file);
        }

        try {
            // A bool, not the image: the memory limit can't drop back while the image is held.
            return self::withDecodeMemory(fn (): bool => (bool) self::manager()->decodePath($file));
        } catch (DecoderException) {
            return false;
        }
    }

    /** GD reads only the first frame, so this stays cheap for long animations. */
    private static function canDecodeGif(string $file): bool
    {
        return @imagecreatefromgif($file) !== false;
    }

    /**
     * Walks the GIF's blocks until a second frame turns up, skipping over the
     * pixel data instead of loading or decoding it.
     */
    public static function isAnimatedGif(string $file): bool
    {
        $stream = @fopen($file, 'rb');

        if ($stream === false) {
            return false;
        }

        try {
            $header = (string) fread($stream, 13);

            if (strlen($header) < 13 || ! in_array(substr($header, 0, 6), ['GIF87a', 'GIF89a'], true)) {
                return false;
            }

            self::skipGifColorTable($stream, ord($header[10]));

            $frames = 0;

            while (true) {
                switch (fread($stream, 1)) {
                    case "\x21": // extension: label byte, then data
                        fseek($stream, 1, SEEK_CUR);
                        break;

                    case "\x2C": // frame: descriptor, optional color table, code size byte, then data
                        if (++$frames > 1) {
                            return true;
                        }

                        $descriptor = (string) fread($stream, 9);

                        if (strlen($descriptor) < 9) {
                            return false;
                        }

                        self::skipGifColorTable($stream, ord($descriptor[8]));
                        fseek($stream, 1, SEEK_CUR);
                        break;

                    default: // trailer, end of file or garbage
                        return false;
                }

                // Data is a run of length-prefixed blocks ending in an empty one.
                while (! in_array($length = fread($stream, 1), ["\0", '', false], true)) {
                    fseek($stream, ord($length), SEEK_CUR);
                }
            }
        } finally {
            fclose($stream);
        }
    }

    /** @param  resource  $stream */
    private static function skipGifColorTable($stream, int $flags): void
    {
        if ($flags & 0x80) {
            fseek($stream, 3 * 2 ** (($flags & 0x07) + 1), SEEK_CUR);
        }
    }

    private static function randomPath(string $dir, string $extension): string
    {
        return $dir.'/'.Str::random(40).'.'.$extension;
    }

    public static function storeUnchanged(UploadedFile $file, string $path): string
    {
        $file->storeAs(dirname($path), basename($path), 'public');

        // Livewire's uploads return the path even when the write failed.
        if (! Storage::disk('public')->exists($path)) {
            throw UnableToWriteFile::atLocation($path);
        }

        return $path;
    }

    public static function compressTo(UploadedFile $file, string $path, int $maxWidth): void
    {
        $encoded = self::withDecodeMemory(function () use ($file, $path, $maxWidth): string {
            $image = self::decodeScaled($file->getRealPath(), $maxWidth);
            $extension = pathinfo($path, PATHINFO_EXTENSION);

            return (string) ($extension === 'png'
                ? $image->encodeUsingFileExtension('png')
                : $image->encodeUsingFileExtension($extension, quality: self::QUALITY));
        });

        // The disk reports a failed write by returning false, not by throwing.
        if (! Storage::disk('public')->put($path, $encoded)) {
            throw UnableToWriteFile::atLocation($path);
        }
    }

    private static function manager(): ImageManager
    {
        return new ImageManager(Driver::class, autoOrientation: false, decodeAnimation: false);
    }

    private static function decodeScaled(string $file, int $maxWidth): ImageInterface
    {
        $image = self::manager()->decodePath($file);

        // Rotating needs a second full copy in memory, so shrink first. Orientations
        // 5-8 turn the image on its side: the stored height becomes the width.
        $sideways = (int) $image->exif('IFD0.Orientation') >= 5;

        return $image
            ->scaleDown(width: $sideways ? null : $maxWidth, height: $sideways ? $maxWidth : null)
            ->orient();
    }

    /**
     * Raises the memory limit for one image, then puts it back.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    private static function withDecodeMemory(callable $callback): mixed
    {
        $limit = (string) ini_get('memory_limit');
        $needed = memory_get_usage(true) + self::DECODE_MEMORY;
        $raise = $limit !== '-1' && ini_parse_quantity($limit) < $needed;

        if ($raise) {
            ini_set('memory_limit', (string) $needed);
        }

        try {
            return $callback();
        } finally {
            if ($raise) {
                ini_set('memory_limit', $limit);
            }
        }
    }
}
