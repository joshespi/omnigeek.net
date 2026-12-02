@props(['post'])

@if ($post->tags->isNotEmpty())
    <div {{ $attributes->class('flex flex-wrap gap-x-3 gap-y-1') }}>
        @foreach ($post->tags as $tag)
            <a href="{{ route('tags.show', $tag) }}" wire:navigate class="text-sm text-editorial-accent hover:underline">#{{ $tag->name }}</a>
        @endforeach
    </div>
@endif
