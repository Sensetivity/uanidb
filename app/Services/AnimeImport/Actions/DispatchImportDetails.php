<?php

namespace App\Services\AnimeImport\Actions;

use App\Jobs\DownloadAnimeImagesJob;
use App\Jobs\ImportCharactersStaffJob;
use App\Jobs\ImportEpisodesJob;
use App\Jobs\ImportVideosJob;
use App\Jobs\TranslateAnimeJob;
use App\Models\Anime;
use App\Models\ImportLog;
use App\Services\AnimeImport\ImportRunContext;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Str;

final readonly class DispatchImportDetails
{
    public function __construct(private ImportLog $parent) {}

    public function handle(Anime $anime, bool $translate): void
    {
        $metadata = $this->parent->metadata ?? [];
        $metadata['run_id'] ??= ImportRunContext::id();
        $metadata['operation_id'] ??= (string) Str::uuid();
        $metadata['parallel_details'] ??= (bool) config('services.anime_import.parallel_details');
        $metadata['include_episodes'] ??= $anime->type->supportsEpisodes();

        $branches = $this->branches($anime->id, $metadata['include_episodes'], $translate, $metadata['parallel_details']);
        $metadata['detail_plan'] = collect($branches)->map(
            static fn (array $jobs): array => collect($jobs)->map(static fn (ShouldQueue $job): string => class_basename($job))->all(),
        )->all();
        $this->parent->update(['metadata' => $metadata]);

        $origin = [
            ...(Context::getHidden('import_origin') ?? []),
            'run_id' => $metadata['run_id'],
            'parent_operation_id' => $metadata['operation_id'],
        ];
        foreach ($branches as $name => $jobs) {
            if (in_array($name, $metadata['dispatched_branches'] ?? [], true)) {
                continue;
            }

            Context::scope(static function () use ($jobs): void {
                if (count($jobs) === 1) {
                    Bus::dispatch($jobs[0]);
                } else {
                    Bus::chain($jobs)->dispatch();
                }
            }, hidden: ['import_origin' => $origin]);

            $metadata['dispatched_branches'][] = $name;
            $this->parent->update(['metadata' => $metadata]);
        }
    }

    /** @return array<string, non-empty-list<ShouldQueue>> */
    private function branches(int $id, bool $episodes, bool $translate, bool $parallel): array
    {
        $episodeJobs = $episodes ? [new ImportEpisodesJob($id)] : [];
        $translations = $translate ? [new TranslateAnimeJob($id, withEpisodes: !$parallel || $episodes)] : [];
        $characters = new ImportCharactersStaffJob($id);
        $images = new DownloadAnimeImagesJob($id);
        $videos = new ImportVideosJob($id);

        if (!$parallel) {
            return ['sequential' => [...$episodeJobs, $characters, $videos, $images, ...$translations]];
        }

        return array_filter([
            'episodes' => [...$episodeJobs, ...$translations],
            'characters' => [$characters, $images],
            'videos' => [$videos],
        ]);
    }
}
