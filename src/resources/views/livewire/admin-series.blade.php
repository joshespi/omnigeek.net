<div class="max-w-3xl mx-auto px-4 py-8">
    <div class="flex items-center justify-between mb-6">
        <h1 class="text-xl font-display font-bold text-editorial-heading">Series</h1>
        <a href="{{ route('admin.home') }}" wire:navigate class="text-sm text-editorial-accent hover:underline">← Admin</a>
    </div>

    <p class="text-sm text-editorial-muted mb-4">
        A series is created by typing its name on a post. Here you can rename it and give it an introduction,
        which is shown at the top of its page.
    </p>

    <div class="bg-editorial-surface shadow-sm rounded-lg divide-y divide-editorial-border">
        @forelse ($allSeries as $series)
            <div wire:key="series-{{ $series->id }}" class="p-4">
                @if ($editingId === $series->id)
                    <form wire:submit="update" class="space-y-3">
                        <div>
                            <x-input-label for="series-name-{{ $series->id }}" :value="__('Name')" />
                            <x-text-input wire:model="editingName" id="series-name-{{ $series->id }}" type="text" class="mt-1 block w-full" />
                            <p class="mt-1 text-xs text-editorial-muted">Renaming changes the series address, so old links to it stop working.</p>
                            <x-input-error :messages="$errors->get('editingName')" class="mt-1" />
                        </div>
                        <div>
                            <x-input-label for="series-description-{{ $series->id }}" :value="__('Introduction (Markdown, optional)')" />
                            <textarea wire:model="editingDescription" id="series-description-{{ $series->id }}" rows="6"
                                class="mt-1 block w-full site-field shadow-sm"></textarea>
                            <x-input-error :messages="$errors->get('editingDescription')" class="mt-1" />
                        </div>
                        <div>
                            <x-input-label for="series-cover-{{ $series->id }}" :value="__('Cover image (optional)')" />
                            @if ($editingCover && $editingCover->isPreviewable())
                                <img src="{{ $editingCover->temporaryUrl() }}" alt="" class="mt-1 aspect-video w-full max-w-sm rounded-md object-cover object-top">
                            @elseif ($series->cover_path && ! $removeCover)
                                <x-responsive-image :src="$series->coverUrl()" :srcset="$series->cardSrcset()" alt=""
                                    sizes="(min-width: 448px) 384px, calc(100vw - 64px)"
                                    class="mt-1 aspect-video w-full max-w-sm rounded-md object-cover object-top" />
                            @endif
                            <input wire:model="editingCover" id="series-cover-{{ $series->id }}" type="file" accept="image/*" class="mt-2 block text-sm" />
                            <div wire:loading wire:target="editingCover" class="mt-1 text-xs text-editorial-muted">Uploading…</div>
                            @if ($series->cover_path && ! $editingCover)
                                <label class="mt-2 flex items-center gap-2 text-sm text-editorial-muted">
                                    <input type="checkbox" wire:model.live="removeCover"> Remove current cover
                                </label>
                            @endif
                            <x-input-error :messages="$errors->get('editingCover')" class="mt-1" />
                        </div>
                        <div class="flex items-center gap-3">
                            <x-primary-button wire:loading.attr="disabled" wire:target="editingCover">{{ __('Save') }}</x-primary-button>
                            <button type="button" wire:click="$set('editingId', null)" class="text-sm text-editorial-muted hover:text-editorial-heading">Cancel</button>
                        </div>
                    </form>
                @else
                    <div class="flex items-start justify-between gap-4">
                        @if ($series->cover_path)
                            <img src="{{ $series->thumbUrl() }}" alt="" class="h-14 w-24 shrink-0 rounded object-cover object-top">
                        @endif
                        <div class="min-w-0 flex-1">
                            <a href="{{ route('series.show', $series) }}" wire:navigate class="font-medium text-editorial-heading hover:underline">{{ $series->name }}</a>
                            <span class="text-sm text-editorial-muted">· {{ $series->posts_count }} {{ Str::plural('post', $series->posts_count) }}</span>
                            <p class="mt-1 text-sm text-editorial-muted truncate">
                                {{ $series->description ? Str::limit($series->description, 120) : 'No introduction yet.' }}
                            </p>
                        </div>
                        <div class="flex items-center gap-3 text-sm shrink-0">
                            <button wire:click="edit({{ $series->id }})" class="text-editorial-accent hover:underline">Edit</button>
                            <button wire:click="delete({{ $series->id }})" wire:confirm="Delete this series? Its posts stay, but leave the series." class="text-editorial-muted hover:text-editorial-danger">Delete</button>
                        </div>
                    </div>
                @endif
            </div>
        @empty
            <p class="p-4 text-center text-editorial-muted">No series yet. Type a series name on a post to start one.</p>
        @endforelse
    </div>
</div>
