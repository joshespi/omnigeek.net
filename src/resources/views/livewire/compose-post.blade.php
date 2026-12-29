<div>
    <form wire:submit="save"
        x-data="unsavedText(@js(auth()->id()), 'new')"
        x-bind="listeners">
        <input type="text" wire:model="form.title" x-ref="title" placeholder="Title (optional)"
            class="w-full mb-3 site-field font-medium" />
        <x-input-error :messages="$errors->get('form.title')" class="mt-1 mb-2" />

        <x-unsaved-text-prompt />
        <x-markdown-editor model="form.body" :body="$form->body" :show-preview="$showPreview" :rows="12" />
        <x-input-error :messages="$errors->get('form.body')" class="mt-1" />

        <input type="text" wire:model="form.youtube" placeholder="Paste a YouTube link (optional)"
            class="w-full mt-3 site-field" />
        <x-input-error :messages="$errors->get('form.youtube')" class="mt-1" />

        @if ($categories->isNotEmpty())
            <div class="mt-3">
                <x-checkbox-pills :items="$categories" model="form.selectedCategories" />
            </div>
            <x-input-error :messages="$errors->get('form.selectedCategories')" class="mt-1" />
        @endif

        <input type="text" wire:model="form.tags" list="tag-hints-compose"
            placeholder="Add tags, space-separated (e.g. rust homelab)"
            class="w-full mt-3 site-field" />
        @if ($tagHints->isNotEmpty())
            <datalist id="tag-hints-compose">
                @foreach ($tagHints as $hint)
                    <option value="{{ $hint }}"></option>
                @endforeach
            </datalist>
            <p class="mt-1 text-xs text-editorial-muted">
                {{ $tagHints->take(12)->implode(', ') }}{{ $tagHints->count() > 12 ? '…' : '' }}</p>
        @endif
        <x-input-error :messages="$errors->get('form.tags')" class="mt-1" />

        <x-series-input datalist-id="series-hints-compose" :hints="$seriesHints"
            placeholder="Series name (optional — for a multi-part read)" />

        <x-post-date-field class="mt-3" />

        {{-- Reveal the NSFW option client-side; no server round-trip just to toggle a checkbox. --}}
        <div class="mt-3 space-y-2" x-data="{ toMemes: @js($form->toMemes) }">
            <label class="flex items-center gap-2 text-sm text-editorial-body cursor-pointer">
                <input type="checkbox" wire:model="form.toMemes" x-model="toMemes"
                    class="rounded border-editorial-border text-editorial-accent focus:ring-editorial-accent bg-editorial-surface" />
                Post to Memes instead of the main feed
            </label>

            <label x-show="toMemes" x-cloak class="flex items-center gap-2 text-sm text-editorial-body cursor-pointer ml-6">
                <input type="checkbox" wire:model="form.nsfw"
                    class="rounded border-editorial-border text-editorial-danger focus:ring-editorial-danger bg-editorial-surface" />
                Mark as NSFW (blurred until revealed)
            </label>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-3 mt-4">
            <label class="text-sm text-editorial-body cursor-pointer">
                <input type="file" wire:model="media" accept="image/*,video/*" multiple class="text-sm" />
            </label>
            <div class="flex items-center gap-3">
                <x-secondary-button wire:click="saveDraft" wire:loading.attr="disabled" wire:target="media,save,saveDraft">Save draft</x-secondary-button>
                <x-primary-button wire:loading.attr="disabled" wire:target="media,save,saveDraft">Publish</x-primary-button>
            </div>
        </div>
        <x-input-error :messages="$errors->get('media')" class="mt-1" />
        <x-input-error :messages="$errors->get('media.*')" class="mt-1" />
        <div wire:loading wire:target="media" class="text-sm text-editorial-muted mt-1">Uploading…</div>
    </form>
</div>
