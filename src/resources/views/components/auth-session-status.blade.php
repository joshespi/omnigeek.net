@props(['status'])

@if ($status)
    <div role="status" {{ $attributes->merge(['class' => 'text-sm font-medium text-editorial-success']) }}>
        {{ $status }}
    </div>
@endif
