{{-- The date input of a post form. `post` is null for a new post; `form-label` uses the larger label of the admin forms. --}}
@props(['post' => null, 'formLabel' => false])

@php
    // What a blank date does is decided in PostForm::publishDate().
    $hint = match (true) {
        $post === null => 'optional — leave blank to publish now',
        $post->is_draft => 'optional — leave blank to use the time you publish',
        $post->isPublished() => 'leave blank to keep the current date',
        default => 'leave blank to publish now',
    };
    $label = 'Post date, '.\App\Support\SiteTime::zone()." time ({$hint})";
@endphp

<div {{ $attributes }}>
    @if ($formLabel)
        <x-input-label :value="$label" class="mb-1" />
    @else
        <label class="block text-xs text-editorial-muted mb-1">{{ $label }}</label>
    @endif
    <input type="datetime-local" wire:model="form.publishedAt" class="site-field" />
    <x-input-error :messages="$errors->get('form.publishedAt')" class="mt-1" />
</div>
