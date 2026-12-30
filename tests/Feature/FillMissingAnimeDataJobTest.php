<?php

namespace Tests\Feature;

use App\Domain\AnimeImport\AnimeImportService;
use App\Domain\AnimeImport\Contracts\AnimeDataProvider;
use App\Domain\AnimeImport\Dto\AnimeDto;
use App\Domain\AnimeImport\Dto\CharacterDto;
use App\Domain\AnimeImport\Dto\EpisodeDto;
use App\Domain\AnimeImport\Dto\MalEntryDto;
use App\Domain\AnimeImport\Enums\ImportStatusEnum;
use App\Domain\AnimeImport\Jobs\FillMissingAnimeDataJob;
use App\Domain\Catalog\Enums\AnimeTitleTypeEnum;
use App\Domain\Catalog\Enums\AnimeTypeEnum;
use App\Domain\Catalog\Enums\CatalogIssueEnum;
use App\Models\Anime;
use App\Models\ImportLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FillMissingAnimeDataJobTest extends TestCase
{
    use RefreshDatabase;

    public function test_import_only_fills_requested_fields_preserving_manual_data(): void
    {
        $anime = Anime::factory()->recentlySynced()->create(['title' => 'Manual', 'synopsis_uk' => 'Мій переклад']);
        $title = $anime->titles()->create(['language' => 'uk', 'title' => 'Назва', 'source' => AnimeTitleTypeEnum::Manual]);
        $this->mock(AnimeDataProvider::class)
            ->shouldReceive('getAnime')->with($anime->mal_id)->times(3)->andReturn(
                new AnimeDto(
                    $anime->mal_id,
                    'Original',
                    AnimeTypeEnum::TV,
                    synopsis: 'Synopsis',
                    imageUrl: 'https://example.test/poster.jpg',
                    genres: [new MalEntryDto(1, 'Adventure')]
                ),
            );

        $this->runJob($anime, CatalogIssueEnum::Synopsis);
        $this->assertSame('Synopsis', $anime->refresh()->synopsis);
        $this->assertNull($anime->source_image_url);
        $this->runJob($anime, CatalogIssueEnum::Poster);
        $this->runJob($anime, CatalogIssueEnum::Genres);

        $this->assertSame('https://example.test/poster.jpg', $anime->refresh()->poster_url);
        $this->assertSame('Adventure', $anime->genres()->sole()->name);
        $this->assertSame('Manual', $anime->title);
        $this->assertSame('Мій переклад', $anime->synopsis_uk);
        $this->assertModelExists($title);
    }

    public function test_imports_missing_episodes_and_characters_without_replacing_existing_episodes(): void
    {
        $anime = Anime::factory()->recentlySynced()->airing()->create(['type' => AnimeTypeEnum::TV]);
        $provider = $this->mock(AnimeDataProvider::class);
        $provider->shouldReceive('getAnimeEpisodes')->once()->with($anime->mal_id)
            ->andReturn([new EpisodeDto(malId: 1, number: 1, title: 'First')]);
        $provider->shouldReceive('getAnimeCharacters')->once()->with($anime->mal_id)
            ->andReturn([new CharacterDto(12, 'Hero')]);

        $this->runJob($anime, CatalogIssueEnum::Episodes);
        $episode = $anime->episodes()->sole();
        $episode->update(['title_uk' => 'Перший']);
        $this->runJob($anime, CatalogIssueEnum::Episodes);
        $this->runJob($anime, CatalogIssueEnum::Characters);

        $this->assertSame('Перший', $episode->refresh()->title_uk);
        $this->assertSame('Hero', $anime->characters()->sole()->name);
    }

    public function test_malformed_genres_do_not_complete_a_repair(): void
    {
        $anime = Anime::factory()->recentlySynced()->create(['type' => AnimeTypeEnum::TV]);
        $this->mock(AnimeDataProvider::class)->shouldReceive('getAnime')->once()->andReturn(
            new AnimeDto($anime->mal_id, 'Test', AnimeTypeEnum::TV, genres: [new MalEntryDto(0, ' ')]),
        );

        $this->runJob($anime, CatalogIssueEnum::Genres);

        $this->assertSame(ImportStatusEnum::Failed, ImportLog::query()->sole()->status);
        $this->assertFalse($anime->genres()->exists());
    }

    public function test_manual_synopsis_added_during_fetch_wins(): void
    {
        $anime = Anime::factory()->recentlySynced()->create(['synopsis' => null]);
        $this->mock(AnimeDataProvider::class)->shouldReceive('getAnime')->once()
            ->andReturnUsing(function () use ($anime): AnimeDto {
                $anime->update(['synopsis' => 'Ручний опис']);

                return new AnimeDto($anime->mal_id, 'Original', AnimeTypeEnum::TV, synopsis: 'From MAL');
            });

        $this->runJob($anime, CatalogIssueEnum::Synopsis);

        $this->assertSame('Ручний опис', $anime->refresh()->synopsis);
        $this->assertSame(ImportStatusEnum::Completed, ImportLog::query()->sole()->status);
    }

    public function test_missing_source_data_reports_a_failure(): void
    {
        $anime = Anime::factory()->recentlySynced()->create();
        $this->mock(AnimeDataProvider::class)->shouldReceive('getAnime')->once()->andReturnNull();

        $this->runJob($anime, CatalogIssueEnum::Poster);

        $this->assertSame(ImportStatusEnum::Failed, ImportLog::query()->sole()->status);
        $this->assertNull($anime->refresh()->source_image_url);
    }

    private function runJob(Anime $anime, CatalogIssueEnum $issue): void
    {
        (new FillMissingAnimeDataJob($anime->id, $issue))->handle($this->app->make(AnimeImportService::class));
    }
}
