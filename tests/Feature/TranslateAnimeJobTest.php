<?php

namespace Tests\Feature;

use App\Domain\Localization\Jobs\TranslateAnimeJob;
use App\Domain\Localization\TranslationService;
use App\Models\Anime;
use App\Models\Episode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class TranslateAnimeJobTest extends TestCase
{
    use RefreshDatabase;

    public function test_job_skips_when_anime_not_found(): void
    {
        $mockService = Mockery::mock(TranslationService::class);
        $mockService->shouldNotReceive('translateAnimeSynopsis');

        $job = new TranslateAnimeJob(999);
        $job->handle($mockService);
    }

    public function test_job_translates_anime_and_episodes(): void
    {
        $anime = Anime::factory()->create([
            'synopsis' => 'A story about heroes.',
            'synopsis_uk' => null,
        ]);

        Episode::factory()->create([
            'anime_id' => $anime->id,
            'number' => 1,
            'title' => 'Episode 1',
            'title_en' => 'The Start',
            'title_uk' => null,
            'synopsis' => null,
            'synopsis_uk' => null,
        ]);

        Episode::factory()->create([
            'anime_id' => $anime->id,
            'number' => 2,
            'title' => 'Episode 2',
            'title_en' => 'The Battle',
            'title_uk' => 'Битва',
            'synopsis' => null,
            'synopsis_uk' => null,
        ]);

        $mockService = Mockery::mock(TranslationService::class);
        $mockService->shouldReceive('translateAnimeSynopsis')->once()->andReturnTrue();
        $mockService->shouldReceive('translateEpisode')->once()->andReturnTrue();

        $job = new TranslateAnimeJob($anime->id, withEpisodes: true);
        $job->handle($mockService);
    }

    public function test_job_translates_anime_synopsis(): void
    {
        $before = now()->subWeek()->startOfSecond();
        $anime = Anime::factory()->create([
            'last_synced_at' => $before,
            'failed_sync_count' => 2,
            'synopsis' => 'An exciting adventure anime.',
            'synopsis_uk' => null,
        ]);

        $mockService = Mockery::mock(TranslationService::class);
        $mockService->shouldReceive('translateAnimeSynopsis')
            ->once()
            ->with(Mockery::on(fn ($a) => $a->id === $anime->id))
            ->andReturnTrue();

        $job = new TranslateAnimeJob($anime->id, withEpisodes: false);
        $job->handle($mockService);
        $this->assertTrue($anime->refresh()->last_synced_at->equalTo($before));
        $this->assertSame(2, $anime->failed_sync_count);
    }

    public function test_translation_failure_preserves_mal_sync_state(): void
    {
        $before = now()->subWeek()->startOfSecond();
        $anime = Anime::factory()->create(['last_synced_at' => $before, 'failed_sync_count' => 2]);
        $service = Mockery::mock(TranslationService::class);
        $service->shouldReceive('translateAnimeSynopsis')->once()->andThrow(new \RuntimeException('Translation failed'));

        try {
            (new TranslateAnimeJob($anime->id))->handle($service);
            $this->fail('Translation error must propagate.');
        } catch (\RuntimeException $error) {
            $this->assertSame('Translation failed', $error->getMessage());
        }

        $this->assertTrue($anime->refresh()->last_synced_at->equalTo($before));
        $this->assertSame(2, $anime->failed_sync_count);
    }
}
