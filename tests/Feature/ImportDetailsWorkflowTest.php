<?php

namespace Tests\Feature;

use App\Domain\AnimeImport\Actions\DispatchAnimeImportAction;
use App\Domain\AnimeImport\AnimeImportService;
use App\Domain\AnimeImport\Enums\ImportJobTypeEnum;
use App\Domain\AnimeImport\Enums\ImportStatusEnum;
use App\Domain\AnimeImport\Jobs\DownloadAnimeImagesJob;
use App\Domain\AnimeImport\Jobs\ImportAnimeJob;
use App\Domain\AnimeImport\Jobs\ImportCharactersStaffJob;
use App\Domain\AnimeImport\Jobs\ImportEpisodesJob;
use App\Domain\AnimeImport\Jobs\ImportVideosJob;
use App\Domain\Catalog\Enums\AnimeTypeEnum;
use App\Domain\Localization\Jobs\TranslateAnimeJob;
use App\Domain\Localization\TranslationService;
use App\Models\Anime;
use App\Models\ImportLog;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Queue\WorkerOptions;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class ImportDetailsWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public static function failures(): array
    {
        return [['importPromotionVideos', ImportJobTypeEnum::ImportVideos], ['importEpisodes', ImportJobTypeEnum::ImportEpisodes]];
    }

    public function test_backlog_does_not_delay_a_base_import_and_rollback_drains_existing_chains(): void
    {
        $this->useIsolatedQueue();
        $anime = Anime::factory()->recentlySynced()->create(['type' => AnimeTypeEnum::TV, 'source_image_url' => null]);
        $service = $this->mock(AnimeImportService::class);
        $service->shouldReceive('importBaseAnimeByMalId')->twice()->andReturn($anime);
        $service->shouldReceive('importEpisodes', 'importCharactersAndStaff', 'importPromotionVideos')->twice();
        $this->mock(TranslationService::class)->shouldReceive('translateAnimeSynopsis')->once()->andReturn(true);

        Bus::dispatch(new DownloadAnimeImagesJob($anime->id));
        Bus::dispatch((new DownloadAnimeImagesJob($anime->id))->delay(30));
        $reserved = Queue::connection()->pop('media');
        $this->assertNotNull($reserved);
        $dispatch = app(DispatchAnimeImportAction::class);
        $this->assertTrue($dispatch->handle($anime->mal_id, translate: true));
        $this->work('imports', 1);
        $this->assertSame(ImportStatusEnum::Completed, ImportLog::query()->sole()->status);
        $this->assertSame(2, Queue::size('media'));

        config(['queue.split_workers' => false, 'services.anime_import.parallel_details' => false]);
        $this->work('imports', 3);
        $this->assertSame(3, Queue::size('media'));
        $reserved->release();
        $this->travel(31)->seconds();
        $this->work('media', 3);
        $this->work('translations', 1);

        $this->assertTrue($dispatch->handle($anime->mal_id));
        $this->work('default', 5);
        foreach (['imports', 'media', 'translations', 'default'] as $queue) {
            $this->assertSame(0, Queue::size($queue), $queue);
        }
        $logs = ImportLog::query()->where('job_type', ImportJobTypeEnum::ImportAnime)->orderBy('id')->get();
        $this->assertSame(['imports', 'default'], $logs->pluck('metadata.queue_name')->all());
        $this->assertCount(2, $logs->pluck('metadata.operation_id')->unique());
        $this->assertSame(13, ImportLog::query()->where('status', ImportStatusEnum::Completed)->count());
    }

    public function test_missing_base_does_not_enqueue_any_parallel_details(): void
    {
        config(['services.anime_import.parallel_details' => true]);
        $this->mock(AnimeImportService::class)->shouldReceive('importBaseAnimeByMalId')->once()->andReturnNull();
        Bus::fake();
        (new ImportAnimeJob(42, translate: true))->handle(app(AnimeImportService::class));
        Bus::assertNothingDispatched();
        $this->assertSame(ImportStatusEnum::Failed, ImportLog::query()->sole()->status);
    }

    public function test_movie_only_translates_the_synopsis(): void
    {
        config(['services.anime_import.parallel_details' => true]);
        Bus::fake();
        $anime = Anime::factory()->recentlySynced()->create(['type' => AnimeTypeEnum::MOVIE]);
        (new ImportAnimeJob($anime->mal_id, translate: true))->handle(app(AnimeImportService::class));

        Bus::assertNotDispatched(ImportEpisodesJob::class);
        Bus::assertDispatched(TranslateAnimeJob::class, fn (TranslateAnimeJob $job): bool => !$this->withEpisodes($job));
    }

    public function test_parallel_import_only_chains_dependent_steps(): void
    {
        config(['services.anime_import.parallel_details' => true]);
        Bus::fake();
        $anime = Anime::factory()->recentlySynced()->create(['type' => AnimeTypeEnum::TV]);
        (new ImportAnimeJob($anime->mal_id, translate: true))->handle(app(AnimeImportService::class));

        Bus::assertChained([ImportCharactersStaffJob::class, DownloadAnimeImagesJob::class]);
        Bus::assertChained([ImportEpisodesJob::class, TranslateAnimeJob::class]);
        Bus::assertDispatched(ImportVideosJob::class);
        $this->assertCount(3, ImportLog::query()->sole()->metadata['detail_plan']);
    }

    public function test_retry_only_dispatches_the_missing_branches(): void
    {
        config(['services.anime_import.parallel_details' => true]);
        $anime = Anime::factory()->recentlySynced()->create(['type' => AnimeTypeEnum::TV]);
        Bus::fake();
        app(DispatchAnimeImportAction::class)->handle($anime->mal_id);
        $job = Bus::dispatched(ImportAnimeJob::class)->sole();
        $worker = $this->createStub(\Illuminate\Contracts\Queue\Job::class);
        $worker->method('uuid')->willReturn('worker-id');
        $worker->method('attempts')->willReturn(1, 1, 2);
        $job->setJob($worker);

        $fake = Bus::getFacadeRoot();
        Bus::shouldReceive('dispatch')->once()->with(\Mockery::type(ImportEpisodesJob::class));
        Bus::shouldReceive('chain')->once()->andThrow(new RuntimeException('Queue unavailable'));
        try {
            $job->handle(app(AnimeImportService::class));
            $this->fail('Expected a partial dispatch failure.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Queue unavailable', $exception->getMessage());
        } finally {
            Bus::swap($fake);
        }

        $job->handle(app(AnimeImportService::class));
        Bus::assertNotDispatched(ImportEpisodesJob::class);
        Bus::assertChained([ImportCharactersStaffJob::class, DownloadAnimeImagesJob::class]);
        Bus::assertDispatched(ImportVideosJob::class);
        Bus::assertNotDispatched(TranslateAnimeJob::class);
    }

    #[DataProvider('failures')]
    public function test_video_failure_does_not_block_images_or_translation(string $failure, ImportJobTypeEnum $failed): void
    {
        $this->useIsolatedQueue();
        $anime = Anime::factory()->recentlySynced()->create(['type' => AnimeTypeEnum::TV, 'source_image_url' => null]);
        $service = $this->mock(AnimeImportService::class);
        $service->shouldReceive('importBaseAnimeByMalId')->once()->andReturn($anime);
        foreach (['importEpisodes', 'importCharactersAndStaff', 'importPromotionVideos'] as $method) {
            $expectation = $service->shouldReceive($method)->times($failure === $method ? 3 : 1);
            if ($failure === $method) {
                $expectation->andThrow(new RuntimeException('Test provider failed'));
            }
        }
        $this->mock(TranslationService::class)->shouldReceive('translateAnimeSynopsis')
            ->times($failed === ImportJobTypeEnum::ImportEpisodes ? 0 : 1)->andReturn(true);

        app(DispatchAnimeImportAction::class)->handle($anime->mal_id, translate: true);
        $this->work('imports', 4);
        $this->assertSame(1, Queue::size('media'));
        $this->assertSame($failed === ImportJobTypeEnum::ImportEpisodes ? 0 : 1, Queue::size('translations'));
        $this->work('media', 1);
        if ($failed === ImportJobTypeEnum::ImportVideos) {
            $this->work('translations', 1);
        }

        foreach ([5, 15] as $delay) {
            $this->travel($delay + 1)->seconds();
            $this->work('imports', 1);
        }
        $this->assertSame(0, Queue::size('imports'));
        $this->assertSame(0, Queue::size('translations'));

        $logs = ImportLog::query()->get();
        $parent = $logs->sole('job_type', ImportJobTypeEnum::ImportAnime);
        $this->assertSame('imports', $parent->metadata['queue_name']);
        $this->assertSame([$anime->mal_id], $logs->pluck('mal_id')->unique()->all());
        $this->assertSame([$parent->metadata['run_id']], $logs->pluck('metadata.run_id')->unique()->all());
        foreach ($logs->except($parent->id) as $log) {
            $this->assertSame($parent->metadata['operation_id'], $log->metadata['parent_operation_id']);
            $this->assertSame($log->job_type === $failed ? ImportStatusEnum::Failed : ImportStatusEnum::Completed, $log->status);
        }
        $this->assertSame(ImportStatusEnum::Completed, $logs->sole('job_type', ImportJobTypeEnum::DownloadImages)->status);
        $this->assertCount(3, $logs->where('job_type', $failed));
        $this->assertCount($failed === ImportJobTypeEnum::ImportEpisodes ? 7 : 8, $logs);
    }

    private function useInMemoryQueue(): void
    {
        config([
            'database.connections.workflow' => ['driver' => 'sqlite', 'database' => ':memory:'],
            'queue.connections.workflow' => [...config('queue.connections.database'), 'connection' => 'workflow'],
        ]);
        Schema::connection('workflow')->create('jobs', static function (Blueprint $table): void {
            $table->id();
            $table->string('queue');
            $table->longText('payload');
            $table->integer('attempts');
            $table->integer('reserved_at')->nullable();
            $table->integer('available_at');
            $table->integer('created_at');
        });
    }

    private function useIsolatedQueue(): void
    {
        app('queue.worker')->setCache(app('cache')->store('array'));
        config([
            'services.anime_import.parallel_details' => true,
            'queue.split_workers' => true,
            'queue.default' => 'workflow',
        ]);
        if ($host = getenv('WORKFLOW_TEST_REDIS_HOST')) {
            config([
                'database.redis.workflow' => ['host' => $host, 'port' => 6379, 'prefix' => Str::uuid() . ':'],
                'queue.connections.workflow' => ['driver' => 'redis', 'connection' => 'workflow', 'queue' => 'default'],
            ]);
            Queue::connection('workflow');
        } else {
            $this->useInMemoryQueue();
        }
        Redis::shouldReceive('throttle->block->allow->every->then')
            ->andReturnUsing(static fn (\Closure $next) => $next());
    }

    private function withEpisodes(TranslateAnimeJob $job): bool
    {
        return (new \ReflectionProperty($job, 'withEpisodes'))->getValue($job);
    }

    private function work(string $queue, int $count): void
    {
        for ($index = 0; $index < $count; $index++) {
            $this->assertGreaterThan(0, Queue::size($queue));
            app('queue.worker')->runNextJob('workflow', $queue, new WorkerOptions(sleep: 0));
        }
    }
}
