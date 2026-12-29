<div class="mt-6">
    {{-- The name stays "Like this post" in both states; aria-pressed carries the state. --}}
    <button type="button" wire:click="{{ $liked ? 'unlike' : 'like' }}" aria-pressed="{{ $liked ? 'true' : 'false' }}" class="category-chip gap-2">
        <svg class="h-4 w-4" fill="{{ $liked ? 'currentColor' : 'none' }}" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" d="M4.318 6.318a4.5 4.5 0 000 6.364L12 20.364l7.682-7.682a4.5 4.5 0 00-6.364-6.364L12 7.636l-1.318-1.318a4.5 4.5 0 00-6.364 0z"/>
        </svg>
        <span>Like<span class="sr-only"> this post, {{ number_format($count) }} {{ Str::plural('like', $count) }}</span></span>
        @if ($count > 0)
            <span aria-hidden="true">{{ number_format($count) }}</span>
        @endif
    </button>
    <p role="status" class="text-sm text-editorial-muted">@error('like'){{ $message }}@enderror</p>
</div>
