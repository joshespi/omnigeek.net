<div class="site-container py-10">
    <x-page-header :title="$category->name" class="mb-6">
        <x-slot:meta>
            {{ $posts->total() }} {{ Str::plural('post', $posts->total()) }}
            · <a href="{{ route('categories.feed', $category) }}" class="text-editorial-accent hover:underline">RSS feed</a>
        </x-slot:meta>
    </x-page-header>

    <x-category-filter :active="$category->slug" />
    <x-posts-feed :posts="$posts" empty="No posts in this category yet." />
</div>
