<?php

namespace App\Rules;

use App\Support\ImageProcessor;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;

/**
 * Refuses images that ImageProcessor could not handle. Files that aren't images
 * (videos) pass; the type itself is checked by the `image` and `mimes` rules.
 *
 * An enum because, unlike a class instance, a case can be used in a constant
 * (PostMediaHandler::UPLOAD_RULE) and so in Livewire's #[Validate] attribute.
 */
enum UploadedImage implements ValidationRule
{
    case Processable;

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! $value instanceof UploadedFile || ! str_starts_with((string) $value->getMimeType(), 'image/')) {
            return;
        }

        // Reads only the header, so an oversized image is never decoded.
        $size = ImageProcessor::displaySize($value->getRealPath());

        if ($size === null) {
            $fail('This image could not be read. It may be damaged.');

            return;
        }

        if ($size[0] * $size[1] > ImageProcessor::MAX_PIXELS) {
            $fail(sprintf(
                'This image is too large (%d x %d pixels). Resize it to %d megapixels or less and try again.',
                $size[0],
                $size[1],
                ImageProcessor::MAX_PIXELS / 1_000_000,
            ));

            return;
        }

        // A good header can sit on damaged pixels, and GD can't read animated WebP or AVIF at all.
        if (! ImageProcessor::canDecode($value->getRealPath())) {
            $fail('This image could not be read. It may be damaged, or an animated WebP or AVIF, which are not supported.');
        }
    }
}
