<?php

namespace Tests\Feature;

use App\Domain\AnimeImport\Contracts\AnimeDataProvider;
use App\Domain\AnimeImport\Dto\ProfileDetailsDto;
use App\Domain\AnimeImport\Jobs\DownloadStudioLogoJob;
use App\Domain\AnimeImport\Jobs\ImportProfileDetailsJob;
use App\Domain\AnimeImport\ProfileDetailsImporter;
use App\Models\Studio;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use Spatie\MediaLibrary\Downloaders\Downloader;
use Tests\TestCase;

class DownloadStudioLogoJobTest extends TestCase
{
    use RefreshDatabase;

    private const URL = 'https://cdn.myanimelist.net/s/common/company_logos/logo_600x600_i?s=1';

    public function test_logo_is_stored_locally_only_once(): void
    {
        Storage::fake('public');
        $downloader = new class () implements Downloader
        {
            public static int $downloads = 0;

            public function getTempFile(string $url): string
            {
                self::$downloads++;
                $path = (string) tempnam(sys_get_temp_dir(), 'logo');
                file_put_contents($path, UploadedFile::fake()->image('logo.jpg', 60, 60)->getContent());

                return $path;
            }
        };
        config(['media-library.media_downloader' => $downloader::class]);
        $studio = Studio::factory()->create(['source_logo_url' => self::URL]);

        (new DownloadStudioLogoJob($studio))->handle();
        (new DownloadStudioLogoJob($studio->fresh()))->handle();

        $this->assertSame(1, $downloader::$downloads);
        $logo = $studio->fresh()->getFirstMedia('logo');
        Storage::disk('public')->assertExists($logo->getPathRelativeToRoot());
        $this->assertSame($logo->getUrl(), $studio->fresh()->logo_display_url);
    }

    public function test_updating_a_studio_from_mal_queues_its_logo(): void
    {
        Bus::fake(DownloadStudioLogoJob::class);
        $studio = Studio::factory()->create();
        $this->mock(AnimeDataProvider::class)->shouldReceive('getStudioDetails')->once()
            ->andReturn(new ProfileDetailsDto(logoUrl: self::URL));

        (new ImportProfileDetailsJob($studio))->handle($this->app->make(ProfileDetailsImporter::class));

        Bus::assertDispatched(DownloadStudioLogoJob::class, fn (DownloadStudioLogoJob $job): bool => $studio->is($job->studio));
    }
}
