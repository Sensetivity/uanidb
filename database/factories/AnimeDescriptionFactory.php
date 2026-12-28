<?php

namespace Database\Factories;

use App\Domain\AnimeDescriptions\Enums\DescriptionStatusEnum;
use App\Models\Anime;
use App\Models\AnimeDescription;
use App\Models\AnimeDescriptionBatch;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AnimeDescription>
 */
class AnimeDescriptionFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'batch_id' => AnimeDescriptionBatch::factory(),
            'anime_id' => Anime::factory(),
            'status' => DescriptionStatusEnum::Queued,
            'sources' => [[
                'kind' => 'mal',
                'language' => 'en',
                'label' => 'MyAnimeList',
                'url' => 'https://myanimelist.net/anime/1',
                'text' => 'A detective looks for a missing cat.',
                'relation' => null,
                'also_used_for' => [],
            ]],
        ];
    }

    /**
     * The agent has finished, the person has not looked yet.
     */
    public function written(DescriptionStatusEnum $status = DescriptionStatusEnum::InReview): static
    {
        $text = str_repeat('Детектив шукає кота, якого ніхто не бачив. ', 6);

        return $this->state(fn (array $attributes): array => [
            'status' => $status,
            'facts' => [['text' => 'детектив шукає кота', 'sources' => [1]]],
            'names' => [],
            'conflicts' => [],
            'text' => trim($text),
            'generated_text' => trim($text),
            'problems' => [],
        ]);
    }
}
