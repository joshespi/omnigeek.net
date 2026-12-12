<div class="site-container py-10">
    <div class="mb-6 flex items-center gap-3">
        <x-series-icon class="w-6 h-6 shrink-0 text-editorial-accent" />
        <div>
            <p class="text-sm text-editorial-muted">
                <a href="{{ route('series.index') }}" wire:navigate class="hover:underline">Series</a>
                · {{ $posts->total() }} {{ Str::plural('part', $posts->total()) }}
            </p>
            <h1 class="page-title [overflow-wrap:anywhere]">{{ $series->name }}</h1>
        </div>
    </div>

    @if ($series->cover_path)
        <img src="{{ $series->coverUrl() }}" alt="" class="mb-7 aspect-[21/9] w-full max-w-3xl rounded-lg object-cover object-top">
    @endif

    {{-- Introduction and the two things a new reader wants: where to start, how to follow. --}}
    @if ($series->description || $first)
        <div class="mb-7 max-w-3xl editorial-panel p-6">
            @if ($series->description)
                <x-markdown :text="$series->description" />
            @endif

            @if ($first)
                <div @class(['flex flex-wrap items-center gap-3', 'mt-4' => $series->description])>
                    <a href="{{ route('posts.show', $first) }}" wire:navigate
                        class="inline-flex items-center px-3 py-1.5 text-sm font-medium rounded-md bg-editorial-accent-strong text-white hover:bg-editorial-accent-strong-hover">
                        Start reading
                    </a>
                    <a href="{{ route('subscribe', ['series' => $series->slug]) }}" wire:navigate
                        class="text-sm text-editorial-accent hover:underline">
                        Follow this series by email
                    </a>
                </div>
            @endif
        </div>
    @endif

    <x-posts-feed :posts="$posts" empty="This series has no published posts yet." :numbered="true" />
</div>
