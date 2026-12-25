<?php

namespace App\Models\Builders;

use App\Models\Character;
use Illuminate\Database\Eloquent\Builder;

/**
 * @extends Builder<Character>
 */
class CharacterBuilder extends Builder
{
    public function pendingDetails(): self
    {
        return $this->whereNull('details_synced_at')->where('mal_id', '>', 0);
    }

    public function search(string $search): self
    {
        return $this->where('name', 'like', "%{$search}%");
    }
}
