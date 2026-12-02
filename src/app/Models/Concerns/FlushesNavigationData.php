<?php

namespace App\Models\Concerns;

use App\Support\NavigationData;

// For models listed in the nav menus: drop the cached lists when one changes.
trait FlushesNavigationData
{
    protected static function bootFlushesNavigationData(): void
    {
        static::saved(function ($model) {
            if ($model->changesNavigation()) {
                NavigationData::flush();
            }
        });
        static::deleted(fn () => NavigationData::flush());
    }

    protected function changesNavigation(): bool
    {
        return true;
    }
}
