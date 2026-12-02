@props(['items', 'post' => null, 'priority' => false])

@php
    $count = $items->count();
    $alts = \App\Models\Post::mediaAlts($items, $post);
    $item = $items->first();
    $remaining = $count - 1;
    // Covers crop to landscape; anchor to the top so poster titles and faces survive.
    $mediaClasses = 'absolute inset-0 h-full w-full object-cover object-[50%_8%]';
@endphp

{{-- The first item only, plus a "+N" badge; clicking opens the full set in the lightbox. --}}
<x-media-viewer :items="$items" :alts="$alts" :post="$post" fill class="editorial-cover">
<x-slot:thumbs>
    <button
        type="button"
        wire:ignore
        class="relative h-full w-full overflow-hidden bg-editorial-elevated focus-visible:outline-offset-[-4px]"
        x-on:click="show(0)"
        aria-label="{{ $item->isVideo() ? 'Play video' : 'View image' }} 1 of {{ $count }}"
    >
        @if ($item->isVideo())
            <video src="{{ $item->url() }}" class="{{ $mediaClasses }}" muted preload="{{ $priority ? 'metadata' : 'none' }}"></video>
            <x-play-icon />
        @else
            <img src="{{ $item->url() }}" alt="{{ $alts[0] }}" loading="{{ $priority ? 'eager' : 'lazy' }}"
                @if ($priority) fetchpriority="high" @endif
                class="{{ $mediaClasses }}" />
        @endif

        @if ($remaining > 0)
            <span class="absolute bottom-3 end-3 rounded-md bg-black/60 px-2 py-1 text-sm font-semibold text-white">+{{ $remaining }}</span>
        @endif
    </button>
</x-slot:thumbs>
</x-media-viewer>
