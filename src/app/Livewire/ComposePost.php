<?php

namespace App\Livewire;

use App\Livewire\Concerns\HandlesInlineImageUpload;
use App\Livewire\Forms\PostForm;
use App\Support\PostFormOptions;
use App\Support\PostMediaHandler;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Validate;
use Livewire\Component;
use Livewire\WithFileUploads;

class ComposePost extends Component
{
    use HandlesInlineImageUpload, WithFileUploads;

    public PostForm $form;

    #[Validate(['media' => 'array', 'media.*' => PostMediaHandler::UPLOAD_RULE])]
    public array $media = [];

    public bool $showPreview = false;

    #[Locked]
    public bool $opened = false;

    // The layout mounts this form, closed, on every signed-in page.
    #[On('open-compose')]
    public function open(): void
    {
        $this->opened = true;
    }

    public function togglePreview(): void
    {
        $this->showPreview = ! $this->showPreview;
    }

    public function save(): void
    {
        abort_unless(auth()->check(), 403);

        $this->validate();

        // posts:announce emails subscribers once the post is live.
        $this->form->save(media: $this->media, draft: false);

        $this->reset('media');
        $this->form->reset();
        $this->opened = false;
        $this->showPreview = false;

        $this->dispatch('post-created');
        $this->dispatch('close-compose');
        $this->dispatchTextSaved();
    }

    public function saveDraft(): void
    {
        abort_unless(auth()->check(), 403);

        $this->validate();

        $post = $this->form->save(media: $this->media, draft: true);

        $this->dispatchTextSaved();

        // The draft's own page is where it can be edited, given media and published.
        $this->redirect(route('posts.show', $post), navigate: true);
    }

    // Tells the browser to drop its unsaved copy (js/unsaved-text.js).
    private function dispatchTextSaved(): void
    {
        $this->dispatch('text-saved', user: auth()->id(), post: 'new');
    }

    public function render()
    {
        return view('livewire.compose-post', $this->opened ? PostFormOptions::forRender() : PostFormOptions::none());
    }
}
