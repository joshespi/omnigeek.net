{{-- An image with its smaller copies, when it has any. `sizes` defaults to a card in .editorial-grid. --}}
@props(['src', 'srcset' => null, 'sizes' => null])

<img src="{{ $src }}"
    @if ($srcset) srcset="{{ $srcset }}" sizes="{{ $sizes ?? '(min-width: 1280px) 392px, (min-width: 1024px) calc((100vw - 104px) / 3), (min-width: 640px) calc((100vw - 68px) / 2), calc(100vw - 32px)' }}" @endif
    {{ $attributes }}>
