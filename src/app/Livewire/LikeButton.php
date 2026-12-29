<?php

namespace App\Livewire;

use App\Models\Post;
use App\Models\PostLike;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Component;

class LikeButton extends Component
{
    public const COOKIE = 'visitor_id';

    private const COOKIE_MINUTES = 60 * 24 * 365;

    private const CLICKS_PER_MINUTE = 30;

    #[Locked]
    public int $postId;

    // The id behind the cookie. Kept for the rest of the request because a cookie
    // queued by this click isn't on the incoming request yet.
    private ?string $visitorId = null;

    public function mount(Post $post): void
    {
        $this->postId = $post->id;
    }

    // Separate like/unlike actions rather than a toggle, so a double click that sends
    // the same action twice stays liked instead of cancelling itself out.
    public function like(): void
    {
        if (! $this->allowClick()) {
            return;
        }

        // Ignore the duplicate: concurrent requests are settled by the unique index.
        PostLike::insertOrIgnore([
            'post_id' => $this->postId,
            'visitor_hash' => $this->hash($this->visitorId() ?? $this->issueVisitorId()),
            'created_at' => now(),
        ]);
    }

    public function unlike(): void
    {
        if (! $this->allowClick() || ! $this->visitorId()) {
            return;
        }

        $this->ownLike()->delete();
    }

    private function allowClick(): bool
    {
        // Looked up again on every click: the page may have been open since before the
        // post was unpublished. anyFeed() so memes can be liked too.
        abort_unless(Post::anyFeed()->published()->whereKey($this->postId)->exists(), 404);

        // Keyed hash, so the cache never holds a readable address.
        $key = 'post-like:'.hash_hmac('sha256', (string) request()->ip(), config('app.key'));

        if (RateLimiter::tooManyAttempts($key, self::CLICKS_PER_MINUTE)) {
            $this->addError('like', 'Too many clicks. Please try again in a minute.');

            return false;
        }

        RateLimiter::hit($key, 60);

        return true;
    }

    // Null when the browser has no cookie, or one we didn't issue.
    private function visitorId(): ?string
    {
        if ($this->visitorId === null) {
            $cookie = request()->cookie(self::COOKIE);

            $this->visitorId = is_string($cookie) && Str::isUuid($cookie) ? $cookie : null;
        }

        return $this->visitorId;
    }

    private function issueVisitorId(): string
    {
        $this->visitorId = (string) Str::uuid();

        // Path, domain and secure fall back to the session cookie's settings.
        Cookie::queue(Cookie::make(self::COOKIE, $this->visitorId, self::COOKIE_MINUTES, httpOnly: true, sameSite: 'lax'));

        return $this->visitorId;
    }

    private function hash(string $visitorId): string
    {
        return hash('sha256', $visitorId);
    }

    private function ownLike(): Builder
    {
        return PostLike::where('post_id', $this->postId)->where('visitor_hash', $this->hash($this->visitorId()));
    }

    public function render()
    {
        return view('livewire.like-button', [
            'count' => PostLike::where('post_id', $this->postId)->count(),
            'liked' => $this->visitorId() !== null && $this->ownLike()->exists(),
        ]);
    }
}
