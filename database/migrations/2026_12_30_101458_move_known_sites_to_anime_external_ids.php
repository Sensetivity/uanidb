<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

return new class () extends Migration
{
    private const int ANIDB = 1;
    private const int ANN = 3;
    private const int SOURCE_MAL = 2;

    /**
     * Reverse the migrations. IDs that had no link before the move become links too.
     */
    public function down(): void
    {
        $sites = [
            self::ANIDB => ['AniDB', 'https://anidb.net/anime/'],
            self::ANN => ['ANN', 'https://www.animenewsnetwork.com/encyclopedia/anime.php?id='],
        ];

        DB::table('anime_external_ids')
            ->where('source', self::SOURCE_MAL)
            ->whereIn('site', array_keys($sites))
            ->chunkById(500, function (Collection $ids) use ($sites): void {
                DB::table('anime_external_links')->insertOrIgnore($ids->map(static fn (object $id): array => [
                    'anime_id' => $id->anime_id,
                    'name' => $sites[$id->site][0],
                    'url' => $sites[$id->site][1] . $id->external_id,
                    'created_at' => now(),
                    'updated_at' => now(),
                ])->all());
                DB::table('anime_external_ids')->whereIn('id', $ids->pluck('id'))->delete();
            });
    }

    /**
     * Run the migrations. The anidb_id column stays until the new table is proven.
     */
    public function up(): void
    {
        DB::table('animes')->whereNotNull('anidb_id')->select(['id', 'anidb_id'])->chunkById(500, function (Collection $animes): void {
            $this->save($animes->map(static fn (object $anime): array => [$anime->id, self::ANIDB, (string) $anime->anidb_id]));
        });

        $lost = DB::table('animes')->whereNotNull('anidb_id')->whereNotExists(static fn (Builder $ids) => $ids
            ->from('anime_external_ids')
            ->whereColumn('anime_external_ids.anime_id', 'animes.id')
            ->where('site', self::ANIDB))->count();
        if ($lost > 0) {
            throw new RuntimeException("{$lost} AniDB IDs were not moved, so the links are left alone.");
        }

        DB::table('anime_external_links')
            ->where(static fn (Builder $links) => $links->where('url', 'like', '%anidb.net%')->orWhere('url', 'like', '%animenewsnetwork.com%'))
            ->select(['id', 'anime_id', 'url'])
            ->chunkById(500, function (Collection $links): void {
                $known = $links
                    ->mapWithKeys(fn (object $link): array => [$link->id => [$link->anime_id, ...$this->parse($link->url)]])
                    ->filter(static fn (array $row): bool => count($row) === 3);

                DB::transaction(function () use ($known): void {
                    $this->save($known->values());
                    DB::table('anime_external_links')->whereIn('id', $known->keys())->delete();
                });
            });
    }

    /** @return array{int, string}|array{} */
    private function parse(string $url): array
    {
        return match (true) {
            (bool) preg_match('~^https?://(?:www\.)?anidb\.net/(?:anime/|\S*[?&]aid=)(\d+)~i', $url, $matches) => [self::ANIDB, $matches[1]],
            (bool) preg_match('~^https?://(?:www\.)?animenewsnetwork\.com/encyclopedia/anime\.php\?id=(\d+)~i', $url, $matches) => [self::ANN, $matches[1]],
            default => [],
        };
    }

    /** @param Collection<int, array{int, int, string}> $rows */
    private function save(Collection $rows): void
    {
        DB::table('anime_external_ids')->insertOrIgnore($rows->map(static fn (array $row): array => [
            'anime_id' => $row[0],
            'site' => $row[1],
            'external_id' => $row[2],
            'source' => self::SOURCE_MAL,
            'created_at' => now(),
            'updated_at' => now(),
        ])->all());
    }
};
