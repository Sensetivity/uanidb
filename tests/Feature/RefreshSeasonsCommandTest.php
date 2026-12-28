<?php

namespace Tests\Feature;

use App\Domain\Catalog\Enums\AnimeStatusEnum;
use App\Domain\Catalog\Enums\AnimeTypeEnum;
use App\Models\Anime;
use App\Models\Season;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RefreshSeasonsCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_option_also_fills_finished_anime(): void
    {
        $finished = $this->finishedAnime();

        $this->artisan('seasons:refresh', ['--all' => true])
            ->expectsOutputToContain('Premieres marked: 1')
            ->expectsOutputToContain('Links added: 3')
            ->assertSuccessful();

        $this->assertSame('Зима 2024', $finished->premiereSeasons()->sole()->name);
        $this->assertSame(3, $finished->seasons()->count());
    }

    public function test_dry_run_reports_changes_without_saving_them(): void
    {
        $this->finishedAnime();

        $this->artisan('seasons:refresh', ['--all' => true, '--dry-run' => true])
            ->expectsOutputToContain('nothing was saved')
            ->expectsOutputToContain('Links added: 3')
            ->assertSuccessful();

        $this->assertDatabaseEmpty('anime_season');
        $this->assertDatabaseEmpty('seasons');
    }

    public function test_is_scheduled_daily(): void
    {
        $this->artisan('schedule:list')->expectsOutputToContain('seasons:refresh')->assertSuccessful();
    }

    public function test_updates_only_airing_anime_by_default(): void
    {
        $finished = $this->finishedAnime();
        $airing = Anime::factory()->create([
            'type' => AnimeTypeEnum::TV, 'status' => AnimeStatusEnum::AIRING, 'aired_from' => '2026-07-05',
        ]);

        $this->artisan('seasons:refresh')->expectsOutputToContain('Осінь 2026')->assertSuccessful();

        $this->assertSame('Осінь 2026', Season::query()->where('is_current', true)->sole()->name);
        $this->assertSame(2, $airing->seasons()->count());
        $this->assertSame(0, $finished->seasons()->count());
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-26 12:00:00');
    }

    private function finishedAnime(): Anime
    {
        return Anime::factory()->create([
            'type' => AnimeTypeEnum::TV, 'status' => AnimeStatusEnum::FINISHED,
            'aired_from' => '2024-01-10', 'aired_to' => '2024-09-20',
        ]);
    }
}
