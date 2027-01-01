<?php

namespace App\Domain\AnimeImport\Processors;

use App\Domain\AnimeImport\Dto\AnimeFullDto;
use App\Domain\AnimeImport\Dto\PersonDto;
use App\Models\Anime;
use App\Models\Person;
use Illuminate\Support\Facades\DB;

class StaffProcessor implements RelationProcessor
{
    public function sync(Anime $anime, AnimeFullDto $dto): void
    {
        $roles = collect($dto->staff)->flatMap(function (PersonDto $personDto) use ($anime): array {
            $positions = collect($personDto->positions)
                ->reject(static fn (string $role): bool => trim($role) === '')
                ->uniqueStrict();
            if ($positions->isEmpty()) {
                return [];
            }

            $person = Person::query()->withTrashed()->updateOrCreate(
                ['mal_id' => $personDto->malId],
                [
                    'name' => $personDto->name,
                    'source_image_url' => $personDto->imageUrl,
                ],
            );

            if ($person->trashed()) {
                $person->restore();
            }

            return $positions->map(static fn (string $position): array => [
                'anime_id' => $anime->id,
                'person_id' => $person->id,
                'role' => $position,
                'created_at' => now(),
                'updated_at' => now(),
            ])->all();
        });

        if ($roles->isNotEmpty()) {
            DB::table('anime_person')->where('anime_id', $anime->id)->where('is_manual', false)->delete();
            DB::table('anime_person')->insertOrIgnore($roles->values()->all());
        }
    }
}
