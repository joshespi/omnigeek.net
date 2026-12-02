<div class="max-w-4xl mx-auto px-4 py-8"
    x-data="{ entered: localStorage.getItem('memes-nsfw-ok') === '1' }">

    {{-- NSFW gate: a solid screen that hides the feed until accepted (shown once per browser). --}}
    <div x-show="! entered" x-cloak
        class="fixed inset-0 z-50 flex items-center justify-center bg-editorial-canvas px-4">
        <div class="max-w-md text-center">
            <h2 class="text-lg font-semibold text-editorial-heading">Content warning</h2>
            <p class="mt-2 text-sm text-editorial-body">
                The memes feed may contain NSFW or otherwise sensitive content. Continue only if you're OK with that.
            </p>
            <div class="mt-6 flex items-center justify-center gap-3">
                <a href="{{ route('home') }}" wire:navigate
                    class="px-4 py-2 text-sm rounded-md bg-editorial-elevated text-editorial-heading hover:bg-editorial-border">Leave</a>
                <button type="button"
                    x-on:click="entered = true; localStorage.setItem('memes-nsfw-ok', '1')"
                    class="px-4 py-2 text-sm rounded-md bg-editorial-accent-strong text-white hover:bg-editorial-accent-strong-hover">Enter</button>
            </div>
        </div>
    </div>

    {{-- Feed stays hidden until the gate is accepted, so nothing shows through. --}}
    <div x-show="entered" x-cloak>
        <x-page-header title="Memes" class="mb-6">
            <x-slot:meta>Images and random junk — kept out of the main feed.</x-slot:meta>
        </x-page-header>

        <div class="space-y-4">
            @forelse ($posts as $post)
                <div wire:key="post-{{ $post->id }}">
                    @include('partials.post-card', ['post' => $post])
                </div>
            @empty
                <p class="editorial-empty">No memes yet.</p>
            @endforelse
        </div>

        @if ($posts->hasPages())
            <div class="mt-8">{{ $posts->onEachSide(1)->links('partials.editorial-pagination') }}</div>
        @endif
    </div>
</div>
