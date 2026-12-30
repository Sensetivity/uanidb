<?php

namespace Tests\Feature;

use App\Domain\AnimeImport\AnimeImportService;
use App\Domain\AnimeImport\Contracts\AnimeDataProvider;
use App\Domain\AnimeImport\Dto\AnimeDto;
use App\Domain\AnimeImport\Dto\AnimeTitleDto;
use App\Domain\AnimeImport\Dto\CharacterDto;
use App\Domain\AnimeImport\Dto\EpisodeDto;
use App\Domain\AnimeImport\Dto\MalEntryDto;
use App\Domain\AnimeImport\Dto\PersonDto;
use App\Domain\AnimeImport\Dto\PromotionVideoDto;
use App\Domain\AnimeImport\Dto\VoiceActorDto;
use App\Domain\AnimeImport\Enums\ImportSourceEnum;
use App\Domain\AnimeImport\Enums\ImportStatusEnum;
use App\Domain\AnimeImport\Exceptions\AnimeDataProviderException;
use App\Domain\AnimeImport\Exceptions\AnimeImportServiceException;
use App\Domain\Catalog\Enums\AnimeRelationEnum;
use App\Domain\Catalog\Enums\AnimeStatusEnum;
use App\Domain\Catalog\Enums\AnimeTitleLanguageEnum;
use App\Domain\Catalog\Enums\AnimeTitleTypeEnum;
use App\Domain\Catalog\Enums\AnimeTypeEnum;
use App\Domain\Catalog\Enums\CharacterRoleEnum;
use App\Integrations\Jikan\JikanAnimeMapper;
use App\Models\Anime;
use App\Models\Character;
use App\Models\Episode;
use App\Models\ImportLog;
use App\Models\Person;
use App\Models\Studio;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class AnimeImportTest extends TestCase
{
    use RefreshDatabase;

    private AnimeImportService $importService;
    private AnimeDataProvider $mockProvider;

    public function test_base_and_full_refresh_restore_same_anime_id(): void
    {
        $anime = Anime::factory()->create(['type' => AnimeTypeEnum::TV]);
        $dto = new AnimeDto($anime->mal_id, 'Updated', AnimeTypeEnum::TV, status: AnimeStatusEnum::AIRING);
        $this->mockProvider->shouldReceive('getAnime')->twice()->andReturn($dto);
        $anime->delete();
        $restored = $this->importService->importBaseAnimeByMalId($anime->mal_id);
        $this->assertSame($anime->id, $restored->id);
        $this->assertFalse($restored->trashed());
        $restored->delete();

        foreach (['getAnimeEpisodes', 'getAnimeCharacters', 'getAnimeStaff', 'getAnimeVideos'] as $method) {
            $this->mockProvider->shouldReceive($method)->once()->andReturn([]);
        }

        $result = $this->importService->importAnimeByMalId($anime->mal_id);
        $this->assertSame($anime->id, $result->id);
        $this->assertFalse($result->trashed());
        $this->assertSame(ImportStatusEnum::Completed, ImportLog::query()->sole()->status);
    }

    public function test_base_import_populates_a_related_placeholder_without_force(): void
    {
        $parent = Anime::factory()->create(['mal_id' => 6]);
        $placeholder = Anime::factory()->create([
            'mal_id' => 4106,
            'type' => AnimeTypeEnum::UNKNOWN,
            'synopsis' => null,
            'source_image_url' => null,
            'episode_count' => null,
        ]);
        $parent->relatedAnime()->attach($placeholder->id, ['relation_type' => AnimeRelationEnum::SIDE_STORY->value]);
        $this->mockProvider->shouldReceive('getAnime')->once()->with(4106)
            ->andReturn(new AnimeDto(4106, 'Trigun: Badlands Rumble', AnimeTypeEnum::MOVIE, synopsis: 'Synopsis', status: AnimeStatusEnum::FINISHED));

        $anime = $this->importService->importBaseAnimeByMalId(4106);

        $this->assertSame($placeholder->id, $anime->id);
        $this->assertSame('Synopsis', $anime->synopsis);
        $this->assertTrue($parent->relatedAnime()->sole()->is($anime));
    }

    public function test_batch_keeps_later_titles_after_a_provider_error(): void
    {
        $anime = Anime::factory()->recentlySynced()->create(['mal_id' => 22, 'type' => AnimeTypeEnum::TV]);
        $this->mockProvider->shouldReceive('getAnime')->once()->with(21)->andThrow(new AnimeDataProviderException('Unavailable'));

        $results = $this->importService->importAnimeByMalIds([21, 22]);

        $this->assertSame([$anime->id], array_column($results, 'id'));
        $this->assertSame(ImportStatusEnum::Failed, ImportLog::query()->where('mal_id', 21)->sole()->status);
        $this->assertSame(ImportStatusEnum::Completed, ImportLog::query()->where('mal_id', 22)->sole()->status);
    }

    public function test_console_import_tracks_start_and_completion_in_one_log(): void
    {
        $this->app->make(\Illuminate\Contracts\Console\Kernel::class)->rerouteSymfonyCommandEvents();
        $this->mockProvider->shouldReceive('getAnime')->once()->with(42)->andReturnUsing(function (): AnimeDto {
            $this->assertSame(ImportStatusEnum::Running, ImportLog::query()->sole()->status);

            return new AnimeDto(42, 'Test', AnimeTypeEnum::TV, status: AnimeStatusEnum::FINISHED);
        });
        foreach (['getAnimeEpisodes', 'getAnimeCharacters', 'getAnimeStaff', 'getAnimeVideos'] as $method) {
            $this->mockProvider->shouldReceive($method)->once()->andReturn([]);
        }

        $this->artisan('import:anime', ['malId' => 42])->assertSuccessful();

        $log = ImportLog::query()->sole();
        $this->assertSame(ImportStatusEnum::Completed, $log->status);
        $this->assertSame(ImportSourceEnum::Console, $log->source());
        $this->assertSame('import:anime', $log->metadata['command']);
        $this->assertSame(42, $log->anime->mal_id);
        $this->assertNotNull($log->completed_at);
    }

    public function test_empty_genres_keep_previous_links(): void
    {
        $first = new AnimeDto(42, 'First', AnimeTypeEnum::TV, status: AnimeStatusEnum::AIRING, genres: [new MalEntryDto(1, 'Action')]);
        $second = new AnimeDto(42, 'Updated', AnimeTypeEnum::TV, status: AnimeStatusEnum::AIRING);
        $this->mockProvider->shouldReceive('getAnime')->twice()->andReturn($first, $second);

        $anime = $this->importService->importBaseAnimeByMalId(42);
        $genre = $anime->genres()->sole();
        $this->importService->importBaseAnimeByMalId(42, true);

        $this->assertSame('Updated', $anime->refresh()->title);
        $this->assertTrue($anime->genres()->sole()->is($genre));
    }

    public function test_empty_mal_answer_keeps_characters_and_staff(): void
    {
        $anime = Anime::factory()->create(['type' => AnimeTypeEnum::MOVIE]);
        $anime->characters()->attach(Character::factory()->create(), ['role' => CharacterRoleEnum::Main->value]);
        $anime->people()->attach(Person::factory()->create(), ['role' => 'Director']);
        $provider = \Mockery::mock(AnimeDataProvider::class);
        $provider->shouldReceive('getAnime')->andReturn(new AnimeDto($anime->mal_id, 'New title', AnimeTypeEnum::MOVIE, status: AnimeStatusEnum::FINISHED));
        $provider->shouldReceive('getAnimeCharacters', 'getAnimeStaff', 'getAnimeVideos')->andReturn([]);
        $this->app->instance(AnimeDataProvider::class, $provider);
        $this->app->forgetInstance(AnimeImportService::class);
        $service = $this->app->make(AnimeImportService::class);

        $service->importCharactersAndStaff($anime);
        $service->importAnimeByMalId($anime->mal_id, forceUpdate: true);

        $this->assertSame('New title', $anime->refresh()->title);
        $this->assertSame(1, $anime->characters()->count());
        $this->assertSame(1, $anime->people()->count());
    }

    public function test_failed_detail_request_preserves_existing_anime_on_force_update(): void
    {
        $before = now()->subWeek()->startOfSecond();
        $anime = Anime::factory()->create([
            'mal_id' => 1, 'title' => 'Original', 'type' => AnimeTypeEnum::TV,
            'last_synced_at' => $before, 'failed_sync_count' => 2,
        ]);
        $this->mockProvider->shouldReceive('getAnimeEpisodes')->once()->andReturn([new EpisodeDto(1, 1, 'Pilot')]);
        $this->importService->importEpisodes($anime);
        $episode = Episode::factory()->for($anime)->create(['number' => 101, 'title_uk' => 'Перший']);
        $this->mockProvider->shouldReceive('getAnime')->once()->andReturn(new AnimeDto(1, 'Updated', AnimeTypeEnum::TV));
        $this->mockProvider->shouldReceive('getAnimeEpisodes')->once()->andThrow(new AnimeDataProviderException('Timeout'));

        try {
            $this->importService->importAnimeByMalId(1, true);
            $this->fail('Expected import failure');
        } catch (AnimeImportServiceException $error) {
            $this->assertStringContainsString('Timeout', $error->getMessage());
        }

        $this->assertSame('Original', $anime->refresh()->title);
        $this->assertSame(ImportStatusEnum::Failed, ImportLog::query()->sole()->status);
        $this->assertSame('Pilot', $anime->episodes()->where('number', 1)->sole()->title);
        $this->assertSame('Перший', $episode->refresh()->title_uk);
        $this->assertTrue($anime->last_synced_at->equalTo($before));
        $this->assertSame(2, $anime->failed_sync_count);
    }

    public function test_import_base_anime_does_not_fetch_details(): void
    {
        $animeDto = new AnimeDto(
            malId: 50,
            title: 'Base Only Anime',
            type: AnimeTypeEnum::TV,
            status: AnimeStatusEnum::AIRING,
        );

        $this->mockProvider->shouldReceive('getAnime')
            ->once()
            ->with(50)
            ->andReturn($animeDto);

        $this->mockProvider->shouldNotReceive('getAnimeEpisodes');
        $this->mockProvider->shouldNotReceive('getAnimeCharacters');
        $this->mockProvider->shouldNotReceive('getAnimeStaff');
        $this->mockProvider->shouldNotReceive('getAnimeVideos');

        $anime = $this->importService->importBaseAnimeByMalId(50);

        $this->assertNotNull($anime);
        $this->assertEquals('Base Only Anime', $anime->title);
        $this->assertEquals(50, $anime->mal_id);
    }

    public function test_import_characters_and_staff_for_existing_anime(): void
    {
        $anime = Anime::factory()->create(['mal_id' => 10]);

        $this->mockProvider->shouldReceive('getAnimeCharacters')
            ->once()
            ->with(10)
            ->andReturn([
                new CharacterDto(
                    malId: 1,
                    name: 'Test Character',
                    role: CharacterRoleEnum::Main,
                    voiceActors: [
                        new VoiceActorDto(malId: 11, name: 'VA Name'),
                    ],
                ),
            ]);

        $this->mockProvider->shouldReceive('getAnimeStaff')
            ->once()
            ->with(10)
            ->andReturn([
                new PersonDto(malId: 100, name: 'Director', positions: ['Director']),
            ]);

        $this->importService->importCharactersAndStaff($anime);

        $this->assertEquals(1, $anime->characters()->count());
        $this->assertEquals(1, $anime->people()->count());
    }

    public function test_import_creates_anime_with_all_relations(): void
    {
        $animeDto = new AnimeDto(
            malId: 1,
            title: 'Cowboy Bebop',
            type: AnimeTypeEnum::TV,
            status: AnimeStatusEnum::FINISHED,
            titles: [
                new AnimeTitleDto(AnimeTitleLanguageEnum::English, 'Cowboy Bebop'),
                new AnimeTitleDto(AnimeTitleLanguageEnum::Japanese, 'カウボーイビバップ'),
            ],
            genres: [new MalEntryDto(1, 'Action')],
            studios: [new MalEntryDto(14, 'Sunrise')],
        );

        $this->mockProvider->shouldReceive('getAnime')
            ->once()
            ->with(1)
            ->andReturn($animeDto);

        $this->mockProvider->shouldReceive('getAnimeEpisodes')
            ->once()
            ->andReturn([
                new EpisodeDto(malId: 1, number: 1, title: 'Asteroid Blues'),
            ]);

        $this->mockProvider->shouldReceive('getAnimeCharacters')
            ->once()
            ->andReturn([
                new CharacterDto(
                    malId: 1,
                    name: 'Spike Spiegel',
                    role: CharacterRoleEnum::Main,
                    voiceActors: [
                        new VoiceActorDto(malId: 11, name: 'Yamadera Kouichi'),
                    ],
                ),
            ]);

        $this->mockProvider->shouldReceive('getAnimeStaff')
            ->once()
            ->andReturn([
                new PersonDto(malId: 100, name: 'Watanabe Shinichiro', positions: ['Director']),
            ]);

        $this->mockProvider->shouldReceive('getAnimeVideos')
            ->once()
            ->andReturn([
                new PromotionVideoDto(title: 'PV 1', videoUrl: 'https://example.com/pv1'),
            ]);

        $anime = $this->importService->importAnimeByMalId(1);

        $this->assertNotNull($anime);
        $this->assertEquals('Cowboy Bebop', $anime->title);
        $this->assertEquals(1, $anime->mal_id);

        $this->assertEquals(2, $anime->titles()->count());
        $this->assertEquals(1, $anime->genres()->count());
        $this->assertEquals(1, $anime->studios()->count());
        $this->assertEquals(1, $anime->episodes()->count());
        $this->assertEquals(1, $anime->characters()->count());
        $this->assertEquals(1, $anime->people()->count());
        $this->assertEquals(1, $anime->promotionVideos()->count());

        $this->assertDatabaseHas('character_voice', [
            'anime_id' => $anime->id,
            'language' => 'Japanese',
        ]);
    }

    public function test_import_episodes_clears_existing_before_sync(): void
    {
        $anime = Anime::factory()->create(['mal_id' => 10, 'type' => AnimeTypeEnum::TV]);

        $this->mockProvider->shouldReceive('getAnimeEpisodes')
            ->twice()
            ->with(10)
            ->andReturn([
                new EpisodeDto(malId: 1, number: 1, title: 'Episode 1'),
                new EpisodeDto(malId: 2, number: 2, title: 'Episode 2'),
            ]);

        $this->importService->importEpisodes($anime);
        $this->assertEquals(2, $anime->episodes()->count());

        $this->importService->importEpisodes($anime);
        $this->assertEquals(2, $anime->episodes()->count());
    }

    public function test_import_episodes_for_existing_anime(): void
    {
        $anime = Anime::factory()->create(['mal_id' => 10, 'type' => AnimeTypeEnum::TV]);

        $this->mockProvider->shouldReceive('getAnimeEpisodes')
            ->once()
            ->with(10)
            ->andReturn([
                new EpisodeDto(malId: 1, number: 1, title: 'Episode 1'),
                new EpisodeDto(malId: 2, number: 2, title: 'Episode 2'),
            ]);

        $this->importService->importEpisodes($anime);

        $this->assertEquals(2, $anime->episodes()->count());
    }

    public function test_import_fills_an_anime_that_has_only_basic_data(): void
    {
        $anime = Anime::factory()->neverSynced()->create([
            'mal_id' => 4106,
            'type' => AnimeTypeEnum::MOVIE,
            'source_image_url' => 'https://cdn.myanimelist.net/images/anime/1/1.jpg',
            'episode_count' => 1,
        ]);
        $this->mockProvider->shouldReceive('getAnime')->once()->with(4106)
            ->andReturn(new AnimeDto(4106, 'Trigun: Badlands Rumble', AnimeTypeEnum::MOVIE, synopsis: 'Synopsis', status: AnimeStatusEnum::FINISHED));

        $this->importService->importBaseAnimeByMalId(4106);

        $this->assertSame('Synopsis', $anime->refresh()->synopsis);
        $this->assertNotNull($anime->last_synced_at);
    }

    public function test_import_promotion_videos_for_existing_anime(): void
    {
        $anime = Anime::factory()->create(['mal_id' => 10]);

        $this->mockProvider->shouldReceive('getAnimeVideos')
            ->once()
            ->with(10)
            ->andReturn([
                new PromotionVideoDto(title: 'PV 1', videoUrl: 'https://example.com/pv1'),
                new PromotionVideoDto(title: 'PV 2', videoUrl: 'https://example.com/pv2'),
            ]);

        $this->importService->importPromotionVideos($anime);

        $this->assertEquals(2, $anime->promotionVideos()->count());
    }

    public function test_import_returns_null_when_not_found_on_api(): void
    {
        $this->mockProvider->shouldReceive('getAnime')
            ->once()
            ->with(999999)
            ->andReturnNull();

        $result = $this->importService->importAnimeByMalId(999999);

        $this->assertNull($result);
    }

    public function test_import_skips_existing_without_force(): void
    {
        $before = now()->subWeek()->startOfSecond();
        $existingAnime = Anime::factory()->create(['mal_id' => 1, 'last_synced_at' => $before, 'failed_sync_count' => 2]);

        $this->mockProvider->shouldNotReceive('getAnime');

        $anime = $this->importService->importAnimeByMalId(1, false);

        $this->assertEquals($existingAnime->id, $anime->id);
        $this->assertTrue($anime->refresh()->last_synced_at->equalTo($before));
        $this->assertSame(2, $anime->failed_sync_count);
    }

    public function test_import_stores_titles_with_jikan_source(): void
    {
        $animeDto = new AnimeDto(
            malId: 2,
            title: 'Test Anime',
            type: AnimeTypeEnum::TV,
            status: AnimeStatusEnum::FINISHED,
            titles: [
                new AnimeTitleDto(AnimeTitleLanguageEnum::Japanese, 'テストアニメ'),
                new AnimeTitleDto(AnimeTitleLanguageEnum::English, 'Test Anime EN'),
            ],
        );

        $this->mockProvider->shouldReceive('getAnime')->once()->with(2)->andReturn($animeDto);
        $this->mockProvider->shouldReceive('getAnimeEpisodes')->once()->andReturn([]);
        $this->mockProvider->shouldReceive('getAnimeCharacters')->once()->andReturn([]);
        $this->mockProvider->shouldReceive('getAnimeStaff')->once()->andReturn([]);
        $this->mockProvider->shouldReceive('getAnimeVideos')->once()->andReturn([]);

        $anime = $this->importService->importAnimeByMalId(2);

        $this->assertNotNull($anime);

        $this->assertDatabaseHas('anime_titles', [
            'anime_id' => $anime->id,
            'title'    => 'テストアニメ',
            'language' => 'ja',
            'source'   => AnimeTitleTypeEnum::Jikan->value,
        ]);

        $this->assertDatabaseHas('anime_titles', [
            'anime_id' => $anime->id,
            'title'    => 'Test Anime EN',
            'language' => 'en',
            'source'   => AnimeTitleTypeEnum::Jikan->value,
        ]);
    }

    public function test_import_updates_existing_with_force(): void
    {
        $existingAnime = Anime::factory()->create([
            'mal_id' => 1,
            'title' => 'Old Title',
            'failed_sync_count' => 2,
            'last_synced_at' => null,
        ]);

        $animeDto = new AnimeDto(
            malId: 1,
            title: 'New Title',
            type: AnimeTypeEnum::TV,
            status: AnimeStatusEnum::FINISHED,
        );

        $this->mockProvider->shouldReceive('getAnime')
            ->once()
            ->with(1)
            ->andReturn($animeDto);

        $this->mockProvider->shouldReceive('getAnimeEpisodes')->once()->andReturn([]);
        $this->mockProvider->shouldReceive('getAnimeCharacters')->once()->andReturn([]);
        $this->mockProvider->shouldReceive('getAnimeStaff')->once()->andReturn([]);
        $this->mockProvider->shouldReceive('getAnimeVideos')->once()->andReturn([]);

        $anime = $this->importService->importAnimeByMalId(1, true);

        $this->assertEquals($existingAnime->id, $anime->id);
        $this->assertEquals('New Title', $anime->fresh()->title);
        $this->assertNotNull($anime->refresh()->last_synced_at);
        $this->assertSame(0, $anime->failed_sync_count);
    }

    public function test_importing_a_deleted_anime_restores_and_updates_it(): void
    {
        $anime = Anime::factory()->create(['type' => AnimeTypeEnum::TV]);
        $anime->delete();
        $provider = \Mockery::mock(AnimeDataProvider::class);
        $provider->shouldReceive('getAnime')->once()->andReturn(new AnimeDto($anime->mal_id, 'New title', AnimeTypeEnum::TV, status: AnimeStatusEnum::FINISHED));
        $this->app->instance(AnimeDataProvider::class, $provider);
        $this->app->forgetInstance(AnimeImportService::class);

        $imported = $this->app->make(AnimeImportService::class)->importBaseAnimeByMalId($anime->mal_id);

        $this->assertTrue($anime->is($imported));
        $this->assertSame('New title', Anime::query()->sole()->title);
    }

    public function test_known_missing_anime_counts_one_failure_per_refresh(): void
    {
        $before = now()->subWeek()->startOfSecond();
        $anime = Anime::factory()->create(['last_synced_at' => $before, 'failed_sync_count' => 0]);
        $this->mockProvider->shouldReceive('getAnime')->twice()->with($anime->mal_id)->andReturnNull();

        $this->assertNull($this->importService->importAnimeByMalId($anime->mal_id, true));
        $this->assertSame(1, $anime->refresh()->failed_sync_count);
        $this->assertSame(ImportStatusEnum::Failed, ImportLog::query()->sole()->status);
        $this->assertNull($this->importService->importBaseAnimeByMalId($anime->mal_id, true));
        $this->assertSame(2, $anime->refresh()->failed_sync_count);
        $this->assertTrue($anime->last_synced_at->equalTo($before));
    }

    public function test_mal_tv_special_maps_to_special(): void
    {
        $anime = (new JikanAnimeMapper())->map(['mal_id' => 42, 'title' => 'Recap', 'type' => 'TV Special']);

        $this->assertSame(AnimeTypeEnum::SPECIAL, $anime->type);
    }

    public function test_movie_refresh_does_not_fetch_or_clear_episode_data(): void
    {
        $movie = Anime::factory()->create(['mal_id' => 65096, 'type' => AnimeTypeEnum::MOVIE]);
        $existing = Episode::factory()->for($movie)->create();
        $this->mockProvider->shouldReceive('getAnime')->once()->with(65096)
            ->andReturn(new AnimeDto(65096, 'Ninifuni no Niwa', AnimeTypeEnum::MOVIE, episodeCount: 1, status: AnimeStatusEnum::FINISHED));
        $this->mockProvider->shouldNotReceive('getAnimeEpisodes');
        foreach (['getAnimeCharacters', 'getAnimeStaff', 'getAnimeVideos'] as $method) {
            $this->mockProvider->shouldReceive($method)->once()->andReturn([]);
        }

        $this->importService->importEpisodes($movie);
        $this->importService->importAnimeByMalId(65096, true);

        $this->assertSame(1, $movie->refresh()->episode_count);
        $this->assertModelExists($existing);
    }

    public function test_processor_error_rolls_back_base_and_relations(): void
    {
        $before = now()->subWeek()->startOfSecond();
        $anime = Anime::factory()->create(['title' => 'Original', 'last_synced_at' => $before, 'failed_sync_count' => 0]);
        $original = $anime->genres()->create(['name' => 'Original', 'mal_title' => 'Original']);
        $this->mockProvider->shouldReceive('getAnime')->once()->andReturn(new AnimeDto(
            $anime->mal_id,
            'Updated',
            AnimeTypeEnum::TV,
            status: AnimeStatusEnum::AIRING,
            genres: [new MalEntryDto(1, 'New genre')],
            studios: [new MalEntryDto(2, 'Broken studio')],
        ));
        Studio::creating(static function (): void {
            throw new \RuntimeException('Studio write failed');
        });

        try {
            $this->importService->importBaseAnimeByMalId($anime->mal_id, true);
            $this->fail('Expected the processor error to propagate.');
        } catch (AnimeImportServiceException $error) {
            $this->assertStringContainsString('Studio write failed', $error->getMessage());
        }

        $this->assertSame('Original', $anime->refresh()->title);
        $this->assertTrue($anime->genres()->sole()->is($original));
        $this->assertTrue($anime->last_synced_at->equalTo($before));
        $this->assertSame(1, $anime->failed_sync_count);
    }

    public function test_studio_refresh_preserves_missing_producer_list(): void
    {
        $first = new AnimeDto(
            42,
            'First',
            AnimeTypeEnum::TV,
            status: AnimeStatusEnum::AIRING,
            studios: [new MalEntryDto(1, 'Old')],
            producers: [new MalEntryDto(2, 'Producer')],
        );
        $second = new AnimeDto(
            42,
            'Updated',
            AnimeTypeEnum::TV,
            status: AnimeStatusEnum::AIRING,
            studios: [new MalEntryDto(3, 'New')],
        );
        $this->mockProvider->shouldReceive('getAnime')->twice()->andReturn($first, $second);

        $anime = $this->importService->importBaseAnimeByMalId(42);
        $producer = $anime->producers()->sole();
        $this->importService->importBaseAnimeByMalId(42, true);

        $this->assertSame('New', $anime->studios()->sole()->name);
        $this->assertTrue($anime->producers()->get()->contains($producer));
    }

    public function test_top_import_preserves_ranking_and_stops_on_empty_page(): void
    {
        $items = [new AnimeDto(33, 'First', AnimeTypeEnum::TV), new AnimeDto(22, 'Second', AnimeTypeEnum::TV)];
        foreach ($items as $item) {
            Anime::factory()->recentlySynced()->create(['mal_id' => $item->malId, 'type' => AnimeTypeEnum::TV]);
        }
        $this->mockProvider->shouldReceive('getTopAnime')->once()->with('airing', 1)->andReturn($items);
        $this->mockProvider->shouldReceive('getTopAnime')->once()->with('airing', 2)->andReturn([]);
        $this->mockProvider->shouldNotReceive('getAnime');

        $results = $this->importService->importTopAnime('airing', 3);

        $this->assertSame([33, 22], array_column($results, 'mal_id'));
        $this->assertDatabaseCount(ImportLog::class, 2);
    }

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.anime_import.rate_limit_delay' => 0]);

        $this->mockProvider = Mockery::mock(AnimeDataProvider::class);
        $this->app->instance(AnimeDataProvider::class, $this->mockProvider);

        $this->importService = $this->app->make(AnimeImportService::class);
    }
}
