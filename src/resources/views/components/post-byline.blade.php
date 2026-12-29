@props(['post', 'linkEdits' => false])

@php
    // Post page loads the full edits relation; cards only carry edits_count.
    $latestEdit = $post->relationLoaded('edits') ? $post->edits->first() : null;
    $edited = $post->wasEdited();
@endphp

<div {{ $attributes->class('flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-editorial-muted') }}>
    <a href="{{ route('geeks.show', $post->user) }}" wire:navigate class="site-link font-medium [overflow-wrap:anywhere]">{{ $post->user->name }}</a>
    <x-site-date :date="$post->displayDate()" />
    @if ($post->is_draft)
        <x-draft-badge />
    @endif
    @if ($edited)
        @if ($linkEdits && $latestEdit)
            <a href="#edits" class="edited-badge">Edited <x-site-date :date="$latestEdit->edited_at" /></a>
        @else
            <span class="edited-badge">Edited</span>
        @endif
    @endif
</div>
