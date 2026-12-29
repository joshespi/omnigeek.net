<?php

namespace App\Enums;

use App\Support\SiteTime;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

enum DigestCadence: string
{
    case Daily = 'daily';
    case Weekly = 'weekly';
    case Monthly = 'monthly';

    private const SETTING_KEY = 'digest_cadence';

    // Read on every console boot (routes/console.php), possibly before the table or even the
    // database exists, so any failure means the default.
    public static function current(): self
    {
        try {
            $value = (string) DB::table('settings')->where('key', self::SETTING_KEY)->value('value');
        } catch (Throwable) {
            return self::Weekly;
        }

        return self::tryFrom($value) ?? self::Weekly;
    }

    public function store(): void
    {
        DB::table('settings')->upsert(['key' => self::SETTING_KEY, 'value' => $this->value], ['key'], ['value']);
    }

    public function label(): string
    {
        return match ($this) {
            self::Daily => 'Daily (8am)',
            self::Weekly => 'Weekly (Mondays 8am)',
            self::Monthly => 'Monthly (1st, 8am)',
        };
    }

    public function noun(): string
    {
        return $this->value;
    }

    public function windowStart(Carbon $now): Carbon
    {
        // Step back in the site zone, like the schedule: across a clock change the previous
        // run was not a whole number of 24-hour days ago.
        $local = SiteTime::local($now);

        $start = match ($this) {
            self::Daily => $local->subDay(),
            self::Weekly => $local->subWeek(),
            self::Monthly => $local->subMonth(),
        };

        return $start->setTimezone($now->getTimezone());
    }

    public function schedule(Event $event): void
    {
        $event->timezone(SiteTime::zone());

        match ($this) {
            self::Daily => $event->dailyAt('08:00'),
            self::Weekly => $event->weekly()->mondays()->at('08:00'),
            self::Monthly => $event->monthlyOn(1, '08:00'),
        };
    }

    public static function options(): array
    {
        return collect(self::cases())
            ->mapWithKeys(fn (self $c) => [$c->value => $c->label()])
            ->all();
    }
}
