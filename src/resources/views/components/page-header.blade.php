@props(['title', 'wrap' => false])

<div {{ $attributes }}>
    <h1 @class(['page-title', '[overflow-wrap:anywhere]' => $wrap])>{{ $title }}</h1>
    @if (isset($meta) && $meta->isNotEmpty())
        <p class="mt-2 text-sm text-editorial-muted">{{ $meta }}</p>
    @endif
</div>
