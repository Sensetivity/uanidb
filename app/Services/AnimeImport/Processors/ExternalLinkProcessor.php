<?php

namespace App\Services\AnimeImport\Processors;

use App\Domain\AnimeImport\Dto\AnimeFullDto;
use App\Domain\AnimeImport\Dto\ExternalLinkDto;
use App\Models\Anime;
use App\Models\AnimeExternalLink;
use Illuminate\Support\Facades\Log;

class ExternalLinkProcessor implements RelationProcessor
{
    public function sync(Anime $anime, AnimeFullDto $dto): void
    {
        $links = collect($dto->anime->externalLinks);
        if ($links->isEmpty()) {
            return;
        }

        $anime->externalLinks()->delete();
        AnimeExternalLink::query()->insert($links->map(static fn (ExternalLinkDto $link): array => [
            'anime_id' => $anime->id,
            'name' => $link->name,
            'url' => $link->url,
            'created_at' => now(),
            'updated_at' => now(),
        ])->all());

        $anidbId = $links->map(static fn (ExternalLinkDto $link): ?int => preg_match(
            '/anidb\.net(?:\/anime\/|.*[?&]aid=)(\d+)/i',
            $link->url,
            $matches,
        ) ? (int) $matches[1] : null)->first(static fn (?int $id): bool => $id !== null);

        if ($anidbId !== null) {
            $takenByOther = Anime::query()
                ->where('anidb_id', $anidbId)
                ->where('id', '!=', $anime->id)
                ->exists();

            if ($takenByOther) {
                Log::warning("ExternalLinkProcessor: anidb_id {$anidbId} already belongs to another anime, skipping for anime ID {$anime->id}.");
            } else {
                $anime->update(['anidb_id' => $anidbId]);
            }
        }
    }
}
