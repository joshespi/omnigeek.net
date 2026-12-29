<?php

namespace App\Livewire\Forms;

use App\Enums\Feed;
use App\Models\ActivityLog;
use App\Models\Post;
use App\Models\Series;
use App\Models\Tag;
use App\Support\PostMediaHandler;
use App\Support\SiteTime;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Validate;
use Livewire\Form;
use Throwable;

class PostForm extends Form
{
    #[Validate('nullable|string|max:255')]
    public string $title = '';

    #[Validate('nullable|string|max:10000')]
    public string $body = '';

    #[Validate('nullable|string|max:255')]
    public string $youtube = '';

    #[Validate(['selectedCategories' => 'array', 'selectedCategories.*' => 'integer|exists:categories,id'])]
    public array $selectedCategories = [];

    #[Validate('nullable|string|max:255')]
    public string $tags = '';

    #[Validate('nullable|string|max:255')]
    public string $series = '';

    #[Validate('nullable|integer|min:1|max:999')]
    public ?int $seriesPart = null;

    #[Validate('nullable|date')]
    public string $publishedAt = '';

    // The date field as it was when the form opened, to tell whether the author changed it.
    public string $loadedPublishedAt = '';

    // Public changelog line. Blank on an existing post = a silent fix, nothing shown to readers.
    #[Validate('nullable|string|max:255')]
    public string $editNote = '';

    public bool $toMemes = false;

    public bool $nsfw = false;

    public function setFromPost(Post $post): void
    {
        $this->editNote = '';

        $post->loadMissing('categories', 'tags', 'series');

        $this->title = $post->title ?? '';
        $this->body = $post->body ?? '';
        $this->youtube = $post->youtube_id ?? '';
        $this->selectedCategories = $post->categories->pluck('id')->map(intval(...))->all();
        $this->tags = $post->tags->pluck('name')->implode(' ');
        $this->series = $post->series?->name ?? '';
        $this->seriesPart = $post->series_part;
        $this->publishedAt = $this->loadedPublishedAt = SiteTime::toField($post->published_at);
        $this->toMemes = $post->feed === Feed::Memes;
        $this->nsfw = $post->nsfw;
    }

    // $draft comes from the action the author chose, never from a client-writable field:
    // true saves a draft, false publishes, null keeps an existing post as it is.
    public function save(?Post $post = null, array $media = [], ?bool $draft = null): Post
    {
        $this->validate();

        $wasDraft = $post !== null && $post->is_draft;
        $isDraft = $draft ?? $wasDraft;

        // A stale tab can still offer "Save draft" or "Publish" after the post went out.
        if ($draft !== null && $post && ! $wasDraft) {
            throw ValidationException::withMessages([
                'form.body' => __('This post is already published. Reload the page to edit it.'),
            ]);
        }

        $youtubeId = Post::parseYoutubeId($this->youtube);

        if ($this->youtube && ! $youtubeId) {
            throw ValidationException::withMessages([
                'form.youtube' => __('That does not look like a valid YouTube URL.'),
            ]);
        }

        $hasExistingMedia = $post && $post->media()->exists();

        // A title alone is enough to start a draft, not to publish.
        $hasDraftTitle = $isDraft && trim($this->title) !== '';

        if (trim($this->body) === '' && empty($media) && ! $hasExistingMedia && ! $youtubeId && ! $hasDraftTitle) {
            throw ValidationException::withMessages([
                'form.body' => $isDraft
                    ? __('Add a title, write something, add media, or paste a YouTube link.')
                    : __('Write something, add media, or paste a YouTube link.'),
            ]);
        }

        // Before the transaction: encoding is slow, and the open transaction holds row locks.
        $storedMedia = PostMediaHandler::storeAll($media);

        $committed = false;

        try {
            // posts:announce must not see a live post before its categories and tags, which
            // subscriber filters match, are saved.
            return DB::transaction(function () use ($post, $storedMedia, $youtubeId, $wasDraft, $isDraft, &$committed) {
                DB::afterCommit(function () use (&$committed) {
                    $committed = true;
                });

                return $this->persist($post, $storedMedia, $youtubeId, $wasDraft, $isDraft);
            });
        } catch (Throwable $e) {
            // Work queued for after the commit can fail too, when the post already uses the files.
            if (! $committed) {
                PostMediaHandler::discard($storedMedia);
            }

            throw $e;
        }
    }

    /** @param  list<array{path: string, type: string}>  $storedMedia */
    private function persist(?Post $post, array $storedMedia, ?string $youtubeId, bool $wasDraft, bool $isDraft): Post
    {
        // Series group main-feed reads, not memes — resolve only when staying on the main feed.
        $series = (! $this->toMemes && trim($this->series) !== '')
            ? Series::firstByName($this->series)
            : null;

        $attributes = [
            'title' => trim($this->title) ?: null,
            'body' => trim($this->body) ?: null,
            'youtube_id' => $youtubeId,
            'published_at' => $this->publishDate($post, $isDraft),
            'feed' => $this->toMemes ? Feed::Memes : Feed::Main,
            // NSFW only applies to memes — a main-feed post is never marked NSFW.
            'nsfw' => $this->toMemes && $this->nsfw,
            'series_id' => $series?->id,
            'series_part' => $series ? $this->seriesPart : null,
        ];

        $isNew = ! $post;

        $post ??= auth()->user()->posts()->make();
        $post->fill($attributes);
        $post->is_draft = $isDraft;

        // My drafts lists the last changed first, and tags or categories alone don't touch the row.
        if ($isDraft) {
            $post->updated_at = now();
        }

        $post->save();

        PostMediaHandler::attachStored($post, $storedMedia);

        $post->categories()->sync($this->selectedCategories);
        $post->tags()->sync(Tag::fromText($this->tags)->pluck('id'));

        if ($isNew) {
            ActivityLog::record($isDraft ? 'post.draft' : 'post.create', 'post', $post->id, $post->preview(80), ['feed' => $post->feed->value]);
        } elseif ($wasDraft) {
            // No public changelog for a draft: readers never saw the earlier text.
            if (! $isDraft) {
                ActivityLog::record('post.publish', 'post', $post->id, $post->preview(80), ['feed' => $post->feed->value]);
            }
        } elseif (($note = trim($this->editNote)) !== '') {
            $post->edits()->create(['note' => $note, 'edited_at' => now()]);
            ActivityLog::record('post.edit', 'post', $post->id, $post->preview(80), ['note' => $note]);
        }

        $this->editNote = '';

        return $post->refresh();
    }

    private function publishDate(?Post $post, bool $isDraft): ?Carbon
    {
        $date = $this->chosenDate($post);

        // Feeds would otherwise sort an undated post by the day it was first written. A live
        // post keeps the date it has; a draft or scheduled post goes out now.
        if ($date === null && $post && ! $isDraft) {
            return $post->isPublished() ? $post->published_at : now();
        }

        return $date;
    }

    private function chosenDate(?Post $post): ?Carbon
    {
        // An untouched field keeps the stored moment: the field has no seconds, and an hour
        // repeated when clocks go back would otherwise come back as the earlier one. Compared
        // with the value loaded, because a draft may have been published since.
        if ($post && $this->publishedAt === $this->loadedPublishedAt) {
            return $post->published_at;
        }

        return $this->publishedAt ? SiteTime::fromField($this->publishedAt) : null;
    }
}
