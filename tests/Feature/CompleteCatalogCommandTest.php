<?php

namespace Tests\Feature;

use App\Domain\AnimeDescriptions\Jobs\CollectSourcesJob;
use App\Domain\AnimeImport\AnimeImportService;
use App\Domain\AnimeImport\Contracts\AnimeDataProvider;
use App\Domain\AnimeImport\Dto\AnimeDto;
use App\Domain\AnimeImport\Dto\CharacterDto;
use App\Domain\AnimeImport\Dto\EpisodeDto;
use App\Domain\AnimeImport\Exceptions\AnimeDataProviderException;
use App\Domain\AnimeImport\Queries\CompletionQueue;
use App\Domain\Catalog\Enums\AnimeExternalSiteEnum;
use App\Domain\Catalog\Enums\AnimeRatingEnum;
use App\Domain\Catalog\Enums\AnimeStatusEnum;
use App\Domain\Catalog\Enums\AnimeTypeEnum;
use App\Domain\Catalog\Enums\ExternalIdSourceEnum;
use App\Models\Anime;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Mockery\MockInterface;
use Symfony\Component\Console\Command\Command;
use Tests\TestCase;

class CompleteCatalogCommandTest extends TestCase
{
    use RefreshDatabase;

    private AnimeDataProvider&MockInterface $provider;

    public function test_adult_anime_gets_only_its_rating_and_is_listed(): void
    {
        $anime = Anime::factory()->neverSynced()->create(['mal_id' => 1, 'title' => 'Not for everyone', 'synopsis' => null]);
        $this->provider->shouldReceive('getAnime')->once()->with(1)->andReturn($this->dto(1, AnimeRatingEnum::Rx));
        $this->provider->shouldNotReceive('getAnimeEpisodes');
        $this->provider->shouldNotReceive('getAnimeCharacters');

        $this->artisan('import:complete')
            ->expectsOutputToContain('adult: 1')
            ->expectsOutputToContain('1  Not for everyone')
            ->assertSuccessful();
        $this->artisan('import:complete')->expectsOutputToContain('Nothing to complete')->expectsOutputToContain('1  Not for everyone')->assertSuccessful();

        $anime->refresh();
        $this->assertSame([AnimeRatingEnum::Rx, null, null, false, 0], [
            $anime->rating, $anime->synopsis, $anime->last_synced_at, $anime->sources_deferred, $anime->failed_sync_count,
        ]);
        Queue::assertNothingPushed();
    }

    public function test_anime_gets_all_data_but_its_sources_wait(): void
    {
        $anime = Anime::factory()->neverSynced()->withExternalId(AnimeExternalSiteEnum::Kitsu, '1376', ExternalIdSourceEnum::File)->create(['mal_id' => 1]);
        $this->provider->shouldReceive('getAnime')->once()->with(1)->andReturn($this->dto(1));
        $this->provider->shouldReceive('getAnimeEpisodes')->once()->andReturn([new EpisodeDto(malId: 1, number: 1, title: 'First')]);
        $this->provider->shouldReceive('getAnimeCharacters')->once()->andReturn([new CharacterDto(12, 'Hero')]);

        $this->artisan('import:complete')->expectsOutputToContain('completed: 1')->expectsOutputToContain('Left: 0')->assertSuccessful();

        $anime->refresh();
        $this->assertSame(['Synopsis', true], [$anime->synopsis, $anime->sources_deferred]);
        $this->assertNotNull($anime->last_synced_at);
        $this->assertSame([1, 1, 1], [$anime->episodes()->count(), $anime->characters()->count(), $anime->externalIds()->count()]);
        $this->assertFalse(Anime::query()->awaitingSources()->exists());
        Queue::assertNothingPushed();
    }

    public function test_anime_that_failed_too_often_are_counted(): void
    {
        Anime::factory()->neverSynced()->create(['failed_sync_count' => 3]);

        $this->artisan('import:complete')->expectsOutputToContain('Left out after 3 failures: 1')->assertSuccessful();
    }

    public function test_deferred_mark_is_removed_when_mal_does_not_answer(): void
    {
        $anime = Anime::factory()->neverSynced()->create(['mal_id' => 1]);
        $this->provider->shouldReceive('getAnime')->once()->andReturn($this->dto(1));
        $this->provider->shouldReceive('getAnimeEpisodes')->once()->andThrow(new AnimeDataProviderException('Timeout'));

        $this->artisan('import:complete')->expectsOutputToContain('failed: 1')->assertSuccessful();

        $anime->refresh();
        $this->assertSame([false, null, 1], [$anime->sources_deferred, $anime->last_synced_at, $anime->failed_sync_count]);
    }

    public function test_dry_run_shows_the_queue_without_requests(): void
    {
        Anime::factory()->neverSynced()->count(21)->sequence(fn ($sequence): array => ['mal_id' => $sequence->index + 1, 'title' => 'Title ' . ($sequence->index + 1) . '.', 'status' => AnimeStatusEnum::FINISHED])->create();
        $this->provider->shouldNotReceive('getAnime');

        $this->artisan('import:complete', ['--dry-run' => true])
            ->expectsOutputToContain('Waiting for MAL data: 21')
            ->expectsOutputToContain('Title 2.')
            ->doesntExpectOutputToContain('Title 1.')
            ->assertSuccessful();
    }

