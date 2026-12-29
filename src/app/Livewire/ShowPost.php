<?php

namespace App\Livewire;

use App\Enums\Feed;
use App\Livewire\Concerns\HandlesPostModeration;
use App\Models\Post;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Livewire\Attributes\On;
use Livewire\Component;

class ShowPost extends Component
{
    use HandlesPostModeration;

    public Post $post;

    public function mount(Post $post): void
    {
        // 404 (not 403) so a scheduled post's existence isn't revealed before it's live.
        abort_unless($post->canView(auth()->user()), 404);

        $this->redirectToCurrentUrl($post);

        $this->post = $post->load('user', 'categories', 'tags', 'media', 'series', 'edits');

        if ($post->isPublished() && ! $this->isCrawler()) {
            $post->recordView();
        }
    }

    // Old, mistyped or pre-retitle links go to the post's current URL. Only called from
    // mount(), so retitling an open page never redirects a Livewire update.
    protected function redirectToCurrentUrl(Post $post): void
    {
        $route = request()->route();

        if (! $route?->named('posts.show') || $route->originalParameter('post') === (string) $post->getRouteKey()) {
            return;
        }

        $query = request()->getQueryString();

        // no-cache: browsers keep a bare 301 indefinitely, so a title changed and then
        // changed back would leave them bouncing between two cached redirects.
        // Built directly because Livewire swaps out redirect() while a component mounts.
        abort(new RedirectResponse(
            route('posts.show', $post).($query === null ? '' : '?'.$query),
            301,
            ['Cache-Control' => 'no-cache, private'],
        ));
    }

    // The inline editor logged a new changelog entry; reload so the badge and list update.
    #[On('post-edited')]
    public function refreshEdits(): void
    {
        $this->post->load('edits');
    }

    // Link-preview fetchers and search bots hit post URLs constantly; they aren't readers.
    // "bot" must be followed by a separator (Googlebot/2.1, Slackbot-…) so device names
    // like "CUBOT X30" in real phone user agents don't match.
    protected function isCrawler(): bool
    {
        return (bool) preg_match('/bot(?:[\/\-_;)]|$)|crawl|spider|slurp|preview|facebookexternalhit|embedly|discord|whatsapp|telegram/i', request()->userAgent() ?? '');
    }

    // Gather the post's series siblings (published only) plus its prev/next neighbours,
    // so the single-post view can show "Part N of M" and let the reader walk the series.
    protected function seriesContext(): ?array
    {
        if (! $this->post->series_id) {
            return null;
        }

        $posts = $this->post->series
            ->postsInOrder()
            ->published()
            ->get(['id', 'title', 'excerpt', 'series_part', 'published_at', 'created_at']);

        $index = $posts->search(fn (Post $p) => $p->id === $this->post->id);

        // The current post is unpublished/scheduled — nothing meaningful to anchor against.
        if ($index === false) {
            return null;
        }

        return [
            'series' => $this->post->series,
            'posts' => $posts,
            'position' => $index + 1,
            'total' => $posts->count(),
            'prev' => $index > 0 ? $posts->get($index - 1) : null,
            'next' => $posts->get($index + 1),
        ];
    }

    protected function afterDelete(): void
    {
        $this->redirect(route('home'), navigate: true);
    }

    protected function relatedPosts(): Collection
    {
        if (! $this->post->isIndexable() || ($this->post->categories->isEmpty() && $this->post->tags->isEmpty())) {
            return new Collection;
        }

        return Post::withCardRelations()
            ->indexable()
            ->relatedTo($this->post)
            ->latestForFeed()
            ->limit(3)
            ->get();
    }

    protected function afterMove(Post $post, Feed $target): void
    {
        // The action updated a separate route-bound instance; mirror the new feed on
        // our mounted post so the label/button flip on re-render — no query, no
        // relation reload (refresh() would re-fetch all 4 eager-loaded relations).
        $this->post->feed = $target;
    }

    public function render()
    {
        $plain = $this->post->plainBody();
        $description = $plain !== ''
            ? str($plain)->limit(160)->toString()
            : 'A post by '.$this->post->user->name.' on '.config('app.name').'.';

        // NSFW memes sit behind a click-to-reveal gate on the page, so they must not
        // leak their image into link previews, nor be indexed.
        $image = $this->post->nsfw ? null : $this->post->media->firstWhere('type', 'image')?->url();

        return view('livewire.show-post', [
            'canEdit' => $this->post->canEdit(auth()->user()),
            'series' => $this->seriesContext(),
            'related' => $this->relatedPosts(),
            'image' => $image,
            // Rendered once here and reused by the JSON-LD — each call is a full Markdown parse.
            'plain' => $plain,
        ])->layout('layouts.app', [
            'ogTitle' => $this->post->title ?: $this->post->user->name.' on '.config('app.name'),
            'ogDescription' => $description,
            'ogImage' => $image,
            'ogUrl' => route('posts.show', $this->post),
            'ogType' => 'article',
            'ogPublished' => $this->post->displayDate()->toAtomString(),
            'robots' => $this->post->isIndexable() ? null : 'noindex,nofollow',
        ]);
    }
}
