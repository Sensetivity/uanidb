<?php

namespace App\Domain\Catalog;

use App\Domain\Catalog\Enums\AnimeRelationEnum;
use App\Models\Anime;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class AnimeRelationDiagram
{
    private const int MAX_STEPS = 30;

    /**
     * @return array{parts: list<array{anime: Anime, extras: array<int, list<Anime>>, branching: bool}>, total: int}
     */
    public function build(Anime $root): array
    {
        $before = $after = $links = [];
        $head = $tail = $root->id;

        for ($step = 0; $step <= self::MAX_STEPS && ($head || $tail); $step++) {
            $links += $this->links(array_unique(array_filter([$head, $tail])));
            if ($step === self::MAX_STEPS) {
                break;
            }

            $head = $head ? $this->neighbor($links[$head], AnimeRelationEnum::PREQUEL) : null;
            $tail = $tail ? $this->neighbor($links[$tail], AnimeRelationEnum::SEQUEL) : null;
            if ($head === $tail) {
                break;
            }

            if ($head && ! isset($links[$head])) {
                $before[] = $head;
            } else {
                $head = null;
            }

            if ($tail && ! isset($links[$tail])) {
                $after[] = $tail;
            } else {
                $tail = null;
            }
        }

        $sequence = [...array_reverse($before), $root->id, ...$after];
        $ids = [];
        foreach ($links as $targets) {
            $ids += $targets;
        }
        unset($ids[$root->id]);

        $titles = Anime::query()
            ->whereKey(array_keys($ids))
            ->with(['media' => static fn ($query) => $query->where('collection_name', 'main_poster')])
            ->orderByRaw('aired_from is null')->orderBy('aired_from')->orderBy('id')
            ->get(['id', 'title', 'type', 'mal_id', 'aired_from', 'source_image_url'])
            ->keyBy('id');

        $parts = [];
        foreach ($sequence as $id) {
            $anime = $id === $root->id ? $root : $titles->get($id);
            if (! $anime) {
                continue;
            }

            $extras = [];
            $branching = false;
            foreach ($titles->only(array_keys(array_diff_key($links[$id], $links))) as $extra) {
                $type = $links[$id][$extra->id];
                $extras[$type->value][] = $extra;
                if (in_array($type, [AnimeRelationEnum::PREQUEL, AnimeRelationEnum::SEQUEL], true)) {
                    $branching = true;
                }
            }

            $parts[] = ['anime' => $anime, 'extras' => $extras, 'branching' => $branching];
        }

        return ['parts' => $parts, 'total' => $titles->count()];
    }

    /**
     * Infer missing reverse season links unless an editor explicitly removed them.
     *
     * @param array<int, int> $ids
     * @return array<int, array<int, AnimeRelationEnum>>
     */
    private function links(array $ids): array
    {
        $links = array_fill_keys($ids, []);
        $rows = DB::table('related_anime as r')
            ->join('animes as source', 'source.id', '=', 'r.anime_id')
            ->join('animes as target', 'target.id', '=', 'r.related_anime_id')
            ->whereNull('source.deleted_at')
            ->whereNull('target.deleted_at')
            ->where(function (Builder $query) use ($ids): void {
                $query->whereIn('r.anime_id', $ids)
                    ->orWhere(function (Builder $incoming) use ($ids): void {
                        $incoming->whereIn('r.related_anime_id', $ids)
                            ->whereIn('r.relation_type', [AnimeRelationEnum::PREQUEL, AnimeRelationEnum::SEQUEL])
                            ->whereNotExists(fn (Builder $removed) => $removed->from('related_anime_overrides as o')
                                ->whereColumn('o.anime_id', 'r.related_anime_id')
                                ->whereColumn('o.related_anime_id', 'r.anime_id'));
                    });
            })
            ->get(['r.anime_id', 'r.related_anime_id', 'r.relation_type']);

        foreach ($rows as $row) {
            $type = AnimeRelationEnum::from($row->relation_type);
            if (isset($links[$row->anime_id])) {
                $links[$row->anime_id][$row->related_anime_id] = $type;
            } elseif ($inverse = $type->inverse()) {
                $links[$row->related_anime_id][$row->anime_id] ??= $inverse;
            }
        }

        return $links;
    }

    /** @param array<int, AnimeRelationEnum> $targets */
    private function neighbor(array $targets, AnimeRelationEnum $direction): ?int
    {
        $matching = array_keys($targets, $direction, true);

        return count($matching) === 1 ? $matching[0] : null;
    }
}
