<?php

namespace App\Console\Commands;

use App\Enums\Feed;
use App\Jobs\NotifySubscribersOfNewPost;
use App\Models\Post;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('posts:announce')]
#[Description('Email instant subscribers about posts that have gone live')]
class AnnouncePosts extends Command
{
    public function handle(): int
    {
        $announced = 0;

        foreach (Post::anyFeed()->published()->whereNull('announced_at')->oldest('id')->get() as $post) {
            // Claim before dispatching: a crash in between loses this email, which beats
            // sending it twice. toBase() leaves updated_at (sitemap lastmod) alone.
            $claimed = Post::anyFeed()->published()
                ->whereKey($post->getKey())
                ->whereNull('announced_at')
                ->toBase()
                ->update(['announced_at' => now()]);

            // Memes are low-signal junk — never email subscribers about them.
            if ($claimed === 1 && $post->feed === Feed::Main) {
                NotifySubscribersOfNewPost::dispatch($post);
                $announced++;
            }
        }

        $this->info("Announced {$announced} post(s).");

        return self::SUCCESS;
    }
}
