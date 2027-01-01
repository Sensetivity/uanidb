<?php

namespace App\Filament\Concerns;

use Filament\Tables\Columns\TextColumn;

trait HasLastChangeColumn
{
    private static function lastChangeColumn(): TextColumn
    {
        return TextColumn::make('updated_at')
            ->label('Остання зміна')
            ->dateTime('d.m.Y H:i')
            ->sortable()
            ->toggleable();
    }
}
