{{-- Needs an unsavedText() scope (js/unsaved-text.js) on the surrounding form. --}}
<div wire:ignore role="status">
    <template x-if="offer">
        <div class="mb-3 rounded-md border border-editorial-border bg-editorial-elevated p-3 text-sm text-editorial-body">
            <p class="font-medium text-editorial-heading">
                Unsaved text from <span x-text="new Date(offer.savedAt).toLocaleString()"></span>
            </p>
            <p class="mt-1 truncate text-editorial-muted" x-text="(offer.title + ' ' + offer.body).trim().slice(0, 200)"></p>
            <p class="mt-1">Restore replaces the title and body in this form. Attached files were not kept. New typing is not kept until you choose.</p>
            <div class="mt-3 flex flex-wrap gap-3">
                <x-secondary-button x-on:click="restore()">Restore</x-secondary-button>
                <x-secondary-button x-on:click="discard()">Discard</x-secondary-button>
            </div>
        </div>
    </template>
</div>
