<?php

namespace App\Services\ProfileDetails;

use App\Contracts\Services\AnimeApi\AnimeDataProvider;
use App\Enums\CharacterRoleEnum;
use App\Models\Character;
use App\Models\Person;
use App\Services\AnimeApi\JikanAnimeApiClientException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Jikan\Exception\ParserException;

final readonly class ProfileDetailsImporter
{
    /** MAL can answer with a block page and HTTP 200, so a long run of unreadable pages also stops the batch. */
    private const MAX_CONSECUTIVE_FAILURES = 10;

    private const MAX_CONSECUTIVE_NETWORK_FAILURES = 3;

    public function __construct(private AnimeDataProvider $provider) {}

    /**
     * Fill the record's empty fields from MAL.
     *
     * @return bool False when MAL has no such profile.
     *
     * @throws JikanAnimeApiClientException
     */
    public function import(Character|Person $record): bool
    {
        $details = $record instanceof Character
            ? $this->provider->getCharacterDetails((int) $record->mal_id)
            : $this->provider->getPersonDetails((int) $record->mal_id);

        if (! $details) {
            Log::warning('MAL profile not found.', $this->logContext($record));
            $this->markAsProcessed($record);

            return false;
        }

        // The request takes a while, so reload to keep edits saved in the meantime.
        $record->refresh();
        $values = [
            // Stay within the TEXT column's byte limit.
            'about' => $details->about === null ? null : mb_strcut($details->about, 0, 65535),
            'japanese_name' => $details->japaneseName === null ? null : mb_substr($details->japaneseName, 0, 255),
        ];
        if ($record instanceof Person) {
            $values['birth_date'] = $details->birthDate;
        }

        foreach ($values as $field => $value) {
            if (filled($value) && blank($record->getAttribute($field))) {
                $record->setAttribute($field, $value);
            }
        }

        $this->markAsProcessed($record);

        return true;
    }

    /** @return array{processed: int, failed: int, stopped: bool} */
    public function importBatch(int $limit): array
    {
        $processed = $failed = $failuresInRow = $networkFailuresInRow = 0;
        $unreadable = [];

        foreach ($this->nextBatch($limit) as $record) {
            try {
                $this->import($record);
                $processed++;
                $failuresInRow = $networkFailuresInRow = 0;
            } catch (JikanAnimeApiClientException $error) {
                Log::warning("MAL profile import failed: {$error->getMessage()}", $this->logContext($record));
                $failed++;
                $failuresInRow++;

                if ($error->getPrevious() instanceof ParserException || $error->getPrevious() instanceof \Error) {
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

    /** @return array{type: string, id: int, mal_id: int|null} */
    private function logContext(Character|Person $record): array
    {
        return ['type' => class_basename($record), 'id' => $record->id, 'mal_id' => $record->mal_id];
    }

    private function markAsProcessed(Character|Person $record): void
    {
        $record->setAttribute('details_synced_at', now());
        $record->save();
    }

    /** @return Collection<int, Character|Person> */
    private function nextBatch(int $limit): Collection
    {
        $mainCharacters = Character::query()->pendingDetails()
            ->whereHas('animes', fn ($animes) => $animes->where('anime_character.role', CharacterRoleEnum::Main));
        $people = Person::query()->pendingDetails()->withKeyRoles();

        /** @var Collection<int, Character|Person> $batch */
        $batch = collect();
        foreach ([$mainCharacters, $people, Character::query()->pendingDetails()] as $query) {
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
