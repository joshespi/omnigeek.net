@props(['items', 'post' => null, 'priority' => false])

@php
    $count = $items->count();
    $alts = \App\Models\Post::mediaAlts($items, $post);
    $item = $items->first();
    $remaining = $count - 1;
    // Covers crop to landscape; anchor to the top so poster titles and faces survive.
    $mediaClasses = 'absolute inset-0 h-full w-full object-cover object-[50%_8%]';
    // Drawn widths from .site-container and .editorial-grid. Only the featured card has
    // $priority: it spans the grid, then sits beside its text from md, at least 21rem high.
    $sizes = $priority
        ? '(min-width: 1280px) 730px, (min-width: 768px) max(600px, calc((100vw - 48px) * 0.6)), calc(100vw - 32px)'
        : null;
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
            <x-responsive-image :src="$item->url()" :srcset="$item->cardSrcset()" :sizes="$sizes" :alt="$alts[0]"
                :loading="$priority ? 'eager' : 'lazy'" :fetchpriority="$priority ? 'high' : null"
                :class="$mediaClasses" />
        @endif

        @if ($remaining > 0)
            <span class="absolute bottom-3 end-3 rounded-md bg-black/60 px-2 py-1 text-sm font-semibold text-white">+{{ $remaining }}</span>
        @endif
    </button>
</x-slot:thumbs>
</x-media-viewer>
