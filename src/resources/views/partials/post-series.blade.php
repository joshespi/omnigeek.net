@props(['series', 'posts', 'position', 'total', 'prev', 'next', 'current'])

@php
    // A short label for a post in the list: its title, else "Part N", else a body snippet.
    $label = fn ($p) => $p->title ?: ($p->series_part ? 'Part '.$p->series_part : $p->preview(60) ?? 'Untitled');
@endphp

<div
    x-data="{ open: false }"
    class="mt-6 rounded-lg border border-editorial-border bg-editorial-elevated p-4"
>
    <div class="flex items-center justify-between gap-3">
        <a href="{{ route('series.show', $series) }}" wire:navigate
            class="inline-flex items-center gap-2 text-sm font-semibold text-editorial-accent hover:underline">
            <x-series-icon class="w-4 h-4 shrink-0" />
            <span>{{ $series->name }}</span>
        </a>
        <span class="text-xs text-editorial-muted whitespace-nowrap">Part {{ $position }} of {{ $total }}</span>
    </div>

    {{-- Prev / next walk --}}
    <div class="flex items-stretch gap-2 mt-3">
        @if ($prev)
            <a href="{{ route('posts.show', $prev) }}" wire:navigate
                class="flex-1 group rounded-md bg-editorial-surface px-3 py-2 hover:ring-1 hover:ring-editorial-accent">
                <div class="text-[11px] uppercase tracking-wide text-editorial-muted">‹ Previous</div>
                <div class="text-sm text-editorial-body truncate group-hover:text-editorial-accent">{{ $label($prev) }}</div>
            </a>
        @else
            <div class="flex-1"></div>
        @endif

        @if ($next)
            <a href="{{ route('posts.show', $next) }}" wire:navigate
                class="flex-1 group rounded-md bg-editorial-surface px-3 py-2 text-right hover:ring-1 hover:ring-editorial-accent">
                <div class="text-[11px] uppercase tracking-wide text-editorial-muted">Next ›</div>
                <div class="text-sm text-editorial-body truncate group-hover:text-editorial-accent">{{ $label($next) }}</div>
            </a>
        @else
            <div class="flex-1"></div>
        @endif
    </div>

    {{-- Full list, collapsed by default --}}
    @if ($total > 2)
        <button type="button" x-on:click="open = !open"
            class="mt-3 text-xs text-editorial-accent hover:underline">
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
