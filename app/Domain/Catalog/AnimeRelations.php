<?php

namespace App\Domain\Catalog;

use App\Domain\Catalog\Enums\AnimeRelationEnum;
use App\Models\Anime;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AnimeRelations
{
    /**
     * A protected pair without a pivot means an editor explicitly unlinked it.
     */
    public static function overrides(Anime $anime): Builder
    {
        return DB::table('related_anime_overrides')->where('anime_id', $anime->id);
    }

    public function remove(Anime $anime, Anime $target, bool $inverse): void
    {
        DB::transaction(function () use ($anime, $target, $inverse): void {
            $this->lockTitles([$anime->id, $target->id]);
            $type = $this->type($anime->id, $target->id);
            if ($inverse && $type?->inverse()) {
                $this->removeMatchingInverse($anime, $target, $type);
            }

            $this->write($anime->id, $target->id, null);
        });
    }

    public function save(Anime $anime, int $targetId, AnimeRelationEnum $type, bool $inverse, ?Anime $previous = null): void
    {
        DB::transaction(function () use ($anime, $targetId, $type, $inverse, $previous): void {
            $this->lockTitles([$anime->id, $targetId, $previous?->id]);
            $changedTarget = $previous?->id !== $targetId;
            if ($anime->id === $targetId || ($changedTarget && $this->type($anime->id, $targetId))) {
                throw ValidationException::withMessages(['target' => 'Оберіть інше аніме без наявного зв’язку.']);
            }

            $oldType = $previous ? $this->type($anime->id, $previous->id) : null;
            if ($previous && ! $oldType) {
                throw ValidationException::withMessages(['target' => 'Цей зв’язок уже видалено.']);
            }

            if ($previous && $changedTarget) {
                $this->write($anime->id, $previous->id, null);
            }

            if ($inverse && $oldType?->inverse() && ($changedTarget || ! $type->inverse())) {
                $this->removeMatchingInverse($anime, $previous, $oldType);
            }

            $this->write($anime->id, $targetId, $type);
            if ($inverse && $type->inverse()) {
                $existing = $this->type($targetId, $anime->id);
                if ($existing && $existing !== $type->inverse() && ($changedTarget || $existing !== $oldType->inverse())) {
                    throw ValidationException::withMessages(['inverse' => 'Існує інший зворотний зв’язок. Вимкніть оновлення або виправте його окремо.']);
                }

                $this->write($targetId, $anime->id, $type->inverse());
            }
        });
    }

    /** @param list<int|null> $ids */
    private function lockTitles(array $ids): void
    {
        $ids = array_unique(array_filter($ids, static fn (?int $id): bool => $id !== null));
        $locked = Anime::query()->whereKey($ids)->orderBy('id')->lockForUpdate()->pluck('id')->all();
        if (array_diff($ids, $locked)) {
            throw ValidationException::withMessages(['target' => 'Аніме недоступне.']);
        }
    }

    private function removeMatchingInverse(Anime $anime, Anime $target, AnimeRelationEnum $type): void
    {
        if ($this->type($target->id, $anime->id) === $type->inverse()) {
            $this->write($target->id, $anime->id, null);
        }
    }

    private function type(int $source, int $target): ?AnimeRelationEnum
    {
        $value = DB::table('related_anime')->where('anime_id', $source)->where('related_anime_id', $target)
            ->lockForUpdate()->value('relation_type');

        return $value === null ? null : AnimeRelationEnum::from((int) $value);
    }

    private function write(int $source, int $target, ?AnimeRelationEnum $type): void
    {
        $pair = ['anime_id' => $source, 'related_anime_id' => $target];
        DB::table('related_anime_overrides')->updateOrInsert($pair);

        if (! $type) {
            DB::table('related_anime')->where($pair)->delete();

            return;
        }

        DB::table('related_anime')->upsert([
            $pair + ['relation_type' => $type->value, 'created_at' => now(), 'updated_at' => now()],
        ], ['anime_id', 'related_anime_id'], ['relation_type', 'updated_at']);
    }
}
