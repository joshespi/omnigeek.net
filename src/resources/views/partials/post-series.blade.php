@props(['series', 'posts', 'position', 'total', 'prev', 'next', 'current'])

@php
    // A short label for a post in the list: its title, else "Part N", else a body snippet.
    $label = fn ($p) => $p->title ?: ($p->series_part ? 'Part '.$p->series_part : $p->preview(60) ?? 'Untitled');
@endphp

<div
    x-data="{ open: false }"
    class="series-panel mb-6"
>
    <x-series-banner :series="$series" :position="$position" :total="$total" />

    {{-- Prev / next walk. Next is the filled button: it's where a reader who just finished wants to go. --}}
    @if ($prev || $next)
        <div class="mt-4 flex flex-col gap-2 sm:flex-row">
            @if ($prev)
                <a href="{{ route('posts.show', $prev) }}" wire:navigate
                    class="group min-w-0 flex-1 rounded-md border border-editorial-border bg-editorial-surface px-4 py-3 transition-colors hover:border-editorial-accent">
                    <div class="text-xs font-semibold uppercase tracking-wide text-editorial-muted">‹ Previous</div>
                    <div class="mt-0.5 truncate font-semibold text-editorial-heading group-hover:text-editorial-accent">{{ $label($prev) }}</div>
                </a>
            @endif

            @if ($next)
                <a href="{{ route('posts.show', $next) }}" wire:navigate
                    class="min-w-0 flex-1 rounded-md bg-editorial-accent-strong px-4 py-3 text-right text-white transition-colors hover:bg-editorial-accent-strong-hover">
                    <div class="text-xs font-semibold uppercase tracking-wide">Next ›</div>
                    <div class="mt-0.5 truncate font-semibold">{{ $label($next) }}</div>
                </a>
            @endif
        </div>
    @endif

    {{-- Full list, collapsed by default --}}
    @if ($total > 2)
        <button type="button" x-on:click="open = !open"
            class="mt-3 text-sm font-semibold text-editorial-accent hover:underline">
            <span x-show="!open">Show all {{ $total }} parts</span>
            <span x-show="open" x-cloak>Hide parts</span>
        </button>

        <ol x-show="open" x-cloak class="mt-2 space-y-1 list-none">
            @foreach ($posts as $p)
                <li>
                    @if ($p->id === $current->id)
                        <span class="flex items-center gap-2 text-sm font-medium text-editorial-accent">
                            <span class="w-5 text-right text-editorial-muted">{{ $p->series_part ?? $loop->iteration }}.</span>
                            {{ $label($p) }} <span class="text-xs text-editorial-muted">— you’re here</span>
                        </span>
                    @else
                        <a href="{{ route('posts.show', $p) }}" wire:navigate
                            class="flex items-center gap-2 text-sm text-editorial-body hover:text-editorial-accent">
                            <span class="w-5 text-right text-editorial-muted">{{ $p->series_part ?? $loop->iteration }}.</span>
                            {{ $label($p) }}
                        </a>
                    @endif
                </li>
            @endforeach
        </ol>
    @endif
</div>
