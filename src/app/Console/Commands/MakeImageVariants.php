<?php

namespace App\Console\Commands;

use App\Models\Contracts\ImageOwner;
use App\Models\PostMedia;
use App\Models\Series;
use App\Support\ImageVariants;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

#[Signature('images:variants {--dry-run : Only print the image count, estimated size and free disk space}')]
#[Description('Make smaller copies of the post images and series covers that have none yet')]
class MakeImageVariants extends Command
{
    public function handle(): int
    {
        return $this->option('dry-run') ? $this->estimate() : $this->generate();
    }

    private function estimate(): int
    {
        $count = $bytes = $unreadable = 0;

        $this->eachPending(function (Model&ImageOwner $owner) use (&$count, &$bytes, &$unreadable) {
            $size = ImageVariants::estimate($owner->imagePath());

            $count++;
            $bytes += $size ?? 0;
            $unreadable += $size === null ? 1 : 0;
        });

        $free = @disk_free_space(Storage::disk('public')->path(''));

        $this->line("Images to process: {$count}");
        $this->line('Estimated size of the copies: '.$this->readable($bytes));
        $this->line('Free disk space: '.($free === false ? 'unknown' : $this->readable($free)));

        if ($unreadable > 0) {
            $this->warn("Missing or unreadable images: {$unreadable}");
        }

        return self::SUCCESS;
    }

    private function generate(): int
    {
        $done = $failed = 0;

        $this->eachPending(function (Model&ImageOwner $owner) use (&$done, &$failed) {
            try {
                // False means it was deleted, replaced or finished by the queue meanwhile.
                $done += ImageVariants::generate($owner) ? 1 : 0;
            } catch (\Throwable $e) {
                $failed++;
                ImageVariants::logFailure($owner, $e);
                $this->warn("Failed: {$owner->getTable()} {$owner->getKey()}: {$e->getMessage()}");
            }
        });

        $this->info("Processed {$done} image(s), {$failed} failed.");

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }

    // Number::fileSize() needs the intl extension, which the image doesn't have.
    private function readable(float $bytes): string
    {
        foreach (['B', 'KB', 'MB', 'GB'] as $unit) {
            if ($bytes < 1024) {
                return round($bytes, 1).' '.$unit;
            }

            $bytes /= 1024;
        }

        return round($bytes, 1).' TB';
    }

    /** @param  callable(Model&ImageOwner): void  $callback */
    private function eachPending(callable $callback): void
    {
        // By id, because processing a row takes it out of the filter.
        foreach ([PostMedia::class, Series::class] as $model) {
            $model::query()->awaitingCopies()->chunkById(100, fn ($items) => $items->each($callback));
        }
    }
}
