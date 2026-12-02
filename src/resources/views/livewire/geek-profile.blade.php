<div class="site-container py-10">
    <header class="mb-7 editorial-panel p-6 sm:p-8">
        <div class="flex items-center gap-4">
            <x-avatar :user="$user" size="lg" />
            <x-page-header :title="$user->name" wrap>
                <x-slot:meta>{{ $posts->total() }} {{ Str::plural('post', $posts->total()) }}</x-slot:meta>
            </x-page-header>
        </div>

        @if ($user->bio)
            <p class="mt-4 max-w-2xl whitespace-pre-wrap leading-relaxed text-editorial-body [overflow-wrap:anywhere]">{{ $user->bio }}</p>
        @endif
    </header>

    <x-posts-feed :posts="$posts" />
</div>
