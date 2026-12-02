@props(['posts', 'empty' => 'No posts yet.', 'numbered' => false, 'featureFirst' => false, 'label' => null, 'heading' => 'h2'])

<div>
    <section @if ($label) aria-labelledby="posts-feed-label" @endif>
        @if ($label)
            <h2 id="posts-feed-label" class="section-title mb-4">{{ $label }}</h2>
        @endif
        <div class="editorial-grid">
            @forelse ($posts as $post)
                {{-- The first post of page one spans the grid as the featured card. --}}
                <x-editorial-card :post="$post" :numbered="$numbered" :heading="$heading"
                    :featured="$featureFirst && $loop->first && $posts->onFirstPage()"
                    wire:key="post-{{ $post->id }}" />
            @empty
                <p class="editorial-empty">{{ $empty }}</p>
            @endforelse
        </div>
    </section>

    @if ($posts->hasPages())
        <div class="mt-8">{{ $posts->onEachSide(1)->links('partials.editorial-pagination') }}</div>
    @endif
</div>
