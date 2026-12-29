<div>
    @if ($editing)
        <form wire:submit="{{ $post->is_draft ? 'saveDraft' : 'save' }}" class="mt-3 border-t border-editorial-border pt-3"
            x-data="unsavedText(@js(auth()->id()), @js($post->id))"
            x-bind="listeners">
            <input type="text" wire:model="form.title" x-ref="title" placeholder="Title (optional)"
                class="w-full mb-2 site-field font-medium" />
            <x-input-error :messages="$errors->get('form.title')" class="mt-1" />

            <x-unsaved-text-prompt />
            <x-markdown-editor model="form.body" :body="$form->body" :show-preview="$showPreview" :rows="14" />
            <x-input-error :messages="$errors->get('form.body')" class="mt-1" />

            <input type="text" wire:model="form.youtube" placeholder="YouTube link (optional)"
                class="w-full mt-2 site-field" />
            <x-input-error :messages="$errors->get('form.youtube')" class="mt-1" />

            @if ($categories->isNotEmpty())
                <div class="mt-3">
                    <x-checkbox-pills :items="$categories" model="form.selectedCategories" />
                </div>
                <x-input-error :messages="$errors->get('form.selectedCategories')" class="mt-1" />
            @endif

            <input type="text" wire:model="form.tags" list="tag-hints-editor" placeholder="Tags, space-separated"
                class="w-full mt-3 site-field" />
            @if ($tagHints->isNotEmpty())
                <datalist id="tag-hints-editor">
                    @foreach ($tagHints as $hint)
                        <option value="{{ $hint }}"></option>
                    @endforeach
                </datalist>
            @endif
            <x-input-error :messages="$errors->get('form.tags')" class="mt-1" />

            <x-series-input datalist-id="series-hints-editor" :hints="$seriesHints" />

            <x-post-date-field :post="$post" class="mt-3" />

            @unless ($post->is_draft)
                <div class="mt-3">
                    <label class="block text-xs text-editorial-muted mb-1">Edit note (shown publicly — leave blank to log nothing)</label>
                    <input type="text" wire:model="form.editNote" maxlength="255" placeholder="e.g. Fixed the date of the trip"
                        class="w-full site-field" />
                    <x-input-error :messages="$errors->get('form.editNote')" class="mt-1" />
                </div>
            @endunless

            <div class="flex items-center gap-3 mt-3">
                @if ($post->is_draft)
                    <x-secondary-button type="submit" wire:loading.attr="disabled" wire:target="saveDraft,publish">Save draft</x-secondary-button>
                    <x-primary-button type="button" wire:click="publish" wire:loading.attr="disabled" wire:target="saveDraft,publish">Publish</x-primary-button>
                @else
                    <x-primary-button>Save</x-primary-button>
                @endif
                <button type="button" wire:click="cancelEditing"
                    class="text-sm text-editorial-muted hover:text-editorial-heading">Cancel</button>
            </div>
        </form>
    @elseif ($post->canEdit(auth()->user()))
        <button type="button" wire:click="startEditing"
            class="mt-1 text-xs text-editorial-muted hover:text-editorial-heading">Edit</button>
    @endif
</div>
