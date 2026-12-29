<?php

namespace App\Livewire;

use App\Livewire\Concerns\HandlesPostModeration;
use App\Models\Post;
use Livewire\Component;
use Livewire\WithPagination;

class Drafts extends Component
{
    use HandlesPostModeration;
    use WithPagination;

    protected function afterDelete(): void
    {
        $this->resetPage();
    }

    public function render()
    {
        abort_unless(auth()->check(), 403);

        return view('livewire.drafts', [
            'posts' => Post::anyFeed()
                ->where('user_id', auth()->id())
                ->where('is_draft', true)
                ->latest('updated_at')
                ->latest('id')
                ->paginate(15),
        ])->layout('layouts.app', [
            'ogTitle' => 'My drafts',
            'robots' => 'noindex,nofollow',
        ]);
    }
}
