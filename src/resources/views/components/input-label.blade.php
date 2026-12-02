@props(['value'])

<label {{ $attributes->merge(['class' => 'block font-medium text-sm text-editorial-body']) }}>
    {{ $value ?? $slot }}
</label>
