<?php

namespace Tests\Feature;

use App\Domain\Catalog\Enums\CatalogIssueEnum;
use App\Jobs\DownloadAnimeImagesJob;
use App\Jobs\DownloadStudioLogoJob;
use App\Jobs\FillMissingAnimeDataJob;
use App\Jobs\ImportAniDbEpisodeTitlesJob;
use App\Jobs\ImportAniDbTitlesJob;
use App\Jobs\ImportAnimeJob;
use App\Jobs\ImportCharactersStaffJob;
use App\Jobs\ImportEpisodesJob;
use App\Jobs\ImportProfileDetailsJob;
use App\Jobs\ImportVideosJob;
use App\Jobs\TranslateAnimeJob;
use App\Models\Character;
use App\Models\Studio;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class QueueRoutingTest extends TestCase
{
    public static function modes(): array
    {
        return [[false], [true]];
    }

    #[DataProvider('modes')]
    public function test_routing_preserves_connection_defaults_until_enabled(bool $split): void
    {
        config(['queue.split_workers' => $split]);

        $routes = [
            'imports' => [
                new ImportAnimeJob(42),
                new ImportCharactersStaffJob(42),
                new ImportEpisodesJob(42),
                new ImportVideosJob(42),
                new ImportProfileDetailsJob(new Character()),
                new FillMissingAnimeDataJob(42, CatalogIssueEnum::Episodes),
            ],
            'translations' => [new TranslateAnimeJob(42), new ImportAniDbTitlesJob(42), new ImportAniDbEpisodeTitlesJob(42)],
            'media' => [new DownloadAnimeImagesJob(42), new DownloadStudioLogoJob(new Studio())],
        ];
        foreach ($routes as $queue => $jobs) {
            foreach ($jobs as $job) {
                $this->assertSame($split ? $queue : null, $job->queue, $job::class);
            }
        }
        $this->assertSame(900, config('queue.connections.redis.retry_after'));
    }
}
