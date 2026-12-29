@props(['items', 'editContext' => false, 'post' => null, 'priority' => false])

@php
    $count = $items->count();
    $alts = \App\Models\Post::mediaAlts($items, $post);
    $single = $count === 1;
    $mediaClasses = [
        'w-full',
        'h-full object-cover' => ! $single,
        'max-h-[85vh] object-contain' => $single,
    ];
    // Drawn widths: 768px on the post page, up to 822px on a meme card. Two-up tiles crop
    // to a square, so a 3:2 photo has to be 1.5 times as wide as its tile to fill it.
    $sizes = fn (bool $wide) => match (true) {
        $single => '(min-width: 864px) 822px, calc(100vw - 32px)',
        $wide => '(min-width: 864px) 1233px, calc(150vw - 48px)',
        default => '(min-width: 864px) 617px, calc(75vw - 24px)',
    };
@endphp

<x-media-viewer :items="$items" :alts="$alts" :post="$post" class="mt-2">
<x-slot:thumbs>
    <div
        @class([
            'grid gap-1 overflow-hidden rounded-lg',
            'grid-cols-1' => $single,
            'grid-cols-2' => $count >= 2,
        ])>
        @foreach ($items->take(4) as $index => $item)
            @php
                $remaining = $loop->last ? $count - $loop->count : 0;
                $eager = $priority && $loop->first;
                $wide = $count === 3 && $index === 2;
            @endphp
            <button
                type="button"
                wire:ignore
                @class([
                    'relative overflow-hidden bg-editorial-elevated focus-visible:outline-offset-[-4px]',
                    'col-span-2' => $wide,
                    'aspect-square' => ! $single,
                ])
                x-on:click="show({{ $index }})"
                aria-label="{{ $item->isVideo() ? 'Play video' : 'View image' }} {{ $index + 1 }} of {{ $count }}"
            >
                @if ($item->isVideo())
                    <video src="{{ $item->url() }}" @class($mediaClasses) muted preload="metadata"></video>
                    <x-play-icon />
                @else
                    <x-responsive-image :src="$item->url()" :srcset="$item->fullSrcset()" :sizes="$sizes($wide)" :alt="$alts[$index]"
                        :loading="$eager ? 'eager' : 'lazy'" :fetchpriority="$eager ? 'high' : null"
                        @class($mediaClasses) />
                @endif

                {{-- Count the items beyond the visible thumbnails. --}}
                @if ($remaining > 0)
                    <span class="absolute inset-0 flex items-center justify-center bg-black/60 text-xl font-semibold text-white">+{{ $remaining }}</span>
                @endif
            </button>
        @endforeach
    </div>

</x-slot:thumbs>

    {{-- Captions: one image gets a line under it; several get a numbered list.
         Hidden with the images while an NSFW post is unrevealed. --}}
    @if ($items->contains(fn ($item) => filled($item->caption)))
        <div x-show="revealed" class="mt-2 text-sm italic text-editorial-body">
            @if ($count === 1)
                <p>{{ $items->first()->caption }}</p>
            @else
                <ol class="space-y-0.5 list-none">
                    @foreach ($items as $item)
                        @if (filled($item->caption))
                            <li><span class="not-italic text-editorial-muted">{{ $loop->iteration }}.</span> {{ $item->caption }}</li>
                        @endif
                    @endforeach
                </ol>
            @endif
        </div>
    @endif

    {{-- Caption and delete controls (edit context) --}}
    @if ($editContext && $post?->canEdit(auth()->user()))
        <div class="mt-2 space-y-1">
            @foreach ($items as $item)
                <div wire:key="media-controls-{{ $item->id }}" class="flex items-center gap-2">
                    <span class="w-5 text-xs text-editorial-muted text-right">#{{ $loop->iteration }}</span>
                    <input type="text" wire:model="captions.{{ $item->id }}" maxlength="500"
                        wire:keydown.enter.prevent="saveCaption({{ $item->id }})"
                        placeholder="Caption (optional)" aria-label="Caption for item {{ $loop->iteration }}"
                        class="flex-1 min-w-0 text-xs site-field py-1 px-2" />
                    <button type="button" wire:click="saveCaption({{ $item->id }})"
                        class="text-xs text-editorial-accent hover:underline">Save</button>
                    <button type="button"
                        wire:click="removeItem({{ $item->id }})"
                        wire:confirm="Remove this media?"
                        class="text-xs text-editorial-danger hover:underline">
                        Remove
                    </button>
                </div>
                <x-input-error :messages="$errors->get('captions.'.$item->id)" class="ml-7" />
            @endforeach
        </div>
    @endif
</x-media-viewer>
