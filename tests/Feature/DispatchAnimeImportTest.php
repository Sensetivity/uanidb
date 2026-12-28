<?php

namespace Tests\Feature;

use App\Domain\AnimeImport\Actions\DispatchAnimeImportAction;
use App\Domain\AnimeImport\AnimeImportService;
use App\Domain\AnimeImport\Contracts\AnimeDataProvider;
use App\Domain\AnimeImport\Enums\ImportSourceEnum;
use App\Domain\AnimeImport\Enums\ImportStatusEnum;
use App\Domain\AnimeImport\Exceptions\AnimeImportServiceException;
use App\Domain\AnimeImport\Jobs\FillMissingAnimeDataJob;
use App\Domain\AnimeImport\Jobs\ImportAnimeJob;
use App\Domain\Catalog\Enums\CatalogIssueEnum;
use App\Domain\Sync\DataSyncScheduler;
use App\Models\Anime;
use App\Models\ImportLog;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Queue\Jobs\InspectedJob;
use Illuminate\Queue\RedisQueue;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Queue;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class DispatchAnimeImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_and_scheduler_share_one_pending_base_import(): void
    {
        Bus::fake()->serializeAndRestore();
        $anime = Anime::factory()->neverSynced()->create(['mal_id' => 42]);
        Context::addHidden('import_origin', ['source' => ImportSourceEnum::Admin->value, 'run_id' => 'from-admin']);

        $this->assertTrue(app(DispatchAnimeImportAction::class)->handle(42, translate: true));
        $this->assertFalse(app(DataSyncScheduler::class)->dispatchSyncForAnime($anime));

        $job = Bus::dispatched(ImportAnimeJob::class)->sole();
        $this->assertSame([false, true], (fn () => [$this->forceUpdate, $this->translate])->call($job));
        $log = ImportLog::query()->sole();
        $this->assertSame(ImportStatusEnum::Pending, $log->status);
        $this->assertSame('from-admin', $log->metadata['run_id']);
        $this->assertSame(ImportSourceEnum::Admin, $log->source());
        $this->assertSame($anime->id, $log->anime_id);
    }

    public function test_batch_reports_conflicts_and_shares_one_run_id(): void
    {
        Bus::fake();
        $this->artisan('import:anime', ['malId' => 42, '--queue' => true])->assertSuccessful();
        $this->artisan('import:anime-batch', ['--from' => 42, '--to' => 44, '--queue' => true])
            ->expectsOutputToContain('Dispatched 2')
            ->expectsOutputToContain('Skipped 1')
            ->assertSuccessful();

        Bus::assertDispatchedTimes(ImportAnimeJob::class, 3);
        $this->assertNull(ImportLog::query()->where('mal_id', 42)->sole()->anime_id);
        $batch = ImportLog::query()->whereIn('mal_id', [43, 44])->get();
        $this->assertCount(2, $batch);
        $this->assertNotEmpty($batch->pluck('metadata.run_id')->filter()->unique()->sole());
        $this->assertSame('import:anime-batch', $batch->first()->metadata['command']);
        $this->assertSame(ImportSourceEnum::Console, $batch->first()->source());
    }

    public function test_dispatch_failure_releases_the_reservation(): void
    {
        Bus::shouldReceive('dispatch')->once()->andThrow(new RuntimeException('Offline'));
        try {
            app(DispatchAnimeImportAction::class)->handle(42);
            $this->fail('Expected a dispatch error.');
        } catch (RuntimeException $error) {
            $this->assertSame('Offline', $error->getMessage());
        }
        $this->assertSame(ImportStatusEnum::Failed, ImportLog::query()->sole()->status);
        Bus::fake();
        $this->assertTrue(app(DispatchAnimeImportAction::class)->handle(42));
    }

    public function test_interrupted_worker_does_not_resume_over_a_newer_import(): void
    {
        Bus::fake()->serializeAndRestore();
        $dispatch = app(DispatchAnimeImportAction::class);
        $dispatch->handle(42);
        $job = Bus::dispatched(ImportAnimeJob::class)->sole();
        $log = ImportLog::query()->sole();
        $log->metadata = [...$log->metadata, 'attempt' => 1, 'job_uuid' => 'interrupted'];
        $log->markAsRunning();
        $this->travel(61)->minutes();
        $this->assertTrue($dispatch->handle(42));
        $worker = Mockery::mock(Job::class);
        $worker->shouldReceive('uuid')->andReturn('interrupted');
        $worker->shouldReceive('attempts')->andReturn(2);
        $job->setJob($worker);
        $this->mock(AnimeDataProvider::class)->shouldNotReceive('getAnime');
        $job->handle(app(AnimeImportService::class));

        $this->assertSame(ImportStatusEnum::Failed, $log->refresh()->status);
        $this->assertSame(ImportStatusEnum::Pending, ImportLog::query()->latest('id')->firstOrFail()->status);
        $this->assertDatabaseCount(ImportLog::class, 2);
    }

    public function test_manual_queue_retry_opens_a_new_attempt_after_terminal_failure(): void
    {
        Bus::fake()->serializeAndRestore();
        app(DispatchAnimeImportAction::class)->handle(42);
        $job = Bus::dispatched(ImportAnimeJob::class)->sole();
        $log = ImportLog::query()->sole();
        $log->metadata = [...$log->metadata, 'attempt' => 3, 'job_uuid' => 'original-job'];
        $log->markAsFailed('Timeout');
        $worker = Mockery::mock(Job::class);
        $worker->shouldReceive('uuid')->andReturn('original-job');
        $worker->shouldReceive('attempts')->andReturn(1);
        $job->setJob($worker);
        $this->mock(AnimeDataProvider::class)->shouldReceive('getAnime')->once()->andReturnNull();
        $job->handle(app(AnimeImportService::class));

        $this->assertDatabaseCount(ImportLog::class, 2);
        $this->assertSame('Timeout', $log->refresh()->error_message);
    }

    public function test_reconciliation_only_closes_a_confirmed_missing_stale_reservation(): void
    {
        Bus::fake();
        config(['queue.default' => 'redis']);
        app(DispatchAnimeImportAction::class)->handle(42);
        $log = ImportLog::query()->sole();
        $args = ['log' => $log->id, '--close' => true];
        $this->artisan('import:reconcile-pending', $args)->assertFailed();

        $this->travel(2)->hours();
        $redis = Mockery::mock(RedisQueue::class);
        Queue::shouldReceive('connection')->with('redis')->andReturn($redis);
        $item = new InspectedJob('test', 'default', ImportAnimeJob::class, 1, [
            'data' => ['command' => serialize(Bus::dispatched(ImportAnimeJob::class)->sole())],
        ]);
        $redis->shouldReceive('delayedJobs')->andReturn(collect([$item]), collect());
        $redis->shouldReceive('pendingJobs', 'reservedJobs')->andReturn(collect());
        $this->artisan('import:reconcile-pending', $args)->assertFailed();
        $this->artisan('import:reconcile-pending', ['log' => $log->id])->assertSuccessful();
        $this->assertSame(ImportStatusEnum::Pending, $log->refresh()->status);

        $this->artisan('import:reconcile-pending', $args)->assertSuccessful();
        $this->assertSame(ImportStatusEnum::Failed, $log->refresh()->status);
        $this->assertTrue(app(DispatchAnimeImportAction::class)->handle(42));
    }

    public function test_repair_does_not_reserve_the_base_import(): void
    {
        Bus::fake();
        $anime = Anime::factory()->create(['mal_id' => 42]);
        (new FillMissingAnimeDataJob($anime->id, CatalogIssueEnum::Genres))->dispatchTracked(42, $anime->id);
        $this->assertTrue(app(DispatchAnimeImportAction::class)->handle(42));
        $this->assertFalse(app(DispatchAnimeImportAction::class)->handle(42));
        Bus::assertDispatchedTimes(ImportAnimeJob::class, 1);
    }

    public function test_retry_after_worker_interruption_replaces_the_unfinished_attempt(): void
    {
        Bus::fake()->serializeAndRestore();
        $dispatch = app(DispatchAnimeImportAction::class);
        $dispatch->handle(42);
        $job = Bus::dispatched(ImportAnimeJob::class)->sole();
        $first = ImportLog::query()->sole();
        $first->metadata = [...$first->metadata, 'attempt' => 1, 'job_uuid' => 'job-42'];
        $first->markAsRunning();
        $worker = Mockery::mock(Job::class);
        $worker->shouldReceive('uuid')->andReturn('job-42');
        $worker->shouldReceive('attempts')->andReturn(2);
        $job->setJob($worker);
        $this->mock(AnimeDataProvider::class)->shouldReceive('getAnime')->once()->andReturnNull();
        $job->handle(app(AnimeImportService::class));

        $this->assertSame(ImportStatusEnum::Failed, $first->refresh()->status);
        $second = ImportLog::query()->latest('id')->firstOrFail();
        $this->assertNotSame($first->id, $second->id);
        $this->assertSame($first->metadata['operation_id'], $second->metadata['operation_id']);
        $this->assertTrue($dispatch->handle(42));
    }

    public function test_retry_keeps_one_operation_until_terminal_failure(): void
    {
        Bus::fake()->serializeAndRestore();
        $dispatch = app(DispatchAnimeImportAction::class);
        $this->assertTrue($dispatch->handle(42));
        $payload = serialize(Bus::dispatched(ImportAnimeJob::class)->sole());
        $this->mock(AnimeDataProvider::class)->shouldReceive('getAnime')->times(3)->andThrow(new RuntimeException('Timeout'));

        foreach ([1, 2, 3] as $attempt) {
            $job = unserialize($payload);
            $worker = Mockery::mock(Job::class);
            $worker->shouldReceive('uuid')->andReturn('same-job');
            $worker->shouldReceive('attempts')->andReturn($attempt);
            $job->setJob($worker);
            try {
                $job->handle(app(AnimeImportService::class));
                $this->fail('Expected an import failure.');
            } catch (AnimeImportServiceException $error) {
                $this->assertStringContainsString('Timeout', $error->getMessage());
            }

            if ($attempt < 3) {
                $this->assertFalse($dispatch->handle(42));
            }
        }

        $logs = ImportLog::query()->get();
        $this->assertCount(3, $logs->where('status', ImportStatusEnum::Failed));
        $this->assertNotEmpty($logs->pluck('metadata.operation_id')->filter()->unique()->sole());
        $this->assertCount(1, $logs->pluck('metadata.run_id')->unique());
        $this->assertTrue($dispatch->handle(42));
    }

    public function test_worker_failure_releases_pending_and_does_not_close_a_new_operation(): void
    {
        Bus::fake()->serializeAndRestore();
        $dispatch = app(DispatchAnimeImportAction::class);
        $dispatch->handle(42);
        $job = Bus::dispatched(ImportAnimeJob::class)->sole();
        $job->failed(new RuntimeException('Timeout'));
        $this->assertTrue($dispatch->handle(42));
        $job->failed(new RuntimeException('Late failure'));
        $this->assertFalse($dispatch->handle(42));
        $this->assertDatabaseCount(ImportLog::class, 2);
    }
}
