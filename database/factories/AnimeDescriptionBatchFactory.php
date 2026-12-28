<?php

namespace Database\Factories;

use App\Models\AnimeDescriptionBatch;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AnimeDescriptionBatch>
 */
class AnimeDescriptionBatchFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['user_id' => User::factory()];
    }
}
