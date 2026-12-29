<?php

namespace App\Livewire;

use App\Livewire\Concerns\HandlesPostModeration;
use App\Models\Series;
use Livewire\Component;
use Livewire\WithPagination;

class SeriesFeed extends Component
{
    use HandlesPostModeration;
    use WithPagination;

    public Series $series;

    public function mount(Series $series): void
    {
        $this->series = $series;
    }

    public function render()
    {
        $intro = $this->series->excerpt(160);

        $posts = $this->series->postsInOrder()
            ->withCardRelations()
            ->without('series')
            ->published()
            ->paginate(15);

        return view('livewire.series-feed', [
            'posts' => $posts,
            // Where "start reading" goes: the first published part (page 1 already has it).
            'first' => $posts->currentPage() === 1
                ? $posts->first()
                : $this->series->postsInOrder()->published()->first(),
        ])->layout('layouts.app', [
            'ogTitle' => $this->series->name,
            'ogDescription' => $intro !== ''
                ? $intro
                : 'A series of posts: '.$this->series->name.' on '.config('app.name').'.',
            // Null falls back to the site default image in the layout.
            'ogImage' => $this->series->coverUrl(),
            'feedUrl' => route('series.feed', $this->series),
        ]);
    }
}
