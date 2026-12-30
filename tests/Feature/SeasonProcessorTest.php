<?php

namespace Tests\Feature;

use App\Domain\AnimeImport\Dto\AnimeDto;
use App\Domain\AnimeImport\Dto\AnimeFullDto;
use App\Domain\AnimeImport\Processors\SeasonProcessor;
use App\Domain\Catalog\Enums\AnimeStatusEnum;
use App\Domain\Catalog\Enums\AnimeTypeEnum;
use App\Domain\Catalog\Enums\SeasonOfYearEnum;
use App\Integrations\Jikan\JikanAnimeMapper;
use App\Models\Anime;
use App\Models\Season;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SeasonProcessorTest extends TestCase
{
    use RefreshDatabase;

    private SeasonProcessor $processor;

    public function test_anime_dto_carries_season_and_year(): void
    {
        $dto = (new JikanAnimeMapper())->map([
            'mal_id' => 1,
            'title'  => 'Test',
            'type'   => 'TV',
            'season' => 'fall',
            'year'   => 2024,
        ]);

        $this->assertSame('fall', $dto->season);
        $this->assertSame(2024, $dto->year);
    }

    public function test_mal_corrects_the_season_of_an_anime_it_has_not_filled_yet(): void
    {
        $anime = Anime::factory()->neverSynced()->create(['type' => AnimeTypeEnum::TV, 'status' => AnimeStatusEnum::FINISHED]);
        $anime->seasons()->attach(Season::factory()->create(['year' => 2019, 'season_of_year' => SeasonOfYearEnum::Fall]), ['is_premiere' => true]);

        $this->processor->sync($anime, $this->makeFullDto($anime, season: 'winter', year: 2020));

        $this->assertSame(['Зима 2020'], $anime->seasons()->get()->pluck('name')->all());
        $this->assertSame(1, $anime->premiereSeasons()->count());
    }

    public function test_missing_season_keeps_existing_link(): void
    {
        $anime  = Anime::factory()->create();
        $season = Season::query()->create([
            'year'           => 2022,
            'season_of_year' => SeasonOfYearEnum::Fall,
            'is_current'     => false,
        ]);
        $anime->seasons()->attach($season->id);

        $this->processor->sync($anime, $this->makeFullDto($anime, season: null, year: null));

        $this->assertTrue($anime->seasons()->sole()->is($season));
    }

    public function test_sync_attaches_existing_season(): void
    {
        $anime  = Anime::factory()->create(['type' => AnimeTypeEnum::MOVIE]);
        $season = Season::query()->create([
            'year'           => 2024,
            'season_of_year' => SeasonOfYearEnum::Winter,
            'is_current'     => false,
        ]);

        $this->processor->sync($anime, $this->makeFullDto($anime, season: 'winter', year: 2024));

        $this->assertCount(1, $anime->seasons);
        $this->assertEquals($season->id, $anime->seasons->first()->id);
    }

    public function test_sync_creates_season_when_missing(): void
    {
        $anime = Anime::factory()->create(['type' => AnimeTypeEnum::MOVIE]);

        $this->processor->sync($anime, $this->makeFullDto($anime, season: 'spring', year: 2023));

        $this->assertDatabaseHas('seasons', [
            'year'           => 2023,
            'season_of_year' => SeasonOfYearEnum::Spring->value,
        ]);
        $this->assertCount(1, $anime->fresh()->seasons);
        $this->assertSame('Весна 2023', $anime->fresh()->seasons->first()->name);
    }

    public function test_sync_keeps_a_manual_premiere_of_an_aired_anime(): void
    {
        $anime = Anime::factory()->recentlySynced()->create(['type' => AnimeTypeEnum::TV, 'status' => AnimeStatusEnum::AIRING]);
        $manual = Season::factory()->create(['year' => 2024, 'season_of_year' => SeasonOfYearEnum::Spring]);
        $anime->seasons()->attach($manual, ['is_premiere' => true]);
        $anime->update(['status' => AnimeStatusEnum::FINISHED]);

        $this->processor->sync($anime, $this->makeFullDto($anime, season: 'winter', year: 2024));

        $this->assertSame([$manual->id], $anime->premiereSeasons()->pluck('seasons.id')->all());
        $this->assertSame(1, $anime->seasons()->count());
    }

    public function test_sync_links_the_premiere_and_the_seasons_it_continued_in(): void
    {
        $anime = Anime::factory()->create([
            'type' => AnimeTypeEnum::TV, 'status' => AnimeStatusEnum::FINISHED,
            'aired_from' => '2023-09-29', 'aired_to' => '2024-03-22',
        ]);

        $this->processor->sync($anime, $this->makeFullDto($anime, season: 'fall', year: 2023));

        $this->assertSame(['Осінь 2023'], $anime->premiereSeasons()->get()->pluck('name')->all());
        $this->assertEqualsCanonicalizing(['Осінь 2023', 'Зима 2024'], $anime->seasons()->get()->pluck('name')->all());
    }

    public function test_sync_moves_a_postponed_premiere_even_when_airing_has_just_started(): void
    {
        $anime = Anime::factory()->create(['type' => AnimeTypeEnum::TV, 'status' => AnimeStatusEnum::NOT_YET_AIRED]);
        $this->processor->sync($anime, $this->makeFullDto($anime, season: 'winter', year: 2024));

        $anime->update(['status' => AnimeStatusEnum::FINISHED]);
        $this->processor->sync($anime, $this->makeFullDto($anime, season: 'spring', year: 2024));

        $this->assertSame(['Весна 2024'], $anime->seasons()->get()->pluck('name')->all());
        $this->assertSame(1, $anime->premiereSeasons()->count());
    }

    public function test_sync_skips_unknown_season_string(): void
    {
        $anime = Anime::factory()->create();

        $this->processor->sync($anime, $this->makeFullDto($anime, season: 'monsoon', year: 2024));

        $this->assertCount(0, $anime->seasons);
    }

    public function test_sync_skips_when_no_season_data(): void
    {
        $anime = Anime::factory()->create();

        $this->processor->sync($anime, $this->makeFullDto($anime, season: null, year: null));

        $this->assertCount(0, $anime->seasons);
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->processor = new SeasonProcessor();
    }

    private function makeFullDto(Anime $anime, ?string $season, ?int $year): AnimeFullDto
    {
        return new AnimeFullDto(
            anime: new AnimeDto(
                malId: $anime->mal_id,
                title: $anime->title,
                type: AnimeTypeEnum::TV,
                season: $season,
                year: $year,
            ),
        );
    }
}
