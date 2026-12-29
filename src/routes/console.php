<?php

use App\Enums\DigestCadence;
use Illuminate\Support\Facades\Schedule;

// Short lock: a scheduler killed mid-run (every deploy restarts it) must not hold up
// announcements for the default 24 hours. Overlap is safe, each post is claimed once.
Schedule::command('posts:announce')->everyMinute()->withoutOverlapping(10);

DigestCadence::current()->schedule(Schedule::command('digest:send')->withoutOverlapping());
