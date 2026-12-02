<x-app-layout>
    <div class="max-w-xl mx-auto px-4 py-16 text-center">
        <h1 class="text-xl font-display font-bold text-editorial-heading mb-2">Unsubscribed</h1>
        <p class="text-editorial-muted">You won't get any more emails. Changed your mind? You can subscribe again any time.</p>
        <a href="{{ route('subscribe') }}" wire:navigate class="inline-block mt-6 text-editorial-accent hover:underline">Subscribe again</a>
    </div>
</x-app-layout>
