<?php

namespace App\Filament\Concerns;

use App\Domain\Catalog\Enums\ExternalIdSourceEnum;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Database\Eloquent\Model;

/**
 * For tabs whose records also come from MAL: the import keeps the ones added or changed by a person.
 */
trait MarksManualRecords
{
    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private static function markAsManual(array $data): array
    {
        return [...$data, 'is_manual' => true];
    }

    private static function originColumn(string $attribute = 'is_manual'): TextColumn
    {
        return TextColumn::make('origin')
            ->label('Джерело')
            ->state(static fn (Model $record): ExternalIdSourceEnum => data_get($record, $attribute)
                ? ExternalIdSourceEnum::Manual
                : ExternalIdSourceEnum::Mal)
            ->badge();
    }
}
