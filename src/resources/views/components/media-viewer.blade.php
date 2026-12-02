@props(['items', 'alts', 'post' => null, 'fill' => false])

@php
    $nsfw = (bool) ($post?->nsfw);
@endphp

{{-- Shared state and lightbox for post-gallery and post-cover. The `thumbs` slot holds
     the thumbnails (blurred here while NSFW is unrevealed), the default slot anything
     after them; they open the viewer with show(index). $alts comes from Post::mediaAlts(). --}}
<div
    x-data="{
        open: false,
        current: 0,
        revealed: {{ \Illuminate\Support\Js::from(! $nsfw) }},
        items: {{ $items->map(fn($i, $n) => ['url' => $i->url(), 'type' => $i->type, 'alt' => $alts[$n], 'caption' => $i->caption])->toJson() }},
        init() {
            this.$watch('open', () => this.pauseVideos());
            this.$watch('current', () => this.pauseVideos());
        },
        pauseVideos() { this.$root.querySelectorAll('video').forEach(v => v.pause()); },
        show(index) { if (! this.revealed) return; this.current = index; this.open = true; },
        prev() { this.current = (this.current - 1 + this.items.length) % this.items.length; },
        next() { this.current = (this.current + 1) % this.items.length; },
    }"
    x-on:keydown.left.window="open && prev()"
    x-on:keydown.right.window="open && next()"
    x-on:keydown.escape.window="open = false"
    {{ $attributes }}
>
    <div @class(['relative', 'h-full' => $fill])>
        @if ($nsfw)
            {{-- NSFW gate: blur the thumbnails until the viewer clicks to reveal. --}}
            <button type="button" x-show="! revealed" x-on:click="revealed = true"
                class="absolute inset-0 z-10 flex flex-col items-center justify-center gap-1 rounded-lg bg-black/70 text-white">
                <span class="text-sm font-semibold tracking-wide">NSFW</span>
                <span class="text-xs text-white/80">Click to reveal</span>
            </button>
        @endif
        {{-- Blur is an inline style, not a Tailwind class: a `blur-*` class used only
             inside this dynamic x-bind would be purged from the compiled CSS. --}}
        <div
            @if ($nsfw)
                x-bind:style="revealed ? '' : 'filter: blur(28px);'"
                x-bind:class="revealed ? '' : 'pointer-events-none select-none'"
            @endif
            @class(['overflow-hidden', 'h-full' => $fill])>
            {{ $thumbs }}
        </div>
    </div>

    {{ $slot }}

    {{-- Lightbox --}}
    <div
        x-show="open"
        x-cloak
        x-trap.noscroll="open"
        role="dialog"
        aria-modal="true"
        aria-label="Media viewer"
        class="fixed inset-0 z-50 bg-black/90 flex items-center justify-center"
        x-on:click.self="open = false"
    >
        {{-- Close --}}
        <button type="button" x-on:click="open = false" aria-label="Close"
            class="absolute top-4 right-4 text-white/70 hover:text-white text-3xl leading-none">&times;</button>

        {{-- Prev --}}
        <button type="button" x-show="items.length > 1" x-on:click="prev()" aria-label="Previous"
            class="absolute left-4 text-white/70 hover:text-white text-3xl leading-none px-2">&#8249;</button>

        {{-- Media --}}
        <div class="max-w-4xl w-full max-h-screen px-16 flex items-center justify-center">
            <template x-if="open">
                <div class="w-full">
                    <template x-if="items[current].type === 'video'">
                        <video :src="items[current].url" controls class="max-h-[85vh] w-full rounded-lg"></video>
                    </template>
                    <template x-if="items[current].type !== 'video'">
                        <img :src="items[current].url" :alt="items[current].alt" class="max-h-[85vh] w-full object-contain rounded-lg" />
                    </template>
                    <p x-show="items[current].caption" x-text="items[current].caption" class="mt-2 text-center text-sm italic text-white/80"></p>
                </div>
            </template>
        </div>

        {{-- Next --}}
        <button type="button" x-show="items.length > 1" x-on:click="next()" aria-label="Next"
            class="absolute right-4 text-white/70 hover:text-white text-3xl leading-none px-2">&#8250;</button>

        {{-- Dots --}}
        <div x-show="items.length > 1" class="absolute bottom-4 flex gap-1.5">
            <template x-for="(item, i) in items" :key="i">
                <button type="button" x-on:click="current = i" :aria-label="'Go to item ' + (i + 1)"
                    :class="current === i ? 'bg-white' : 'bg-white/40'"
                    class="w-2 h-2 rounded-full transition-colors"></button>
            </template>
        </div>
    </div>
</div>
