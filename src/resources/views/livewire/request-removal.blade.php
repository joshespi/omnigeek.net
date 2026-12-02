<div class="site-container max-w-xl py-10">
    <h1 class="page-title mb-3">Request a removal</h1>
    <p class="mb-6 text-editorial-body">
        If your name, your words or an image of you appears in a post here and you would rather it didn't,
        tell us. We can blur a name, change it, or take the content down.
    </p>

    @if ($done)
        <div class="editorial-panel p-6 text-center">
            <p class="text-editorial-heading">Thank you. Your request has been sent and someone will look at it.</p>
            <a href="{{ route('home') }}" wire:navigate class="mt-3 inline-block text-sm text-editorial-accent hover:underline">Back to feed</a>
        </div>
    @else
        <form wire:submit="save" class="editorial-panel p-6 space-y-5">
            @if ($post)
                <div class="rounded-md bg-editorial-elevated px-3 py-2 text-sm text-editorial-body">
                    About:
                    <a href="{{ route('posts.show', $post) }}" wire:navigate class="font-medium text-editorial-accent hover:underline">
                        {{ $post->preview(80) ?? 'a post' }}
                    </a>
                </div>
            @endif

            <div>
                <x-input-label :value="__('What is this about?')" />
                <div class="mt-2 space-y-2 text-sm">
                    @foreach ($kinds as $value => $label)
                        <label class="flex items-center gap-2 cursor-pointer">
                            <input type="radio" wire:model="kind" value="{{ $value }}" class="text-editorial-accent focus:ring-editorial-accent" />
                            <span class="text-editorial-body">{{ $label }}</span>
                        </label>
                    @endforeach
                </div>
                <x-input-error :messages="$errors->get('kind')" class="mt-1" />
            </div>

            <div>
                <x-input-label for="removal-details" :value="__('What should change?')" />
                <textarea wire:model="details" id="removal-details" rows="5"
                    placeholder="Which post or image, the name as it appears, and what you would like done."
                    class="mt-1 block w-full site-field shadow-sm"></textarea>
                <x-input-error :messages="$errors->get('details')" class="mt-1" />
            </div>

            <div>
                <x-input-label for="removal-name" :value="__('Your name (optional)')" />
                <x-text-input wire:model="name" id="removal-name" type="text" class="mt-1 block w-full" />
                <x-input-error :messages="$errors->get('name')" class="mt-1" />
            </div>

            <div>
                <x-input-label for="removal-email" :value="__('Email (optional)')" />
                <x-text-input wire:model="email" id="removal-email" type="email" class="mt-1 block w-full" placeholder="you@example.com" />
                <p class="mt-1 text-xs text-editorial-muted">Only used to reply to this request.</p>
                <x-input-error :messages="$errors->get('email')" class="mt-1" />
            </div>

            {{-- Honeypot: off-screen and skipped by keyboards and screen readers. --}}
            <div class="absolute -left-[9999px]" aria-hidden="true">
                <label for="removal-website">Website</label>
                <input wire:model="website" id="removal-website" type="text" tabindex="-1" autocomplete="off" />
            </div>

            <x-primary-button>{{ __('Send request') }}</x-primary-button>
        </form>
    @endif
</div>
