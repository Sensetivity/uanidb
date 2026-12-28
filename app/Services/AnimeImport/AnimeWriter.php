<?php

namespace App\Services\AnimeImport;

use App\Domain\AnimeImport\Dto\AnimeDto;
use App\Domain\AnimeImport\Dto\AnimeFullDto;
use App\Models\Anime;
use App\Services\AnimeImport\Processors\RelationProcessor;
use Illuminate\Support\Facades\DB;
use Throwable;

class AnimeWriter
{
    /** @param list<RelationProcessor> $processors */
    public function save(AnimeFullDto $data, ?Anime $existing, array $processors): Anime
    {
        try {
            return DB::transaction(function () use ($data, $existing, $processors): Anime {
                $attributes = $this->attributes($data->anime);
                if ($existing) {
                    $anime = $existing;
                    if ($anime->trashed()) {
                        $anime->restore();
                    }
                    $anime->update($attributes);
                } else {
                    $anime = Anime::query()->create($attributes);
                }

                foreach ($processors as $processor) {
                    $processor->sync($anime, $data);
                }

                $anime->markAsSynced();

                return $anime;
            });
        } catch (Throwable $error) {
            $existing?->markSyncFailed();

            throw $error;
        }
    }

    /**
     * Convert DTO fields to model attributes array.
     *
     * @return array<string, mixed>
     */
    private function attributes(AnimeDto $data): array
    {
        return [
            'mal_id' => $data->malId,
            'title' => $data->title,
            'synopsis' => $data->synopsis,
            'type' => $data->type,
            'episode_count' => $data->episodeCount,
            'status' => $data->status,
            'aired_from' => $data->airedFrom,
            'aired_to' => $data->airedTo,
            'aired_string' => $data->airedString,
            'aired_unknown' => $data->airedUnknown ?? false,
            'broadcast' => $data->broadcast,
            'source_type' => $data->sourceType,
            'duration' => $data->duration,
            'rating' => $data->rating,
            'score' => $data->score,
            'rank' => $data->rank,
            'popularity' => $data->popularity,
            'source_image_url' => $data->imageUrl,
        ];
    }
}
