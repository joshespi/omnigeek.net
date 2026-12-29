<div class="site-container py-10">
    <x-page-header title="My drafts" class="mb-6">
        <x-slot name="meta">Only you and admins can see these.</x-slot>
    </x-page-header>

    @if ($posts->isEmpty())
        <p class="editorial-empty">No drafts. Start a new post and choose “Save draft” to keep it here.</p>
    @else
        <ul class="editorial-panel divide-y divide-editorial-border">
            @foreach ($posts as $post)
                <li wire:key="draft-{{ $post->id }}" class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 p-5">
                    <div class="min-w-0">
                        <a href="{{ route('posts.show', $post) }}" wire:navigate
                            class="font-display text-lg font-semibold text-editorial-heading hover:text-editorial-accent [overflow-wrap:anywhere]">{{ $post->preview(90) ?? 'Untitled draft' }}</a>
                        <p class="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-editorial-muted">
                            <x-draft-badge />
                            <span>{{ $post->feed->label() }}</span>
                            <span>Updated <x-site-date :date="$post->updated_at" /></span>
                        </p>
                    </div>
                    @include('partials.post-moderation', ['post' => $post])
                </li>
            @endforeach
        </ul>

        @if ($posts->hasPages())
            <div class="mt-8">{{ $posts->onEachSide(1)->links('partials.editorial-pagination') }}</div>
        @endif
    @endif
</div>
