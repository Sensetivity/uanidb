<?php

namespace App\Models\Builders;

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
            ->whereHas('voicedCharacters', fn (Builder $characters) => $characters->where('character_voice.language', 'Japanese'))
            ->orWhereHas('animes', fn (Builder $animes) => $animes->whereIn('anime_person.role', self::KEY_STAFF_ROLES)));
    }
}
