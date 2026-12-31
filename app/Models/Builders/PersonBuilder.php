<?php

namespace App\Models\Builders;

use App\Domain\Catalog\Enums\VoiceLanguageEnum;
use App\Models\Anime;
use App\Models\Character;
use App\Models\Person;
use Illuminate\Database\Eloquent\Builder;

/**
 * @extends Builder<Person>
 */
class PersonBuilder extends Builder
{
    private const array KEY_STAFF_ROLES = [
        'Director',
        'Original Creator',
        'Series Composition',
        'Script',
        'Character Design',
        'Music',
        'Chief Animation Director',
        'Producer',
        'Sound Director',
        'Art Director',
    ];

    /**
     * For the full dashboard counts, UNION selects each eligible person once across both roles.
     *
     * @return array{total: int, pending: int}
     */
    public function keyRoleProfileCounts(): array
    {
        $actors = Character::query()
            ->join('character_voice', 'character_voice.character_id', '=', 'characters.id')
            ->where('character_voice.language', VoiceLanguageEnum::Japanese)
            ->select('character_voice.person_id');
        $staff = Anime::query()
            ->join('anime_person', 'anime_person.anime_id', '=', 'animes.id')
            ->whereIn('anime_person.role', self::KEY_STAFF_ROLES)
            ->select('anime_person.person_id');

        $counts = $this->where('people.mal_id', '>', 0)
            ->joinSub($actors->union($staff), 'eligible', 'eligible.person_id', '=', 'people.id')
            ->selectRaw('count(*) as total, count(*) - count(people.details_synced_at) as pending')
            ->toBase()->sole();

        return ['total' => (int) $counts->total, 'pending' => (int) $counts->pending];
    }

    public function pendingDetails(): self
    {
        return $this->whereNull('details_synced_at')->where('mal_id', '>', 0);
    }

    public function search(string $search): self
    {
        return $this->where('name', 'like', "%{$search}%");
    }

    /**
     * Limit to Japanese voice actors and key staff.
     */
    public function withKeyRoles(): self
    {
        return $this->where(fn (self $people) => $people
            ->whereHas('voicedCharacters', fn (Builder $characters) => $characters->where('character_voice.language', VoiceLanguageEnum::Japanese))
            ->orWhereHas('animes', fn (Builder $animes) => $animes->whereIn('anime_person.role', self::KEY_STAFF_ROLES)));
    }
}
