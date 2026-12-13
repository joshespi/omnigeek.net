<?php

namespace App\Support;

use App\Models\Category;
use App\Models\Series;
use App\Models\Tag;
use Illuminate\Support\Collection;

class PostFormOptions
{
    /**
     * The category/tag/series option sets shared by the compose and edit post forms.
     *
     * @return array{categories: Collection, tagHints: Collection, seriesHints: Collection}
     */
    public static function forRender(): array
    {
        return [
            'categories' => Category::orderBy('name')->get(),
            'tagHints' => Tag::orderBy('name')->pluck('name'),
            'seriesHints' => Series::orderBy('name')->pluck('name'),
        ];
    }
}
