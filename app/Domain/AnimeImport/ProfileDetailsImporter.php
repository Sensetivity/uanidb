<?php

namespace App\Domain\AnimeImport;

use App\Domain\AnimeImport\Contracts\AnimeDataProvider;
use App\Domain\AnimeImport\Dto\EpisodeDto;
use App\Domain\AnimeImport\Exceptions\AnimeDataProviderException;
use App\Domain\AnimeImport\Exceptions\UnreadableAnimeDataException;
use App\Domain\AnimeImport\Jobs\DownloadStudioLogoJob;
use App\Domain\Catalog\Enums\CharacterRoleEnum;
use App\Models\Character;
use App\Models\Episode;
use App\Models\Person;
use App\Models\Studio;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

final readonly class ProfileDetailsImporter
{
    /** MAL can answer with a block page and HTTP 200, so a long run of unreadable pages also stops the batch. */
    private const int MAX_CONSECUTIVE_FAILURES = 10;

    private const int MAX_CONSECUTIVE_NETWORK_FAILURES = 3;

    public function __construct(private AnimeDataProvider $provider) {}

    /**
     * Fill the record's empty fields from MAL.
     *
     * @return bool False when MAL has no such profile.
     *
     * @throws AnimeDataProviderException
     */
    public function import(Character|Person|Episode|Studio $record): bool
    {
        $details = match (true) {
            $record instanceof Character => $this->provider->getCharacterDetails((int) $record->mal_id),
            $record instanceof Person => $this->provider->getPersonDetails((int) $record->mal_id),
            $record instanceof Episode => $this->episodeDetails($record),
            $record instanceof Studio => $this->provider->getStudioDetails((int) $record->mal_id),
        };

        if (! $details) {
            Log::warning('MAL profile not found.', $this->logContext($record));
            $this->markAsProcessed($record);

            return false;
        }

        // The request takes a while, so reload to keep edits saved in the meantime.
        $record->refresh();
        // Long texts are cut to the TEXT column's byte limit.
        if ($details instanceof EpisodeDto) {
            $values = [
                'synopsis' => $details->synopsis === null ? null : mb_strcut($details->synopsis, 0, 65535),
                'duration' => $details->duration,
            ];
        } else {
            $japaneseName = $details->japaneseName === null ? null : mb_substr($details->japaneseName, 0, 255);
            $values = [
                'about' => $details->about === null ? null : mb_strcut($details->about, 0, 65535),
                ...match (true) {
                    $record instanceof Studio => [
                        'name_japanese' => $japaneseName,
                        // The precision belongs to the imported date, not to one entered by hand.
                        ...(blank($record->established_at) ? [
                            'established_at' => $details->establishedAt,
                            'established_precision' => $details->establishedPrecision,
                        ] : []),
                        'source_logo_url' => $this->fittingUrl($details->logoUrl),
                        'website' => $this->fittingUrl($details->website),
                    ],
                    $record instanceof Person => ['japanese_name' => $japaneseName, 'birth_date' => $details->birthDate],
                    default => ['japanese_name' => $japaneseName],
                },
            ];
        }

        foreach ($values as $field => $value) {
            if (filled($value) && blank($record->getAttribute($field))) {
                $record->setAttribute($field, $value);
            }
        }

        $this->markAsProcessed($record);
        if ($record instanceof Studio) {
            DownloadStudioLogoJob::dispatch($record);
        }

        return true;
    }

    /** @return array{processed: int, failed: int, stopped: bool} */
    public function importBatch(int $limit, bool $onlyStudios = false): array
    {
        $processed = $failed = $failuresInRow = $networkFailuresInRow = 0;
        $unreadable = [];

        foreach ($this->nextBatch($limit, $onlyStudios) as $record) {
            try {
                $this->import($record);
                $processed++;
                $failuresInRow = $networkFailuresInRow = 0;
            } catch (AnimeDataProviderException $error) {
                Log::warning("MAL profile import failed: {$error->getMessage()}", $this->logContext($record));
                $failed++;
                $failuresInRow++;

                if ($error instanceof UnreadableAnimeDataException || $error->getPrevious() instanceof \Error) {
                    $unreadable[] = $record;
                    $networkFailuresInRow = 0;
                } else {
                    $networkFailuresInRow++;
                }

                if ($networkFailuresInRow >= self::MAX_CONSECUTIVE_NETWORK_FAILURES || $failuresInRow >= self::MAX_CONSECUTIVE_FAILURES) {
                    return ['processed' => $processed, 'failed' => $failed, 'stopped' => true];
                }
            }
        }

        // MAL itself works, so these pages are broken and must not hold up later batches.
        foreach ($unreadable as $record) {
            $this->markAsProcessed($record);
        }

        return ['processed' => $processed, 'failed' => $failed, 'stopped' => false];
    }

    private function episodeDetails(Episode $episode): ?EpisodeDto
    {
        // A deleted anime is not returned by the relation.
        $anime = $episode->anime()->first();

        return $anime ? $this->provider->getEpisodeDetails((int) $anime->mal_id, (int) $episode->mal_id) : null;
    }

    /**
     * A cut link would not open, so one longer than its column is skipped.
     */
    private function fittingUrl(?string $url): ?string
    {
        return mb_strlen((string) $url) > 255 ? null : $url;
    }

    /** @return array{type: string, id: int, mal_id: int|null} */
    private function logContext(Character|Person|Episode|Studio $record): array
    {
        return ['type' => class_basename($record), 'id' => $record->id, 'mal_id' => $record->mal_id];
    }

    private function markAsProcessed(Character|Person|Episode|Studio $record): void
    {
        $hasNewData = $record->isDirty();
        $record->setAttribute('details_synced_at', now());

        // An update that brings nothing new is not a change of the record.
        $hasNewData ? $record->save() : $record::withoutTimestamps(static fn () => $record->save());
    }

    /** @return Collection<int, Character|Person|Episode|Studio> */
    private function nextBatch(int $limit, bool $onlyStudios): Collection
    {
        $studios = Studio::query()->pendingDetails();
        $mainCharacters = Character::query()->pendingDetails()
            ->whereHas('animes', fn ($animes) => $animes->where('anime_character.role', CharacterRoleEnum::Main));
        $people = Person::query()->pendingDetails()->withKeyRoles();

        $queries = $onlyStudios
            ? [$studios]
            : [$studios, $mainCharacters, $people, Character::query()->pendingDetails(), Episode::query()->pendingDetails()];

        /** @var Collection<int, Character|Person|Episode|Studio> $batch */
        $batch = collect();
        foreach ($queries as $query) {
            $remaining = $limit - $batch->count();
            if ($remaining < 1) {
                break;
            }

            if ($query->getModel() instanceof Character) {
                $query->whereKeyNot($batch->whereInstanceOf(Character::class)->pluck('id')->all());
            }

            $batch = $batch->concat($query->orderBy('id')->limit($remaining)->get());
        }

        return $batch;
    }
}
