<x-app-layout og-title="Series" og-description="Multi-part reads on {{ config('app.name') }}, in order from the first part.">
    <div class="site-container py-10">
        <x-page-header title="Series" class="mb-6" />

        <div class="editorial-grid">
            @forelse ($allSeries as $series)
                <a href="{{ route('series.show', $series) }}" wire:navigate
                    class="editorial-card">
                    @if ($series->cover_path)
                        <div class="editorial-cover">
                            <x-responsive-image :src="$series->coverUrl()" :srcset="$series->cardSrcset()" alt=""
                                loading="lazy" class="h-full w-full object-cover object-top" />
                        </div>
                    @endif
                    <div class="p-5">
                        <div class="flex items-center justify-between gap-3">
                            <span class="font-display text-lg font-semibold text-editorial-heading [overflow-wrap:anywhere]">{{ $series->name }}</span>
                            <span class="shrink-0 text-sm text-editorial-muted">{{ $series->posts_count }} {{ Str::plural('part', $series->posts_count) }}</span>
                        </div>
                        @if ($series->description)
                            {{-- Plain-text excerpt: the Markdown is rendered in full on the series page. --}}
                            <p class="mt-2 text-sm text-editorial-body">
                                {{ $series->excerpt(180) }}
                            </p>
                        @endif
                    </div>
                </a>
            @empty
                <p class="editorial-empty">No series yet.</p>
            @endforelse
        </div>
    </div>
</x-app-layout>
