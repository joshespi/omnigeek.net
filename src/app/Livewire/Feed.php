<?php

namespace App\Livewire;

use App\Livewire\Concerns\HandlesPostModeration;
use App\Models\Post;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithPagination;

class Feed extends Component
{
    use HandlesPostModeration;
    use WithPagination;

    // Divisible by 2 and 3 so the card grid ends on a full row at both column counts.
    private const PER_PAGE = 18;

    #[On('post-created')]
    public function onPostCreated(): void
    {
        $this->resetPage();
    }

    protected function afterDelete(): void
    {
        $this->resetPage();
    }

    #[Layout('layouts.app')]
    public function render()
    {
        return view('livewire.feed', [
            'posts' => $this->posts(),
        ]);
    }

    /**
     * Page one holds the full-width featured post plus a full grid, so it takes
     * one more post than later pages. The total leaves the featured post out so
     * the page count matches.
     */
    private function posts(): LengthAwarePaginator
    {
        $query = Post::withCardRelations()->published()->latestForFeed();
        $gridTotal = max(0, $query->count() - 1);
        // Not getPage(): that returns whatever the client sent, unchecked.
        $page = Paginator::resolveCurrentPage();
        $firstPage = $page === 1;

        $posts = $query
            ->skip($firstPage ? 0 : ($page - 1) * self::PER_PAGE + 1)
            ->take($firstPage ? self::PER_PAGE + 1 : self::PER_PAGE)
            ->get();

        return new LengthAwarePaginator($posts, $gridTotal, self::PER_PAGE, $page);
    }
}
