<?php

namespace Database\Factories;

use App\Domain\Help\Enums\HelpCategoryEnum;
use App\Models\HelpArticle;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<HelpArticle>
 */
class HelpArticleFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'title' => fake()->unique()->sentence(),
            'category' => fake()->randomElement(HelpCategoryEnum::cases()),
            'body' => fake()->paragraphs(3, true),
        ];
    }
}
