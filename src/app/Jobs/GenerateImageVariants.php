<?php

namespace App\Jobs;

use App\Models\Contracts\ImageOwner;
use App\Support\ImageVariants;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Queue\Queueable;

class GenerateImageVariants implements ShouldQueue
{
    use Queueable;

    // Deleted before the job ran: nothing to copy, not a failure.
    public bool $deleteWhenMissingModels = true;

    // A bad image stays bad. Pages use the original, and images:variants can try again.
    public int $tries = 1;

    public function __construct(public Model&ImageOwner $owner) {}

    public function handle(): void
    {
        try {
            ImageVariants::generate($this->owner);
        } catch (\Throwable $e) {
            ImageVariants::logFailure($this->owner, $e);
        }
    }
}
