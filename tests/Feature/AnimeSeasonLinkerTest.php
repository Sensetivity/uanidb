<?php

namespace Tests\Feature;

use App\Domain\Catalog\Enums\AnimeStatusEnum;
use App\Domain\Catalog\Enums\AnimeTypeEnum;
use App\Domain\Catalog\Enums\SeasonOfYearEnum;
use App\Domain\Catalog\Seasons\AnimeSeasonLinker;
use App\Domain\Catalog\Seasons\SeasonPeriod;
use App\Models\Anime;
use App\Models\Season;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AnimeSeasonLinkerTest extends TestCase
{
    use RefreshDatabase;

    private AnimeSeasonLinker $linker;

    /** @return array<string, array{AnimeTypeEnum, AnimeStatusEnum}> */
    public static function singleSeasonAnime(): array
    {
        return [
            'finished OVA' => [AnimeTypeEnum::OVA, AnimeStatusEnum::FINISHED],
            'airing OVA' => [AnimeTypeEnum::OVA, AnimeStatusEnum::AIRING],
            'finished movie' => [AnimeTypeEnum::MOVIE, AnimeStatusEnum::FINISHED],
            'finished special' => [AnimeTypeEnum::SPECIAL, AnimeStatusEnum::FINISHED],
            'upcoming TV' => [AnimeTypeEnum::TV, AnimeStatusEnum::NOT_YET_AIRED],
        ];
    }

    /** @return array<string, array{string, array<int, string>}> */
    public static function startDatesBeforeTheLinkedSeason(): array
    {
        return [
            '14 days before' => ['2023-09-17', ['Осінь 2023 *']],
            '15 days before' => ['2023-09-16', ['Літо 2023 *', 'Осінь 2023']],
        ];
    }

    public function test_airing_anime_continues_until_the_current_season(): void
    {
        $anime = $this->anime(AnimeTypeEnum::ONA, AnimeStatusEnum::AIRING, '2026-01-10');
        $this->linker->syncPremiere($anime);

        $this->assertSame(3, $this->linker->extendContinuing($anime));

        $this->assertSame(['Зима 2026 *', 'Весна 2026', 'Літо 2026', 'Осінь 2026'], $this->links($anime));
    }

    public function test_airing_anime_with_a_future_premiere_gets_no_continuing_seasons(): void
    {
        $anime = $this->anime(AnimeTypeEnum::TV, AnimeStatusEnum::AIRING, '2027-01-10');
        $this->linker->syncPremiere($anime);

        $this->assertSame(0, $this->linker->extendContinuing($anime, fillGaps: true));

        $this->assertSame(['Зима 2027 *'], $this->links($anime));
    }

    public function test_anime_without_a_start_date_gets_no_links(): void
    {
        $anime = $this->anime(AnimeTypeEnum::TV, AnimeStatusEnum::AIRING, null);

        $this->linker->syncPremiere($anime);

        $this->assertSame(0, $this->linker->extendContinuing($anime));
        $this->assertSame([], $this->links($anime));
    }

    public function test_deleted_season_is_linked_without_being_restored(): void
    {
        $season = $this->season(2024, SeasonOfYearEnum::Winter);
        $season->delete();
        $anime = $this->anime(AnimeTypeEnum::TV, AnimeStatusEnum::FINISHED, '2024-01-10');

        $this->linker->syncPremiere($anime);

        $this->assertSoftDeleted($season);
        $this->assertDatabaseHas('anime_season', ['anime_id' => $anime->id, 'season_id' => $season->id, 'is_premiere' => true]);
    }

    public function test_filling_gaps_restores_missing_seasons_but_a_regular_update_does_not(): void
    {
        $anime = $this->anime(AnimeTypeEnum::TV, AnimeStatusEnum::FINISHED, '2024-01-10', '2024-12-20');
        $this->linker->syncPremiere($anime);
        $anime->seasons()->attach($this->season(2024, SeasonOfYearEnum::Summer));

        $this->linker->extendContinuing($anime);
        $this->assertSame(['Зима 2024 *', 'Літо 2024', 'Осінь 2024'], $this->links($anime));

        $this->linker->extendContinuing($anime, fillGaps: true);
        $this->assertSame(['Зима 2024 *', 'Весна 2024', 'Літо 2024', 'Осінь 2024'], $this->links($anime));
    }

    public function test_mal_premiere_wins_over_the_start_date(): void
    {
        $anime = $this->anime(AnimeTypeEnum::TV, AnimeStatusEnum::FINISHED, '2023-09-29');

        $this->linker->syncPremiere($anime, new SeasonPeriod(2023, SeasonOfYearEnum::Fall));

        $this->assertSame(['Осінь 2023 *'], $this->links($anime));
    }

    public function test_marking_the_current_season_clears_the_previous_one(): void
    {
        $previous = $this->season(2026, SeasonOfYearEnum::Summer, ['is_current' => true]);

        $current = $this->linker->markCurrent();

        $this->assertSame('Осінь 2026', $current->name);
        $this->assertFalse($previous->refresh()->is_current);
        $this->assertSame([$current->id], Season::query()->where('is_current', true)->pluck('id')->all());
    }

    #[DataProvider('singleSeasonAnime')]
    public function test_other_types_and_statuses_keep_only_the_premiere(AnimeTypeEnum $type, AnimeStatusEnum $status): void
    {
        $anime = $this->anime($type, $status, '2024-01-10', '2024-12-20');
        $this->linker->syncPremiere($anime);

        $this->linker->extendContinuing($anime, fillGaps: true);

        $this->assertSame(['Зима 2024 *'], $this->links($anime));
    }

    public function test_setting_a_later_premiere_drops_the_old_one_and_keeps_other_links(): void
    {
        $anime = $this->anime(AnimeTypeEnum::TV, AnimeStatusEnum::FINISHED, '2024-01-10', '2024-09-20');
        $this->linker->syncPremiere($anime);
        $this->linker->extendContinuing($anime);

        $this->linker->setPremiere($anime, $this->season(2024, SeasonOfYearEnum::Spring));
        $this->assertSame(['Весна 2024 *', 'Літо 2024'], $this->links($anime));

        $this->linker->setPremiere($anime, $this->season(2023, SeasonOfYearEnum::Fall));
        $this->assertSame(['Осінь 2023 *', 'Весна 2024', 'Літо 2024'], $this->links($anime));
    }

    #[DataProvider('startDatesBeforeTheLinkedSeason')]
    public function test_start_shortly_before_the_earliest_linked_season_counts_as_its_premiere(string $airedFrom, array $expected): void
    {
        $anime = $this->anime(AnimeTypeEnum::OVA, AnimeStatusEnum::FINISHED, $airedFrom);
        $anime->seasons()->attach($this->season(2023, SeasonOfYearEnum::Fall));

        $this->linker->syncPremiere($anime);

        $this->assertSame($expected, $this->links($anime));
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-26 12:00:00');
        $this->linker = new AnimeSeasonLinker();
    }

    private function anime(AnimeTypeEnum $type, AnimeStatusEnum $status, ?string $from, ?string $to = null): Anime
    {
        return Anime::factory()->create(['type' => $type, 'status' => $status, 'aired_from' => $from, 'aired_to' => $to]);
    }

    /** @return array<int, string> Season names in order, the premiere marked with an asterisk. */
    private function links(Anime $anime): array
    {
        return $anime->seasons()->orderBy('year')->orderBy('season_of_year')->get()
            ->map(fn (Season $season): string => $season->name . ($season->getRelationValue('pivot')->is_premiere ? ' *' : ''))
            ->all();
    }

    /** @param array<string, mixed> $attributes */
    private function season(int $year, SeasonOfYearEnum $season, array $attributes = []): Season
    {
        return Season::query()->where(['year' => $year, 'season_of_year' => $season])->first()
            ?? Season::factory()->create(['year' => $year, 'season_of_year' => $season, ...$attributes]);
    }
}
