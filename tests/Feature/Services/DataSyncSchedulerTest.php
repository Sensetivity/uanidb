<?php

namespace Tests\Feature\Services;

use App\Domain\AnimeImport\Enums\ImportJobTypeEnum;
use App\Domain\AnimeImport\Enums\ImportStatusEnum;
use App\Domain\AnimeImport\Jobs\DownloadAnimeImagesJob;
use App\Domain\AnimeImport\Jobs\ImportAnimeJob;
use App\Domain\AnimeImport\Jobs\ImportEpisodesJob;
use App\Domain\Catalog\Enums\AnimeStatusEnum;
use App\Domain\Catalog\Enums\AnimeTypeEnum;
use App\Domain\Sync\DataSyncScheduler;
use App\Models\Anime;
use App\Models\Character;
use App\Models\Episode;
use App\Models\ImportLog;
use App\Models\User;
use App\Models\UserAnimeList;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DataSyncSchedulerTest extends TestCase
{
    use RefreshDatabase;

    private DataSyncScheduler $scheduler;

    public function test_batch_excludes_currently_running_imports(): void
    {
        $anime1 = Anime::factory()->staleSynced()->create(['sync_priority' => 100]);
        $anime2 = Anime::factory()->staleSynced()->create(['sync_priority' => 90]);

        // Create running import for anime1
        ImportLog::factory()->running()->create([
            'anime_id' => $anime1->id,
            'started_at' => now()->subMinutes(5),
        ]);

        $batch = $this->scheduler->getNextBatch(10);

        $this->assertCount(1, $batch);
        $this->assertEquals($anime2->id, $batch->first()->id);
    }

    public function test_batch_excludes_recently_synced(): void
    {
        // Recently synced (5 minutes ago, under 10 min threshold)
        Anime::factory()->recentlySynced()->create(['sync_priority' => 100]);

        // Not recently synced
        $stale = Anime::factory()->staleSynced()->create(['sync_priority' => 50]);

        $batch = $this->scheduler->getNextBatch(10);

        $this->assertCount(1, $batch);
        $this->assertEquals($stale->id, $batch->first()->id);
    }

    public function test_batch_leaves_unfilled_anime_to_the_catalog_command(): void
    {
        Anime::factory()->neverSynced()->create(['sync_priority' => 100]);
        $known = Anime::factory()->staleSynced()->create(['sync_priority' => 10]);

        $this->assertSame([$known->id], $this->scheduler->getNextBatch()->modelKeys());
    }

    public function test_batch_ordered_by_priority_desc(): void
    {
        $low = Anime::factory()->staleSynced()->create(['sync_priority' => 10]);
        $high = Anime::factory()->staleSynced()->create(['sync_priority' => 100]);
        $medium = Anime::factory()->staleSynced()->create(['sync_priority' => 50]);

        $batch = $this->scheduler->getNextBatch(10);

        $this->assertEquals($high->id, $batch->first()->id);
        $this->assertEquals($low->id, $batch->last()->id);
    }

    public function test_batch_planning_uses_no_additional_queries(): void
    {
        $cards = Anime::factory()->count(10)->create([
            'type' => AnimeTypeEnum::MOVIE, 'status' => AnimeStatusEnum::FINISHED,
            'last_synced_at' => now()->subDay(), 'sync_priority' => 100,
        ]);

        foreach ([1, 10] as $limit) {
            $batch = $this->scheduler->getNextBatch($limit);
            $this->assertSame($cards->take($limit)->modelKeys(), $batch->modelKeys());
            $queries = DB::pretend(function () use ($batch): void {
                foreach ($batch as $anime) {
                    $jobs = $this->scheduler->determineSyncJobs($anime);
                    $this->assertNotContains(ImportEpisodesJob::class, $jobs);
                    $this->assertContains(DownloadAnimeImagesJob::class, $jobs);
                }
            });
            $this->assertSame([], $queries);
        }
    }

    public function test_batch_respects_limit(): void
    {
        Anime::factory()->staleSynced()->count(5)->create(['sync_priority' => 50]);

        $batch = $this->scheduler->getNextBatch(3);

        $this->assertCount(3, $batch);
    }

    public function test_complete_airing_anime_waits_for_the_resync_interval(): void
    {
        $anime = Anime::factory()->airing()->create([
            'type' => AnimeTypeEnum::TV, 'last_synced_at' => now()->subHours(2), 'sync_priority' => 100,
        ]);
        Episode::factory()->create(['anime_id' => $anime->id]);
        $anime->characters()->attach(Character::factory()->create()->id, ['role' => 'Main']);
        DB::table('media')->insert([
            'model_type' => $anime->getMorphClass(), 'model_id' => $anime->id, 'collection_name' => 'main_poster',
            'name' => 'poster', 'file_name' => 'poster.jpg', 'disk' => 'public', 'size' => 1,
            'manipulations' => '[]', 'custom_properties' => '[]', 'generated_conversions' => '[]', 'responsive_images' => '[]',
        ]);
        $next = Anime::factory()->staleSynced()->create(['sync_priority' => 90]);

        $this->assertTrue($this->scheduler->getNextBatch(1)->sole()->is($next));

        $this->travel(4)->hours();
        $this->assertSame([ImportAnimeJob::class], $this->scheduler->determineSyncJobs($this->scheduler->getNextBatch(1)->sole()));
    }

    public function test_cooldown_is_specific_to_the_job_and_does_not_block_a_stale_base(): void
    {
        $anime = Anime::factory()->create([
            'type' => AnimeTypeEnum::TV, 'status' => AnimeStatusEnum::FINISHED,
            'last_synced_at' => now()->subDay(), 'sync_priority' => 100,
        ]);
        ImportLog::factory()->failed()->create([
            'anime_id' => $anime->id, 'mal_id' => $anime->mal_id, 'job_type' => ImportJobTypeEnum::ImportEpisodes,
        ]);

        $jobs = $this->scheduler->determineSyncJobs($this->scheduler->getNextBatch()->sole());
        $this->assertNotContains(ImportEpisodesJob::class, $jobs);
        $this->assertContains(DownloadAnimeImagesJob::class, $jobs);

        $anime->update(['last_synced_at' => now()->subDays(15)]);
        $this->assertSame([ImportAnimeJob::class], $this->scheduler->determineSyncJobs($this->scheduler->getNextBatch()->sole()));
    }

    public function test_determine_jobs_for_airing_anime(): void
    {
        $anime = Anime::factory()->airing()->create([
            'last_synced_at' => now()->subHours(7),
        ]);
        $anime->loadCount(['episodes', 'characters']);

        $jobs = $this->scheduler->determineSyncJobs($anime);

        $this->assertEquals([ImportAnimeJob::class], $jobs);
    }

    public function test_determine_jobs_full_import_for_never_synced(): void
    {
        $anime = Anime::factory()->neverSynced()->create();
        $anime->loadCount(['episodes', 'characters']);

        $jobs = $this->scheduler->determineSyncJobs($anime);

        $this->assertEquals([ImportAnimeJob::class], $jobs);
    }

    public function test_determine_jobs_full_import_for_very_stale(): void
    {
        $anime = Anime::factory()->staleSynced(15)->create();
        $anime->loadCount(['episodes', 'characters']);

        $jobs = $this->scheduler->determineSyncJobs($anime);

        $this->assertEquals([ImportAnimeJob::class], $jobs);
    }

    public function test_determine_jobs_missing_episodes(): void
    {
        $anime = Anime::factory()->create([
            'type' => AnimeTypeEnum::TV,
            'status' => AnimeStatusEnum::FINISHED,
            'last_synced_at' => now()->subDays(5),
            'synopsis' => 'test',
        ]);
        $anime->loadCount(['episodes', 'characters']);

        // anime has 0 episodes, 0 characters, but we need specific missing data checks
        $jobs = $this->scheduler->determineSyncJobs($anime);

        $this->assertContains(ImportEpisodesJob::class, $jobs);

        $anime->type = AnimeTypeEnum::MOVIE;
        $this->assertNotContains(ImportEpisodesJob::class, $this->scheduler->determineSyncJobs($anime));
    }

    public function test_determine_jobs_not_yet_aired_stale(): void
    {
        $anime = Anime::factory()->create([
            'status' => AnimeStatusEnum::NOT_YET_AIRED,
            'last_synced_at' => now()->subDays(4),
            'synopsis' => 'test',
        ]);
        // Add episodes and characters so those checks don't trigger
        Episode::factory()->create(['anime_id' => $anime->id]);
        $character = Character::factory()->create();
        $anime->characters()->attach($character->id, ['role' => 'Main']);
        $anime->loadCount(['episodes', 'characters']);

        $jobs = $this->scheduler->determineSyncJobs($anime);

        $this->assertEquals([ImportAnimeJob::class], $jobs);
    }

    public function test_empty_details_do_not_starve_next_candidate(): void
    {
        $this->freezeSecond();
        $anime = Anime::factory()->create([
            'type' => AnimeTypeEnum::TV, 'status' => AnimeStatusEnum::FINISHED,
            'last_synced_at' => now()->subDay(), 'sync_priority' => 100,
        ]);
        $next = Anime::factory()->staleSynced()->create(['sync_priority' => 90]);
        foreach ([ImportJobTypeEnum::ImportEpisodes, ImportJobTypeEnum::ImportCharactersStaff, ImportJobTypeEnum::DownloadImages] as $job) {
            ImportLog::factory()->completed()->create([
                'anime_id' => $anime->id, 'mal_id' => $anime->mal_id, 'job_type' => $job,
                'status' => $job === ImportJobTypeEnum::DownloadImages ? ImportStatusEnum::Failed : ImportStatusEnum::Completed,
            ]);
        }

        $this->travel(30)->minutes();
        $this->assertTrue($this->scheduler->getNextBatch(1)->sole()->is($next));
        $this->travel(30)->minutes();
        $candidate = $this->scheduler->getNextBatch(1)->sole();
        $this->assertTrue($candidate->is($anime));
        $this->assertSame([DownloadAnimeImagesJob::class], $this->scheduler->determineSyncJobs($candidate));
    }

    public function test_empty_mal_answer_is_asked_again_only_after_the_next_base_refresh(): void
    {
        $anime = Anime::factory()->create([
            'type' => AnimeTypeEnum::TV, 'status' => AnimeStatusEnum::FINISHED,
            'last_synced_at' => now()->subDays(3), 'sync_priority' => 100,
        ]);
        foreach ([ImportJobTypeEnum::ImportEpisodes, ImportJobTypeEnum::ImportCharactersStaff, ImportJobTypeEnum::DownloadImages] as $job) {
            ImportLog::factory()->completed()->create([
                'anime_id' => $anime->id, 'mal_id' => $anime->mal_id, 'job_type' => $job, 'completed_at' => now()->subDays(2),
            ]);
        }
        $this->assertEmpty($this->scheduler->getNextBatch());

        $anime->update(['last_synced_at' => now()->subDay()]);
        $this->assertContains(ImportEpisodesJob::class, $this->scheduler->determineSyncJobs($this->scheduler->getNextBatch()->sole()));
    }

    public function test_pending_by_mal_id_excludes_candidate_without_anime_id(): void
    {
        $this->freezeSecond();
        $anime = Anime::factory()->staleSynced()->create(['sync_priority' => 100]);
        $log = ImportLog::factory()->pending()->create(['anime_id' => null, 'mal_id' => $anime->mal_id]);
        $this->assertFalse($this->scheduler->getNextBatch()->contains($anime));
        $log->update(['created_at' => now()->subHours(2)]);
        $this->assertFalse($this->scheduler->getNextBatch()->contains($anime));

        $log->update(['status' => ImportStatusEnum::Running, 'started_at' => now()->subHour()]);
        $this->assertFalse($this->scheduler->getNextBatch()->contains($anime));
        $log->update(['started_at' => now()->subHour()->subSecond()]);
        $this->assertTrue($this->scheduler->getNextBatch()->contains($anime));

        foreach ([ImportStatusEnum::Failed, ImportStatusEnum::Completed] as $status) {
            $log->update(['status' => $status, 'started_at' => now()]);
            $this->assertTrue($this->scheduler->getNextBatch()->contains($anime));
        }
    }

    public function test_recalculate_considers_watchlist(): void
    {
        [$anime1, $anime2] = Anime::factory()->count(2)->create([
            'type' => AnimeTypeEnum::TV,
            'status' => AnimeStatusEnum::FINISHED,
            'last_synced_at' => now()->subDays(5),
            'synopsis' => 'test',
        ]);

        // Add watchers to anime1
        $user = User::factory()->create();
        UserAnimeList::factory()->watching()->create([
            'user_id' => $user->id,
            'anime_id' => $anime1->id,
        ]);

        $this->scheduler->recalculateAllPriorities();

        $anime1->refresh();
        $anime2->refresh();

        $this->assertGreaterThan($anime2->sync_priority, $anime1->sync_priority);
    }

    public function test_recalculate_updates_priorities(): void
    {
        $airing = Anime::factory()->airing()->neverSynced()->create();
        $finished = Anime::factory()->recentlySynced()->create([
            'status' => AnimeStatusEnum::FINISHED,
            'synopsis' => 'test',
        ]);

        $count = $this->scheduler->recalculateAllPriorities();

        $this->assertEquals(2, $count);

        $airing->refresh();
        $finished->refresh();

        $this->assertGreaterThan($finished->sync_priority, $airing->sync_priority);
    }

    public function test_scheduled_sync_forces_a_refresh(): void
    {
        Bus::fake();
        $anime = Anime::factory()->staleSynced()->create();

        $this->scheduler->dispatchSyncForAnime($anime);

        $job = Bus::dispatched(ImportAnimeJob::class)->sole();
        $this->assertTrue((fn (): bool => $this->forceUpdate)->call($job));
    }

    public function test_zero_priority_excluded_from_batch(): void
    {
        Anime::factory()->create(['sync_priority' => 0]);

        $batch = $this->scheduler->getNextBatch(10);

        $this->assertEmpty($batch);
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->scheduler = $this->app->make(DataSyncScheduler::class);
    }
}
