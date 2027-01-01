<?php

namespace App\Domain\AnimeImport\Processors;

use App\Domain\AnimeImport\Dto\AnimeFullDto;
use App\Domain\AnimeImport\Dto\ExternalLinkDto;
use App\Domain\Catalog\Enums\AnimeExternalSiteEnum;
use App\Domain\Catalog\ExternalIds\ExternalIdWriter;
use App\Models\Anime;
use App\Models\AnimeExternalLink;

class ExternalLinkProcessor implements RelationProcessor
{
    public function __construct(private readonly ExternalIdWriter $ids = new ExternalIdWriter()) {}

    /**
     * Known sites are saved as IDs, which other sources can have too. The rest of the links are replaced, except the ones a person added.
     */
    public function sync(Anime $anime, AnimeFullDto $dto): void
    {
        $links = collect($dto->anime->externalLinks);
        if ($links->isEmpty()) {
            return;
        }

        $ids = [];
        $rows = [];
        foreach ($links as $link) {
            /** @var ExternalLinkDto $link */
            $known = AnimeExternalSiteEnum::match($link->url);
            if ($known) {
                $ids[] = $known;

                continue;
            }

            // MAL can list one address twice under different names, and the first name stays.
            $rows[$link->url] ??= [
                'anime_id' => $anime->id,
                'name' => $link->name,
                'url' => $link->url,
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }

        $this->ids->replaceFromMal($anime, $ids);

        $anime->externalLinks()->where('is_manual', false)->delete();
        $manualUrls = $anime->externalLinks()->pluck('url')->all();
        AnimeExternalLink::query()->insert(array_values(array_diff_key($rows, array_flip($manualUrls))));
    }
}
