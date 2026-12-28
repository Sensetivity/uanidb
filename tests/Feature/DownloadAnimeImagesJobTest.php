<?php

namespace Tests\Feature;

use App\Domain\AnimeImport\Enums\ImportStatusEnum;
use App\Domain\AnimeImport\Jobs\DownloadAnimeImagesJob;
use App\Models\Anime;
use App\Models\ImportLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class DownloadAnimeImagesJobTest extends TestCase
{
    use RefreshDatabase;

    public function test_job_continues_after_single_image_failure(): void
    {
        $anime = Anime::factory()->create([
            'source_image_url' => 'https://invalid-domain-that-does-not-exist.test/image.jpg',
        ]);

        Log::shouldReceive('warning')
            ->atLeast()
            ->once();

        Log::shouldReceive('info')->withAnyArgs()->zeroOrMoreTimes();

        $job = new DownloadAnimeImagesJob($anime->id);
        $job->handle();

        $this->assertCount(0, $anime->fresh()->getMedia('main_poster'));
        $this->assertSame(ImportStatusEnum::Failed, ImportLog::query()->sole()->status);
    }

    public function test_job_handles_non_existent_anime_gracefully(): void
    {
        Log::shouldReceive('warning')
            ->once()
            ->withArgs(function ($message) {
                return str_contains($message, 'not found');
            });

        Log::shouldReceive('info')->zeroOrMoreTimes();

        $job = new DownloadAnimeImagesJob(999999);
        $job->handle();
    }

    public function test_job_skips_anime_with_no_source_image_url(): void
    {
        $before = now()->subWeek()->startOfSecond();
        $anime = Anime::factory()->create(['source_image_url' => null, 'last_synced_at' => $before, 'failed_sync_count' => 2]);

        $job = new DownloadAnimeImagesJob($anime->id);
        $job->handle();

        $this->assertCount(0, $anime->getMedia('main_poster'));
        $this->assertTrue($anime->refresh()->last_synced_at->equalTo($before));
        $this->assertSame(2, $anime->failed_sync_count);
    }
}
