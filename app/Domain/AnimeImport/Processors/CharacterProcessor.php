<?php

namespace App\Domain\AnimeImport\Processors;

use App\Domain\AnimeImport\Dto\AnimeFullDto;
use App\Models\Anime;
use App\Models\Character;
use App\Models\Person;
use Illuminate\Support\Facades\DB;

class CharacterProcessor implements RelationProcessor
{
    public function sync(Anime $anime, AnimeFullDto $dto): void
    {
        if ($dto->characters === []) {
            return;
        }

        $characterPivot = [];
        $preserveVoices = [];
        $voices = [];

        foreach ($dto->characters as $charDto) {
            $character = Character::query()->withTrashed()->updateOrCreate(
                ['mal_id' => $charDto->malId],
                [
                    'name' => $charDto->name,
                    'source_image_url' => $charDto->imageUrl,
                ],
            );

            if ($character->trashed()) {
                $character->restore();
            }

            $characterPivot[$character->id] = ['role' => $charDto->role->value];
            if ($charDto->voiceActors === []) {
                $preserveVoices[] = $character->id;

                continue;
            }

            foreach ($charDto->voiceActors as $vaDto) {
                $person = Person::query()->withTrashed()->updateOrCreate(
                    ['mal_id' => $vaDto->malId],
                    [
                        'name' => $vaDto->name,
                        'source_image_url' => $vaDto->imageUrl,
                    ],
                );

                if ($person->trashed()) {
                    $person->restore();
                }

                $voices[] = [
                    'character_id' => $character->id,
                    'person_id' => $person->id,
                    'anime_id' => $anime->id,
                    'language' => $vaDto->language,
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            }
        }

        DB::table('character_voice')->where('anime_id', $anime->id)->where('is_manual', false)
            ->whereNotIn('character_id', $preserveVoices)->delete();
        foreach (array_chunk($voices, 500) as $rows) {
            DB::table('character_voice')->insertOrIgnore($rows);
        }

        $anime->characters()->sync($characterPivot);
    }
}
