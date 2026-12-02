<x-app-layout>
    <div class="max-w-xl mx-auto px-4 py-16 text-center">
        <h1 class="text-xl font-display font-bold text-editorial-heading mb-2">Subscription confirmed</h1>
        <p class="text-editorial-muted">You'll get an email when new posts go up.</p>
        <a href="{{ route('home') }}" wire:navigate class="inline-block mt-6 text-editorial-accent hover:underline">Back to the feed</a>
    </div>
</x-app-layout>
