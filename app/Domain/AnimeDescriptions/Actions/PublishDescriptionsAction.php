<?php

namespace App\Domain\AnimeDescriptions\Actions;

use App\Domain\AnimeDescriptions\Checks\TextChecker;
use App\Domain\AnimeDescriptions\DescriptionState;
use App\Domain\AnimeDescriptions\Enums\DescriptionStatusEnum;
use App\Domain\AnimeDescriptions\Exceptions\DescriptionException;
use App\Models\Anime;
use App\Models\AnimeDescription;
use Illuminate\Support\Facades\DB;

/**
 * Writes approved texts to the anime. One refusal does not stop the others.
 */
class PublishDescriptionsAction
{
    public function __construct(private readonly TextChecker $checker) {}

    /**
     * @param list<int> $descriptionIds
     * @param array<int, string> $confirmedHashes description ID => hash of the existing text that the person agreed to replace
     *
     * @return array{published: list<int>, skipped: array<int, string>}
     */
    public function handle(array $descriptionIds, array $confirmedHashes = []): array
    {
        $result = ['published' => [], 'skipped' => []];

        foreach (AnimeDescription::query()->with('anime')->findMany($descriptionIds) as $description) {
            try {
                DB::transaction(fn () => $this->publish($description, $confirmedHashes[$description->id] ?? null));
                $result['published'][] = $description->id;
            } catch (DescriptionException $exception) {
                $result['skipped'][$description->id] = "{$description->anime->title}: {$exception->getMessage()}";
            }
        }

        return $result;
    }

    private function publish(AnimeDescription $description, ?string $confirmedHash): void
    {
        $anime = Anime::query()->whereKey($description->anime_id)->lockForUpdate()->first()
            ?? throw new DescriptionException('аніме видалено.');
        $existing = filled($anime->synopsis_uk) ? $anime->synopsis_uk : null;

        if ($existing !== null && $confirmedHash === null) {
            throw new DescriptionException('аніме вже має опис, заміну треба підтвердити окремо.');
        }

        if ($existing !== null && $confirmedHash !== $this->checker->hash($existing)) {
            throw new DescriptionException('наявний опис змінився, порівняйте тексти ще раз.');
        }

        DescriptionState::move($description, DescriptionStatusEnum::Published, ['published_at' => now(), 'replaced_text' => $existing]);
        $anime->update(['synopsis_uk' => $description->text, 'synopsis_uk_description_id' => $description->id]);
    }
}
