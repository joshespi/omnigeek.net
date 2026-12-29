<?php

namespace App\Support;

use App\Models\Post;
use App\Models\PostMedia;
use App\Rules\UploadedImage;
use Illuminate\Http\UploadedFile;
use Throwable;

class PostMediaHandler
{
    // An image the processor can't handle has to be refused here, during validation:
    // a failure later on is an error page, not a message.
    public const UPLOAD_RULE = [
        'bail',
        'file',
        'max:51200',
        'mimes:jpg,jpeg,png,gif,webp,mp4,webm,mov',
        UploadedImage::Processable,
    ];

    /** Store one uploaded file and attach it to the post, after its existing media. */
    public static function attach(Post $post, UploadedFile $file): PostMedia
    {
        return static::attachStored($post, [static::store($file)])[0];
    }

    /** @param  iterable<UploadedFile>  $files */
    public static function attachMany(Post $post, iterable $files): void
    {
        static::attachStored($post, static::storeAll($files));
    }

    /**
     * Store the files without attaching them yet. Encoding takes seconds, so do this
     * before opening a transaction, and discard() the result if that fails.
     *
     * @param  iterable<UploadedFile>  $files
     * @return list<array{path: string, type: string}>
     */
    public static function storeAll(iterable $files): array
    {
        $stored = [];

        try {
            foreach ($files as $file) {
                $stored[] = static::store($file);
            }
        } catch (Throwable $e) {
            static::discard($stored);

            throw $e;
        }

        return $stored;
    }

    /**
     * @param  list<array{path: string, type: string}>  $stored
     * @return list<PostMedia>
     */
    public static function attachStored(Post $post, array $stored): array
    {
        $sortOrder = (int) $post->media()->max('sort_order');

        return array_map(function (array $attributes) use ($post, &$sortOrder): PostMedia {
            return $post->media()->create([...$attributes, 'sort_order' => ++$sortOrder]);
        }, $stored);
    }

    /** @param  list<array{path: string, type: string}>  $stored */
    public static function discard(array $stored): void
    {
        foreach ($stored as ['path' => $path]) {
            ImageVariants::deleteImage(ImageProcessor::POST_DIRECTORY, $path);
        }
    }

    /** @return array{path: string, type: string} */
    private static function store(UploadedFile $file): array
    {
        $isVideo = str_starts_with((string) $file->getMimeType(), 'video/');

        return [
            'path' => $isVideo
                ? ImageProcessor::storeUnchanged($file, ImageProcessor::POST_DIRECTORY.'/'.$file->hashName())
                : ImageProcessor::storeForPost($file),
            'type' => $isVideo ? 'video' : 'image',
        ];
    }
}
