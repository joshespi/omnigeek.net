<div class="max-w-5xl mx-auto px-4 py-8">
    <div class="flex items-center justify-between mb-6">
        <h1 class="text-xl font-display font-bold text-editorial-heading">Posts</h1>
        <a href="{{ route('admin.home') }}" wire:navigate class="text-sm text-editorial-accent hover:underline">← Admin</a>
    </div>

    <div class="flex gap-1 mb-4">
        @foreach (['all' => 'All'] + \App\Enums\Feed::options() as $value => $label)
            <button type="button" wire:click="$set('feedFilter', '{{ $value }}')"
                @class([
                    'px-3 py-1 text-sm rounded-md',
                    'bg-editorial-accent-strong text-white' => $feedFilter === $value,
                    'bg-editorial-elevated text-editorial-body hover:bg-editorial-border' => $feedFilter !== $value,
                ])>
                {{ $label }}
            </button>
        @endforeach
    </div>

    <div class="bg-editorial-surface shadow-sm rounded-lg divide-y divide-editorial-border">
        @forelse ($posts as $post)
            <div wire:key="post-{{ $post->id }}" class="p-4">
                @if ($editingId === $post->id)
                    <div class="space-y-3">
                        <div class="flex items-center gap-2 text-sm text-editorial-muted mb-2">
                            <x-avatar :user="$post->user" size="sm" />
                            <span>{{ $post->user->name }} · {{ $post->displayDate()->diffForHumans() }}</span>
                        </div>

                        <div>
                            <x-input-label value="Title (optional)" />
                            <x-text-input wire:model="form.title" type="text" class="mt-1 block w-full" placeholder="Post title" />
                            <x-input-error :messages="$errors->get('form.title')" class="mt-1" />
                        </div>

                        <div>
                            <x-input-label value="Body" class="mb-1" />
                            <x-markdown-editor model="form.body" :body="$form->body" :show-preview="$showPreview" :rows="10" />
                            <x-input-error :messages="$errors->get('form.body')" class="mt-1" />
                        </div>

                        <div>
                            <x-input-label value="Categories" />
                            <div class="flex flex-wrap gap-2 mt-1">
                                @foreach ($categories as $cat)
                                    <label class="flex items-center gap-1 text-sm text-editorial-body">
                                        <input type="checkbox" wire:model="form.selectedCategories" value="{{ $cat->id }}"
                                            class="rounded border-editorial-border text-editorial-accent" />
                                        {{ $cat->name }}
                                    </label>
                                @endforeach
                            </div>
                        </div>

                        <div>
                            <x-input-label value="Tags (space or comma separated)" />
                            <x-text-input wire:model="form.tags" type="text" class="mt-1 block w-full" placeholder="#rust gaming" />
                            <x-input-error :messages="$errors->get('form.tags')" class="mt-1" />
                        </div>

                        <div>
                            <x-input-label value="Post date (leave blank to publish immediately)" />
                            <input type="datetime-local" wire:model="form.publishedAt"
                                class="mt-1 site-field" />
                            <x-input-error :messages="$errors->get('form.publishedAt')" class="mt-1" />
                        </div>

                        <div class="flex items-center gap-3 pt-1">
                            <x-primary-button wire:click="update">Save</x-primary-button>
                            <button wire:click="cancelEdit" type="button"
                                class="text-sm text-editorial-muted hover:text-editorial-heading">Cancel</button>
                        </div>
                    </div>
                @else
                    <div class="flex items-start justify-between gap-4">
                        <div class="flex-1 min-w-0">
                            <div class="flex items-center gap-2 text-sm text-editorial-muted mb-1">
                                <x-avatar :user="$post->user" size="sm" />
                                <a href="{{ route('geeks.show', $post->user) }}" wire:navigate class="hover:underline">{{ $post->user->name }}</a>
                                <span>·</span>
                                <a href="{{ route('posts.show', $post) }}" wire:navigate class="hover:underline">{{ $post->displayDate()->diffForHumans() }}</a>
                                @if ($post->published_at && $post->published_at->isFuture())
                                    <span class="text-xs px-1.5 py-0.5 rounded bg-editorial-elevated text-editorial-muted">Scheduled</span>
                                @endif
                            </div>

                            @if ($post->title)
                                <a href="{{ route('posts.show', $post) }}" wire:navigate
                                    class="block text-sm font-medium text-editorial-heading mb-0.5 hover:underline">{{ $post->title }}</a>
                            @endif

                            @if ($post->body)
                                <p class="text-sm text-editorial-heading line-clamp-2 mb-1">{{ $post->body }}</p>
                            @endif

                            @if ($post->media->isNotEmpty())
                                <span class="text-xs text-editorial-muted">{{ $post->media->count() }} media ({{ $post->media->contains('type', 'video') ? 'incl. video' : 'images' }})</span>
                            @endif

                            @if ($post->youtube_id)
                                <span class="text-xs text-editorial-muted">▶ YouTube</span>
                            @endif

                            <div class="flex flex-wrap gap-1 mt-1">
                                @foreach ($post->categories as $cat)
                                    <span class="text-xs px-2 py-0.5 rounded-full bg-editorial-elevated text-editorial-body">{{ $cat->name }}</span>
                                @endforeach
                                @foreach ($post->tags as $tag)
                                    <span class="text-xs text-editorial-accent">#{{ $tag->name }}</span>
                                @endforeach
                            </div>
                        </div>

                        <div class="flex items-center gap-3 text-sm shrink-0">
                            @if ($post->view_count > 0)
                                <span class="text-xs text-editorial-muted">{{ number_format($post->view_count) }} views</span>
                            @endif
                            <button wire:click="edit({{ $post->id }})"
                                class="text-editorial-accent hover:underline">Edit</button>
                            <button wire:click="deletePost({{ $post->id }})"
                                wire:confirm="Delete this post permanently?"
                                class="text-editorial-muted hover:text-editorial-danger">Delete</button>
                        </div>
                    </div>
                @endif
            </div>
        @empty
            <p class="p-6 text-center text-editorial-muted">No posts yet.</p>
        @endforelse
    </div>

    <div class="mt-4">{{ $posts->links() }}</div>
</div>
