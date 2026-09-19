<?php

namespace Tests\Feature\Console;

use Illuminate\Console\Scheduling\Schedule;
use Tests\TestCase;

class TelescopeScheduleTest extends TestCase
{
    public function test_telescope_pruning_is_scheduled_daily_with_48_hour_retention(): void
    {
        $events = collect($this->app->make(Schedule::class)->events())
            ->filter(fn ($event): bool => str_contains($event->command, 'telescope:prune --hours=48'));

        $this->assertCount(1, $events);
        $this->assertSame('0 0 * * *', $events->sole()->expression);
    }
}
