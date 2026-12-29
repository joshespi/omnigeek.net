<?php

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

// Dates are stored in UTC (app.timezone); people read and type them in the site's zone.
class SiteTime
{
    private const FIELD_FORMAT = 'Y-m-d\TH:i';

    public static function zone(): string
    {
        return config('app.display_timezone');
    }

    public static function local(CarbonInterface $date): CarbonInterface
    {
        return $date->copy()->setTimezone(self::zone());
    }

    // Value for a datetime-local input.
    public static function toField(?CarbonInterface $date): string
    {
        return $date ? self::local($date)->format(self::FIELD_FORMAT) : '';
    }

    // A time skipped in spring moves forward an hour; one repeated in autumn means the first.
    // Back to UTC because Eloquent and query bindings store the wall time as is.
    public static function fromField(string $value): Carbon
    {
        return Carbon::parse($value, self::zone())->setTimezone(config('app.timezone'));
    }
}
