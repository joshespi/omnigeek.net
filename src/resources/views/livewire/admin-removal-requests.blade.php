<div class="max-w-3xl mx-auto px-4 py-8">
    <div class="flex items-center justify-between mb-6">
        <h1 class="text-xl font-display font-bold text-editorial-heading">Removal requests</h1>
        <a href="{{ route('admin.home') }}" wire:navigate class="text-sm text-editorial-accent hover:underline">← Admin</a>
    </div>

    <p class="mb-4 text-sm text-editorial-muted">
        Removing an image or video? Deleting it here is not enough: caches can keep serving it for up to 30 days.
        Also purge its file URL (and any smaller copies) in Cloudflare under Caching → Purge Cache → Custom Purge.
    </p>

    <div class="space-y-4">
        @forelse ($requests as $request)
            <div wire:key="removal-{{ $request->id }}"
                @class([
                    'bg-editorial-surface shadow-sm rounded-lg p-4',
                    'opacity-60' => $request->isResolved(),
                ])>
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="text-sm">
                        <span class="font-medium text-editorial-heading">{{ $request->kindLabel() }}</span>
                        <span class="text-editorial-muted">· {{ $request->created_at->diffForHumans() }}</span>
                        @if ($request->isResolved())
                            <span class="ml-1 inline-block rounded-full bg-editorial-elevated px-2 py-0.5 text-xs text-editorial-success">Resolved</span>
                        @endif
                    </div>
                    <div class="flex items-center gap-3 text-sm">
                        @if ($request->isResolved())
                            <button wire:click="reopen({{ $request->id }})" class="text-editorial-accent hover:underline">Reopen</button>
                        @else
                            <button wire:click="resolve({{ $request->id }})" class="text-editorial-accent hover:underline">Mark resolved</button>
                        @endif
                        <button wire:click="delete({{ $request->id }})" wire:confirm="Delete this request? This cannot be undone." class="text-editorial-muted hover:text-editorial-danger">Delete</button>
                    </div>
                </div>

                <p class="mt-3 text-sm text-editorial-body whitespace-pre-line break-words">{{ $request->details }}</p>

                <dl class="mt-3 grid gap-1 text-sm text-editorial-muted">
                    @if ($request->post)
                        <div>
                            <dt class="inline">Post:</dt>
                            <dd class="inline">
                                <a href="{{ route('posts.show', $request->post) }}" wire:navigate class="text-editorial-accent hover:underline">
                                    {{ $request->post->preview(80) ?? 'Post #'.$request->post->id }}
                                </a>
                            </dd>
                        </div>
                    @endif
                    @if ($request->name)
                        <div><dt class="inline">From:</dt> <dd class="inline">{{ $request->name }}</dd></div>
                    @endif
                    @if ($request->email)
                        <div>
                            <dt class="inline">Reply to:</dt>
                            <dd class="inline"><a href="mailto:{{ $request->email }}" class="text-editorial-accent hover:underline">{{ $request->email }}</a></dd>
                        </div>
                    @endif
                </dl>
            </div>
        @empty
            <p class="text-center text-editorial-muted">No removal requests.</p>
        @endforelse
    </div>

    <div class="mt-4">{{ $requests->links() }}</div>
</div>
