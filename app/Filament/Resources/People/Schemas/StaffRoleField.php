<?php

namespace App\Filament\Resources\People\Schemas;

use App\Domain\Catalog\Enums\PersonJobPosition;
use Filament\Forms\Components\Select;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Validation\Rules\Unique;

/**
 * Role of a person in an anime, for attaching from either side.
 */
class StaffRoleField
{
    public static function make(string $ownerColumn, string $recordColumn): Select
    {
        return Select::make('role')
            ->label('Роль')
            ->options(PersonJobPosition::malOptions())
            ->searchable()
            ->required()
            ->unique('anime_person', 'role', ignoreRecord: false, modifyRuleUsing: static fn (Unique $rule, Get $get, RelationManager $livewire): Unique => $rule
                ->where($ownerColumn, $livewire->getOwnerRecord()->getKey())
                ->where($recordColumn, $get('recordId')))
            ->validationMessages(['unique' => 'Таку роль уже додано.']);
    }
}
