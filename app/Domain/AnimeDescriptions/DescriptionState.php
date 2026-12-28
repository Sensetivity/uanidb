<?php

namespace App\Domain\AnimeDescriptions;

use App\Domain\AnimeDescriptions\Enums\DescriptionStatusEnum;
use App\Domain\AnimeDescriptions\Exceptions\DescriptionException;
use App\Models\AnimeDescription;
use Illuminate\Support\Facades\DB;

/**
 * The only place that changes the status of a description.
 */
class DescriptionState
{
    /**
     * The row is read again under a lock, because the agent and a person can act at the same time.
     *
     * @param array<string, mixed> $attributes saved together with the status
     */
    public static function move(AnimeDescription $description, DescriptionStatusEnum $status, array $attributes = []): void
    {
        DB::transaction(static function () use ($description, $status, $attributes): void {
            $current = AnimeDescription::query()->whereKey($description->getKey())->lockForUpdate()->firstOrFail()->status;

            if (! $current->canBecome($status)) {
                throw new DescriptionException("Опис у стані «{$current->getLabel()}» не може перейти у стан «{$status->getLabel()}».");
            }

            $description->refresh()->update(['status' => $status, ...$attributes]);
        });
    }
}
