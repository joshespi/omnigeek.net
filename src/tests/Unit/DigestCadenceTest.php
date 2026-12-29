<?php

namespace Tests\Unit;

use App\Enums\DigestCadence;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

class DigestCadenceTest extends TestCase
{
    use RefreshDatabase;

    public function test_current_falls_back_to_weekly_when_the_table_is_missing(): void
    {
        Schema::drop('settings');

        $this->assertSame(DigestCadence::Weekly, DigestCadence::current());
    }

    public function test_current_falls_back_to_weekly_when_the_database_is_unavailable(): void
    {
        DigestCadence::Daily->store();
        $default = config('database.default');
        config([
            'database.connections.broken' => ['driver' => 'sqlite', 'database' => '/nonexistent/db.sqlite'],
            'database.default' => 'broken',
        ]);

        try {
            $this->assertSame(DigestCadence::Weekly, DigestCadence::current());
        } finally {
            config(['database.default' => $default]);
        }
    }

    public function test_current_falls_back_to_weekly_for_an_unrecognized_value(): void
    {
        DB::table('settings')->insert(['key' => 'digest_cadence', 'value' => 'fortnightly']);

        $this->assertSame(DigestCadence::Weekly, DigestCadence::current());
    }

    public function test_the_stored_cadence_survives_clearing_the_cache(): void
    {
        DigestCadence::Monthly->store();
        DigestCadence::Daily->store();

        $this->artisan('cache:clear')->assertSuccessful();

        $this->assertSame(DigestCadence::Daily, DigestCadence::current());
        $this->assertDatabaseCount('settings', 1);
    }

    public function test_the_migration_copies_a_cached_cadence(): void
    {
        Cache::forever('digest_cadence', 'monthly');

        $this->rerunSettingsMigration();

        $this->assertSame(DigestCadence::Monthly, DigestCadence::current());
    }

    public function test_the_migration_ignores_an_invalid_cached_cadence(): void
    {
        Cache::forever('digest_cadence', 'fortnightly');

        $this->rerunSettingsMigration();

        $this->assertDatabaseCount('settings', 0);
    }

    public function test_the_migration_survives_an_unusable_cache(): void
    {
        Cache::shouldReceive('get')->andThrow(new RuntimeException('cache table missing'));

        $this->rerunSettingsMigration();

        $this->assertDatabaseCount('settings', 0);
    }

    public function test_the_digest_is_due_at_8am_in_the_site_zone_all_year(): void
    {
        $daily = $this->eventFor(DigestCadence::Daily);
        $weekly = $this->eventFor(DigestCadence::Weekly);
        $monthly = $this->eventFor(DigestCadence::Monthly);

        // Winter, UTC-7. 4 January 2027 is a Monday.
        $this->assertDueAt('2027-01-04 15:00', $daily, $weekly);
        $this->assertNotDueAt('2027-01-04 08:00', $daily, $weekly);
        $this->assertDueAt('2027-01-01 15:00', $monthly);

        // Summer, UTC-6. 5 July 2027 is a Monday.
        $this->assertDueAt('2027-07-05 14:00', $daily, $weekly);
        $this->assertNotDueAt('2027-07-05 15:00', $daily, $weekly);
        $this->assertDueAt('2027-07-01 14:00', $monthly);
    }

    public function test_the_registered_digest_runs_in_the_site_zone(): void
    {
        $event = collect(app(Schedule::class)->events())
            ->first(fn (Event $event) => str_contains((string) $event->command, 'digest:send'));

        $this->assertNotNull($event);
        $this->assertSame('America/Denver', $event->timezone);
    }

    public function test_the_window_reaches_back_to_the_previous_run_across_clock_changes(): void
    {
        // Clocks go back on 7 November 2027 and forward on 14 March 2027.
        $this->assertWindow('2027-11-06 14:00:00', DigestCadence::Daily, '2027-11-07 15:00:00');
        $this->assertWindow('2027-03-13 15:00:00', DigestCadence::Daily, '2027-03-14 14:00:00');
        $this->assertWindow('2027-11-01 14:00:00', DigestCadence::Weekly, '2027-11-08 15:00:00');
        $this->assertWindow('2027-11-01 14:00:00', DigestCadence::Monthly, '2027-12-01 15:00:00');
    }

    public function test_the_monthly_window_is_right_where_8am_is_still_the_previous_day_in_utc(): void
    {
        config(['app.display_timezone' => 'Asia/Tokyo']);

        // 1 March to 1 April, 8am in Tokyo.
        $this->assertWindow('2027-02-28 23:00:00', DigestCadence::Monthly, '2027-03-31 23:00:00');
    }

    private function assertWindow(string $expected, DigestCadence $cadence, string $now): void
    {
        // toDateTimeString, not an instant: query bindings use the wall time, so it must be UTC.
        $this->assertSame($expected, $cadence->windowStart(Carbon::parse($now, 'UTC'))->toDateTimeString());
    }

    private function rerunSettingsMigration(): void
    {
        Schema::drop('settings');

        (require database_path('migrations/2026_12_28_000100_create_settings_table.php'))->up();
    }

    private function eventFor(DigestCadence $cadence): Event
    {
        return tap(app(Schedule::class)->command('digest:send'), $cadence->schedule(...));
    }

    private function assertDueAt(string $utc, Event ...$events): void
    {
        $this->travelTo(Carbon::parse($utc, 'UTC'));

        foreach ($events as $event) {
            $this->assertTrue($event->isDue($this->app), "{$event->expression} should be due at {$utc} UTC");
        }
    }

    private function assertNotDueAt(string $utc, Event ...$events): void
    {
        $this->travelTo(Carbon::parse($utc, 'UTC'));

        foreach ($events as $event) {
            $this->assertFalse($event->isDue($this->app), "{$event->expression} should not be due at {$utc} UTC");
        }
    }
}
