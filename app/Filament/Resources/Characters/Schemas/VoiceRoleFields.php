<?php

namespace App\Filament\Resources\Characters\Schemas;

use App\Domain\Catalog\Enums\VoiceLanguageEnum;
use App\Filament\Resources\Animes\Schemas\AnimeOptions;
use Filament\Forms\Components\Select;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Validation\Rules\Unique;

/**
 * Anime and language of a voice role, for attaching from either side.
 */
class VoiceRoleFields
{
    /**
     * @return array{Select, Select}
     */
    public static function make(string $ownerColumn, string $recordColumn): array
    {
        return [
            AnimeOptions::configure(Select::make('anime_id'))
                ->label('Аніме')
                ->required(),
            Select::make('language')
                ->label('Мова')
                ->options(VoiceLanguageEnum::class)
                ->required()
                ->unique('character_voice', 'language', ignoreRecord: false, modifyRuleUsing: static fn (Unique $rule, Get $get, RelationManager $livewire): Unique => $rule
                    ->where($ownerColumn, $livewire->getOwnerRecord()->getKey())
                    ->where($recordColumn, $get('recordId'))
                    ->where('anime_id', $get('anime_id')))
                ->validationMessages(['unique' => 'Таке озвучення вже додано.']),
        ];
    }
}
