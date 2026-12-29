<?php

use App\Rules\UploadedImage;
use Illuminate\Support\Facades\Auth;
use Livewire\Volt\Component;
use Livewire\WithFileUploads;

new class extends Component
{
    use WithFileUploads;

    public $avatar = null;

    public function updateAvatar(): void
    {
        $this->validate([
            'avatar' => ['required', 'bail', 'image', 'max:5120', UploadedImage::Processable],
        ]);

        Auth::user()->setAvatar($this->avatar);

        $this->reset('avatar');
        $this->dispatch('avatar-updated');
    }

    public function removeAvatar(): void
    {
        Auth::user()->clearAvatar();

        $this->dispatch('avatar-updated');
    }
}; ?>

<section>
    <header>
        <h2 class="text-lg font-medium text-editorial-heading">{{ __('Avatar') }}</h2>
        <p class="mt-1 text-sm text-editorial-body">{{ __('A picture shown next to your posts.') }}</p>
    </header>

    <form wire:submit="updateAvatar" class="mt-6 space-y-6">
        <div class="flex items-center gap-4">
            @if ($avatar && str_starts_with((string) $avatar->getMimeType(), 'image/') && $avatar->isPreviewable())
                <img src="{{ $avatar->temporaryUrl() }}" class="h-16 w-16 rounded-full object-cover" alt="" />
            @elseif (auth()->user()->avatar_url)
                <img src="{{ auth()->user()->avatar_url }}" class="h-16 w-16 rounded-full object-cover" alt="" />
            @else
                <div class="h-16 w-16 rounded-full bg-editorial-accent-strong text-white flex items-center justify-center font-semibold">
                    {{ auth()->user()->initials() }}
                </div>
            @endif

            <input type="file" wire:model="avatar" accept="image/*" class="text-sm" />
        </div>
        <x-input-error class="mt-2" :messages="$errors->get('avatar')" />

        <div class="flex items-center gap-4">
            <x-primary-button>{{ __('Save') }}</x-primary-button>

            @if (auth()->user()->avatar_path)
                <button type="button" wire:click="removeAvatar"
                    class="min-h-11 text-sm text-editorial-muted hover:text-editorial-danger">{{ __('Remove') }}</button>
            @endif

            <x-action-message class="me-3" on="avatar-updated">{{ __('Saved.') }}</x-action-message>
        </div>
    </form>
</section>