    public function test_five_failures_in_a_row_stop_the_command(): void
    {
        Anime::factory()->neverSynced()->count(12)->sequence(fn ($sequence): array => ['mal_id' => 12 - $sequence->index])->create(['status' => AnimeStatusEnum::FINISHED]);
        $this->provider->shouldReceive('getAnime')->times(10)->andReturnUsing(
            fn (int $malId): AnimeDto => $malId === 5 ? $this->dto(5) : throw new AnimeDataProviderException('Timeout'),
        );
        $this->allowDetails();

        $this->artisan('import:complete')->expectsOutputToContain('Stopped after 5 failures in a row')->assertFailed();

        $this->assertSame([5], Anime::query()->whereNotNull('last_synced_at')->pluck('mal_id')->all());
        $this->assertSame(0, Anime::query()->where('mal_id', 11)->sole()->failed_sync_count);
    }

    public function test_next_run_continues_with_unfilled_anime(): void
    {
        Anime::factory()->neverSynced()->count(3)->sequence(['mal_id' => 3], ['mal_id' => 2], ['mal_id' => 1])->create(['status' => AnimeStatusEnum::FINISHED]);
        $this->provider->shouldReceive('getAnime')->times(3)->andReturnUsing(fn (int $malId): AnimeDto => $this->dto($malId));
        $this->allowDetails();

        $this->artisan('import:complete', ['--limit' => '2'])->expectsOutputToContain('Left: 1')->assertSuccessful();
        $this->assertSame([3], Anime::query()->awaitingMal()->pluck('mal_id')->all());

        $this->artisan('import:complete', ['--limit' => '2'])->expectsOutputToContain('Left: 0')->assertSuccessful();
        $this->assertFalse(Anime::query()->awaitingMal()->exists());
    }

    public function test_ordinary_import_accepts_adult_anime_and_collects_sources(): void
    {
        $this->provider->shouldReceive('getAnime')->once()->andReturn($this->dto(1, AnimeRatingEnum::Rx));
        $this->allowDetails();

        $anime = app(AnimeImportService::class)->importAnimeByMalId(1);

        $this->assertNotNull($anime?->last_synced_at);
        Queue::assertPushed(CollectSourcesJob::class, 1);
    }

    public function test_outages_do_not_remove_the_first_anime_from_the_queue(): void
    {
        Anime::factory()->neverSynced()->count(6)->sequence(fn ($sequence): array => ['mal_id' => $sequence->index + 1])->create();
        $isDown = true;
        $this->provider->shouldReceive('getAnime')->andReturnUsing(function (int $malId) use (&$isDown): AnimeDto {
            return $isDown ? throw new AnimeDataProviderException('Timeout') : $this->dto($malId);
        });
        $this->allowDetails();

        foreach (range(1, 3) as $run) {
            $this->artisan('import:complete')->assertFailed();
        }
        $isDown = false;

        $this->artisan('import:complete')->expectsOutputToContain('completed: 6')->assertSuccessful();
    }

    public function test_queue_starts_with_airing_and_new_anime_and_leaves_out_what_cannot_be_filled(): void
    {
        $add = fn (int $malId, array $data = []): Anime => Anime::factory()->neverSynced()
            ->create(['mal_id' => $malId, 'status' => AnimeStatusEnum::FINISHED, 'popularity' => null, 'rating' => null, ...$data]);
        $add(1);
        $add(2, ['status' => AnimeStatusEnum::AIRING]);
        $last = $add(3);
        $add(4, ['failed_sync_count' => 3]);
        $add(5, ['rating' => AnimeRatingEnum::Rx]);
        $add(6, ['last_synced_at' => now()]);
        $add(7, ['failed_sync_count' => 2, 'rating' => AnimeRatingEnum::R]);
        $queue = app(CompletionQueue::class);

        $this->assertSame([2, 7, 3, 1], $queue->malIds());
        $this->assertSame([2, 3, 1], $queue->malIds($last->id));
    }

    public function test_rejects_wrong_options(): void
    {
        $this->artisan('import:complete', ['--limit' => '0'])->assertExitCode(Command::INVALID);
        $this->artisan('import:complete', ['--max-id' => 'last'])->assertExitCode(Command::INVALID);
    }

    public function test_unknown_mal_id_is_not_an_outage(): void
    {
        Anime::factory()->neverSynced()->count(6)->sequence(fn ($sequence): array => ['mal_id' => $sequence->index + 1])->create();
        $this->provider->shouldReceive('getAnime')->times(6)->andReturnNull();

        $this->artisan('import:complete')->expectsOutputToContain('not_found: 6')->assertSuccessful();

        $this->assertSame([1], Anime::query()->distinct()->pluck('failed_sync_count')->all());
    }

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        $this->provider = $this->mock(AnimeDataProvider::class);
        $this->provider->shouldReceive('getAnimeStaff', 'getAnimeVideos')->andReturn([])->byDefault();
    }

    private function allowDetails(): void
    {
        $this->provider->shouldReceive('getAnimeEpisodes', 'getAnimeCharacters')->andReturn([]);
    }

    private function dto(int $malId, AnimeRatingEnum $rating = AnimeRatingEnum::Pg13): AnimeDto
    {
        return new AnimeDto($malId, "Anime {$malId}", AnimeTypeEnum::TV, synopsis: 'Synopsis', status: AnimeStatusEnum::FINISHED, rating: $rating);
    }
}
