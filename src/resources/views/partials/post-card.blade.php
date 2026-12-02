@props(['post'])

<article class="editorial-panel p-5">
    <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
        <div class="flex items-center gap-2">
            <x-avatar :user="$post->user" size="md" />
            <x-post-byline :post="$post" />
        </div>
        @include('partials.post-moderation', ['post' => $post])
    </div>

    @if ($post->title)
        <h2 class="mb-2 font-display text-xl font-bold text-editorial-heading [overflow-wrap:anywhere]">
            <a href="{{ route('posts.show', $post) }}" wire:navigate class="hover:text-editorial-accent">{{ $post->title }}</a>
        </h2>
    @endif

    @if ($post->body)
        <x-markdown :text="$post->body" @class(['line-clamp-4' => mb_strlen($post->body) > 250]) />
    @endif

    @if ($post->media->isNotEmpty())
        @include('partials.post-gallery', ['items' => $post->media, 'post' => $post])
    @endif

    @if ($post->youtube_id)
        <div class="mt-2">
            @include('partials.post-youtube', ['post' => $post])
        </div>
    @endif

    <x-post-categories :post="$post" class="mt-3" />
    <x-post-tags :post="$post" class="mt-2" />

    <a href="{{ route('posts.show', $post) }}" wire:navigate class="mt-3 inline-block text-sm text-editorial-accent hover:underline">Open post</a>

    @if ($post->canEdit(auth()->user()))
        <livewire:post-editor :post="$post" :key="'editor-'.$post->id" />
    @endif
</article>
