<?php

namespace App\Livewire\Concerns;

use App\Rules\UploadedImage;
use App\Support\ImageProcessor;
use Illuminate\Support\Facades\Storage;

/**
 * Lets a markdown editor upload an image and get back a public URL to drop a
 * `![](url)` reference into the body. The host component must also use
 * Livewire\WithFileUploads. The file goes through the same pipeline as
 * gallery media (ImageProcessor): it is re-encoded, which strips embedded payloads,
 * except for animated GIFs, which are stored unchanged. The stored extension is
 * never taken from the filename.
 */
trait HandlesInlineImageUpload
{
    public $inlineImage = null;

    public function updatedInlineImage(): void
    {
        $this->authorizeInlineImageUpload();

        $this->validateOnly('inlineImage', [
            'inlineImage' => ['bail', 'image', 'max:51200', UploadedImage::Processable],
        ]);

        $path = ImageProcessor::storeForPost($this->inlineImage);

        $this->dispatch('inline-image-uploaded', url: Storage::disk('public')->url($path));

        $this->reset('inlineImage');
    }

    // Default: any authenticated user. Components rendered for every visitor
    // (e.g. PostEditor, mounted on every feed post) must override this to also
    // check ownership — the component being rendered is not itself a permission check.
    protected function authorizeInlineImageUpload(): void
    {
        abort_unless(auth()->check(), 403);
    }
}
