<?php

namespace App\Console\Commands;

use App\Enums\DigestCadence;
use App\Enums\SubscriptionFrequency;
use App\Models\Post;
use App\Models\Subscription;
use App\Notifications\DigestNotification;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;

#[Signature('digest:send')]
#[Description('Send the digest to non-instant subscribers on the active cadence')]
class SendDigest extends Command
{
    public function handle(): int
    {
        // Whole seconds, like the stored timestamps. Each digest covers [cutoff, $now), so a
        // post announced during this very second goes in the next one: not lost, not repeated.
        $now = now()->startOfSecond();
        $cadence = DigestCadence::current();

        $subscribers = Subscription::forEmailDelivery(SubscriptionFrequency::Digest)->get();

        if ($subscribers->isEmpty()) {
            $this->info('Digest queued for 0 subscriber(s).');

            return self::SUCCESS;
        }

        // A subscriber's first run has no previous one to continue from. To the minute, because the
        // scheduler starts some seconds later each time. Nothing can repeat.
        $cutoffFor = fn (Subscription $sub): Carbon => $sub->last_notified_at ?? $cadence->windowStart($now)->startOfMinute();

        // Only what wantsPost() (categories/tags/series) and the mail body (user) need —
        // not the full withFeedRelations() set, which would bloat every queued mail.
        $candidates = Post::with('user', 'categories', 'tags', 'series')
            ->published()
            ->where('announced_at', '>=', $subscribers->min($cutoffFor))
            ->where('announced_at', '<', $now)
            ->latest('announced_at')
            ->get();

        // One subscriber's failure (bad email, transient DB error) must not abort the
        // filter() and skip everyone after them — isolate and keep going.
        $sent = $subscribers->filter(function (Subscription $sub) use ($candidates, $cutoffFor, $cadence, $now) {
            $posts = $candidates
                ->where('announced_at', '>=', $cutoffFor($sub))
                ->filter(fn (Post $post) => $sub->wantsPost($post))
                ->values();

            try {
                if ($posts->isNotEmpty()) {
                    Notification::route('mail', $sub->email)
                        ->notify(new DigestNotification($posts, $sub, $cadence));
                }

                // Also with nothing to send: it marks how far this subscriber is covered, so
                // the next run picks up there even when runs were late or missed.
                $sub->update(['last_notified_at' => $now]);

                return $posts->isNotEmpty();
            } catch (\Throwable $e) {
                report($e);

                return false;
            }
        })->count();

        $this->info("Digest queued for {$sent} subscriber(s).");

        return self::SUCCESS;
    }
}
