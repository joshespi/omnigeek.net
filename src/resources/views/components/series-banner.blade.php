@props(['series', 'position', 'total'])

{{-- Links to a series, showing its cover, name and where the current post sits in it. --}}
<a href="{{ route('series.show', $series) }}" wire:navigate
    {{ $attributes->class('group flex items-center gap-4') }}>
    @if ($series->cover_path)
        <img src="{{ $series->coverUrl() }}" alt="" class="h-14 w-24 shrink-0 rounded object-cover object-top sm:h-16 sm:w-28">
    @else
        <x-series-icon class="h-8 w-8 shrink-0 text-editorial-accent" />
    @endif
    <span class="min-w-0 flex-1">
        <span class="editorial-eyebrow block">Series · Part {{ $position }} of {{ $total }}</span>
        <span class="mt-1 block font-display text-lg font-bold leading-snug text-editorial-heading [overflow-wrap:anywhere] group-hover:text-editorial-accent sm:text-xl">{{ $series->name }}</span>
    </span>
    <span class="hidden shrink-0 text-sm font-semibold text-editorial-accent sm:block">View series <span aria-hidden="true">→</span></span>
</a>
